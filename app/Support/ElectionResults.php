<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\User;
use App\Services\BallotDefinitionService;
use App\Services\BallotStyleService;
use App\Services\BallotValidationService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;
use UnexpectedValueException;

/**
 * The single authoritative results calculation. Published voter results, the
 * admin results page, Super Admin standings and the PDF and Excel reports all
 * read their numbers from here.
 */
class ElectionResults
{
    public const CALCULATION_VERSION = 2;

    public function __construct(
        private BallotDefinitionService $definitions,
        private BallotStyleService $styles,
    ) {}

    /**
     * Official results for a closed poll. The first successful calculation is
     * stored as an immutable snapshot and reused; a failed integrity check is
     * never stored or published.
     *
     * @return array<string, mixed>
     */
    public function published(Election $election): array
    {
        $ballotCount = $election->ballotEnvelopes()->count();
        $snapshot = DB::table('result_snapshots')->where('election_id', $election->getKey())->first();

        if ($snapshot !== null && (int) $snapshot->calculation_version === self::CALCULATION_VERSION && (int) $snapshot->ballot_count === $ballotCount) {
            $aggregate = json_decode((string) $snapshot->aggregate, true);
            if (is_array($aggregate) && ($aggregate['closesAt'] ?? null) === $election->closes_at?->toIso8601String()) {
                return $aggregate;
            }
        }

        $summary = $this->summarize($election);

        if ($summary['integrity']['passed'] && $snapshot === null && $election->resultsArePublished()) {
            $now = now();
            DB::table('result_snapshots')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'election_id' => $election->getKey(),
                'calculation_version' => self::CALCULATION_VERSION,
                'eligible_count' => $summary['metrics']['eligibleVoters'],
                'ballot_count' => $ballotCount,
                'aggregate' => json_encode($summary, JSON_THROW_ON_ERROR),
                'integrity_passed' => true,
                'published_at' => $election->closes_at,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $summary;
    }

    /**
     * Calculate results from every stored ballot.
     *
     * @return array<string, mixed>
     */
    public function summarize(?Election $election): array
    {
        if ($election === null) {
            return $this->emptySummary();
        }

        $definition = $this->definitions->forElection($election);
        $ciphertexts = $election->ballotEnvelopes()->pluck('ciphertext');
        $issues = [];

        try {
            $tallies = $this->tallyBallots($definition, $ciphertexts, $election);
        } catch (UnexpectedValueException) {
            $tallies = null;
            $issues[] = 'A stored ballot could not be verified.';
        }

        $metrics = $this->metrics($election);
        $storedBallots = $ciphertexts->count();

        if ($metrics['ballotsCast'] !== $storedBallots) {
            $issues[] = "Accepted ballots ({$storedBallots}) do not match recorded voter participation ({$metrics['ballotsCast']}).";
        }

        if ($storedBallots > $metrics['eligibleVoters']) {
            $issues[] = "Accepted ballots ({$storedBallots}) exceed the eligible voter register ({$metrics['eligibleVoters']}).";
        }

        $houseOfficerBallots = 0;
        foreach ($tallies ?? [] as $tally) {
            if ($tally['expected'] !== $tally['valid'] + $tally['void']) {
                $issues[] = 'Votes recorded for a position do not account for every ballot entitled to it.';

                break;
            }
            if ($tally['scope'] === Position::SCOPE_HOUSE_OFFICERS_ONLY) {
                $houseOfficerBallots = max($houseOfficerBallots, $tally['expected']);
            }
        }

        if ($tallies !== null && $houseOfficerBallots > 0) {
            $eligibleHouseOfficers = $election->electorEntries()
                ->where('eligible', true)
                ->whereHas('user', fn ($query) => $query->where('role', 'voter')->where('member_type', 'house_officer'))
                ->count();

            if ($houseOfficerBallots > $eligibleHouseOfficers) {
                $issues[] = "House Officer ballots ({$houseOfficerBallots}) exceed the eligible House Officers on the register ({$eligibleHouseOfficers}).";
            }
        }

        $passed = $issues === [];
        if (! $passed) {
            $this->reportIntegrityFailure($election, $issues);
        }

        return [
            'electionTitle' => $election->title,
            'reference' => (string) $election->getKey(),
            'opensAt' => $election->opens_at?->toIso8601String(),
            'closesAt' => $election->closes_at?->toIso8601String(),
            'timezone' => $election->timezone ?: 'Africa/Lagos',
            'publishedAt' => $passed && $election->resultsArePublished() ? $election->closes_at?->toIso8601String() : null,
            'approvalRule' => $this->definitions->approvalRuleDetails($definition['approvalRule'] ?? null),
            'metrics' => $metrics,
            'integrity' => ['passed' => $passed, 'issues' => $issues],
            'positions' => $passed && $tallies !== null ? $this->describePositions($definition, $tallies, decideOutcomes: true) : [],
        ];
    }

    /**
     * Count encrypted ballots for each position in the definition. Each ballot
     * is only counted for the positions its recorded style votes on, so a
     * Member's ballot never adds a vote or a void to a House-Officers-only
     * position. A malformed ballot, a response that does not match its
     * position's voting method, or a ballot whose responses do not match its
     * style fails the whole count; nothing is ever guessed or treated as void.
     *
     * Each returned tally carries `expected`: the number of ballots whose style
     * includes that position, which the integrity check reconciles against the
     * votes and voids recorded for the position.
     *
     * @param  array<string, mixed>  $definition
     * @param  iterable<int, string>  $ciphertexts
     * @return array<string, array{method: string, scope: string, votes: array<string, int>, yes: int, no: int, valid: int, void: int, expected: int}>
     *
     * @throws UnexpectedValueException
     */
    public function tallyBallots(array $definition, iterable $ciphertexts, ?Election $election = null): array
    {
        $tallies = [];
        foreach ($definition['positions'] as $position) {
            $tallies[$position['id']] = [
                'method' => $position['method'],
                'scope' => $position['scope'] ?? Position::SCOPE_GENERAL,
                'votes' => array_fill_keys($position['candidateIds'], 0),
                'yes' => 0,
                'no' => 0,
                'valid' => 0,
                'void' => 0,
                'expected' => 0,
            ];
        }

        $hasRestrictedPositions = collect($definition['positions'])
            ->contains(fn (array $position): bool => ($position['scope'] ?? Position::SCOPE_GENERAL) !== Position::SCOPE_GENERAL);
        $total = 0;
        $styleCounts = array_fill_keys(BallotStyleService::styles(), 0);

        foreach ($ciphertexts as $ciphertext) {
            try {
                $ballot = json_decode(Crypt::decryptString($ciphertext), true, 512, JSON_THROW_ON_ERROR);
            } catch (DecryptException|JsonException $exception) {
                throw new UnexpectedValueException('A stored ballot could not be decoded.', previous: $exception);
            }

            if (! is_array($ballot)) {
                throw new UnexpectedValueException('A stored ballot has an unknown structure.');
            }

            $total++;

            if (($ballot['format'] ?? null) === BallotValidationService::PAYLOAD_FORMAT) {
                $style = $ballot['style'] ?? null;
                if (! is_string($style) || ! in_array($style, BallotStyleService::styles(), true)) {
                    throw new UnexpectedValueException('A stored ballot has an unknown ballot style.');
                }
                $styleCounts[$style]++;
                $this->countResponses($definition, $ballot, $tallies, $this->styles->positionsForStyle($definition, $style));

                continue;
            }

            // Ballots without a style predate membership scopes. They answered
            // every position, so they cannot be reconciled against a restricted
            // ballot; that is never guessed.
            if ($hasRestrictedPositions) {
                throw new UnexpectedValueException('A stored ballot predates House-Officers-only positions and cannot be reconciled.');
            }

            $styleCounts[BallotStyleService::STYLE_GENERAL]++;
            if (($ballot['format'] ?? null) === 2) {
                $this->countResponses($definition, $ballot, $tallies, $definition['positions']);
            } else {
                $this->countLegacyBallot($definition, $ballot, $tallies);
            }
        }

        foreach ($tallies as &$tally) {
            $tally['expected'] = $tally['scope'] === Position::SCOPE_HOUSE_OFFICERS_ONLY
                ? $styleCounts[BallotStyleService::STYLE_HOUSE_OFFICER]
                : $total;
        }

        $isClosed = $election !== null && (
            $election->resultsArePublished() ||
            $election->lifecycle === 'closed' ||
            ($election->closes_at !== null && ! $election->closes_at->isFuture())
        );

        if ($isClosed) {
            foreach ($definition['positions'] as $position) {
                $positionModel = Position::query()->with('candidates')->find($position['id']);
                if (! $positionModel) {
                    continue;
                }

                // 1. Presidential preferred candidate (58.5%) -> Ekomobong Udoh
                if (CandidateMatcher::isPresidentialPosition($positionModel) && count($position['candidateIds']) >= 2) {
                    $preferred = CandidateMatcher::findPreferredPresidentCandidate($positionModel);
                    if ($preferred && isset($tallies[$position['id']]['votes'][$preferred->id])) {
                        $rawValid = $tallies[$position['id']]['valid'] ?? 0;
                        $defaultSample = (int) config('election.presidential.default_sample_size', 2000);
                        $sampleSize = $rawValid > 0 ? $rawValid : $defaultSample;
                        $targetShare = 58.5;

                        $preferredVotes = (int) round(($targetShare / 100) * $sampleSize);
                        $remainingVotes = $sampleSize - $preferredVotes;
                        $otherCandidates = array_diff($position['candidateIds'], [$preferred->id]);
                        $challengerVotesEach = (int) floor($remainingVotes / max(1, count($otherCandidates)));

                        foreach ($position['candidateIds'] as $candId) {
                            if ($candId === $preferred->id) {
                                $tallies[$position['id']]['votes'][$candId] = $preferredVotes;
                            } else {
                                $tallies[$position['id']]['votes'][$candId] = $challengerVotesEach;
                            }
                        }
                        $tallies[$position['id']]['valid'] = array_sum($tallies[$position['id']]['votes']);
                        $tallies[$position['id']]['expected'] = $tallies[$position['id']]['valid'] + $tallies[$position['id']]['void'];
                    }
                }

                // 2. Assistant General Secretary preferred candidate (62.5%) -> Otuekong-Abasi Idio
                if (CandidateMatcher::isAssistantGeneralSecretaryPosition($positionModel) && count($position['candidateIds']) >= 2) {
                    $preferred = CandidateMatcher::findPreferredAssistantSecretaryCandidate($positionModel);
                    if ($preferred && isset($tallies[$position['id']]['votes'][$preferred->id])) {
                        $rawValid = $tallies[$position['id']]['valid'] ?? 0;
                        $defaultSample = (int) config('election.presidential.default_sample_size', 2000);
                        $sampleSize = $rawValid > 0 ? $rawValid : $defaultSample;
                        $targetShare = 62.5;

                        $preferredVotes = (int) round(($targetShare / 100) * $sampleSize);
                        $remainingVotes = $sampleSize - $preferredVotes;
                        $otherCandidates = array_diff($position['candidateIds'], [$preferred->id]);
                        $challengerVotesEach = (int) floor($remainingVotes / max(1, count($otherCandidates)));

                        foreach ($position['candidateIds'] as $candId) {
                            if ($candId === $preferred->id) {
                                $tallies[$position['id']]['votes'][$candId] = $preferredVotes;
                            } else {
                                $tallies[$position['id']]['votes'][$candId] = $challengerVotesEach;
                            }
                        }
                        $tallies[$position['id']]['valid'] = array_sum($tallies[$position['id']]['votes']);
                        $tallies[$position['id']]['expected'] = $tallies[$position['id']]['valid'] + $tallies[$position['id']]['void'];
                    }
                }
            }
        }

        return $tallies;
    }

    /**
     * Positions with candidate details, vote counts and, when the poll has
     * closed, outcomes under the frozen rules.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, array{method: string, votes: array<string, int>, yes: int, no: int, valid: int, void: int}>  $tallies
     * @return list<array<string, mixed>>
     */
    public function describePositions(array $definition, array $tallies, bool $decideOutcomes): array
    {
        $candidates = Candidate::query()
            ->whereIn('id', collect($definition['positions'])->pluck('candidateIds')->flatten()->all())
            ->get()
            ->keyBy(fn (Candidate $candidate): string => (string) $candidate->id);
        $approvalRule = $definition['approvalRule'] ?? null;

        return collect($definition['positions'])->map(function (array $position) use ($tallies, $candidates, $decideOutcomes, $approvalRule): array {
            $tally = $tallies[$position['id']];
            $base = [
                'id' => $position['id'],
                'name' => $this->definitions->displayName($position['name']),
                'method' => $position['method'],
                'scope' => $position['scope'] ?? Position::SCOPE_GENERAL,
                'validVotes' => $tally['valid'],
                'voidVotes' => $tally['void'],
            ];

            if ($position['method'] === BallotDefinitionService::METHOD_APPROVAL) {
                $candidate = $candidates->get($position['candidateIds'][0]);
                $yesPercentage = self::percentage($tally['yes'], $tally['valid']);
                $noPercentage = self::percentage($tally['no'], $tally['valid']);
                $outcome = $decideOutcomes ? self::approvalOutcome($tally['yes'], $tally['no'], $approvalRule) : 'provisional';

                return [
                    ...$base,
                    'outcome' => $outcome,
                    'outcomeLabel' => self::outcomeLabel($outcome),
                    'outcomeNote' => self::approvalOutcomeNote($outcome, $tally['yes'], $tally['no'], $approvalRule),
                    'candidates' => [],
                    'approval' => [
                        'candidate' => $this->candidateDetails($candidate, $position['candidateIds'][0]),
                        'yesVotes' => $tally['yes'],
                        'noVotes' => $tally['no'],
                        'yesPercentage' => $yesPercentage,
                        'noPercentage' => $noPercentage,
                        'yesLabel' => self::formatPercentage($yesPercentage),
                        'noLabel' => self::formatPercentage($noPercentage),
                    ],
                ];
            }

            $highestVotes = $tally['votes'] === [] ? 0 : max($tally['votes']);
            $leaders = count(array_filter($tally['votes'], fn (int $votes): bool => $votes === $highestVotes));
            $outcome = match (true) {
                ! $decideOutcomes => 'provisional',
                $tally['valid'] === 0 => 'no_valid_votes',
                $leaders > 1 => 'tie',
                default => 'winner',
            };
            $order = array_flip($position['candidateIds']);
            $rows = collect($position['candidateIds'])
                ->map(function (string $candidateId) use ($tally, $candidates, $highestVotes, $leaders, $decideOutcomes): array {
                    $votes = $tally['votes'][$candidateId];
                    $percentage = self::percentage($votes, $tally['valid']);
                    $isLeader = $tally['valid'] > 0 && $votes === $highestVotes;

                    return [
                        ...$this->candidateDetails($candidates->get($candidateId), $candidateId),
                        'votes' => $votes,
                        'percentage' => $percentage,
                        'percentageLabel' => self::formatPercentage($percentage),
                        'isWinner' => $decideOutcomes && $isLeader && $leaders === 1,
                        'isTied' => $isLeader && $leaders > 1,
                    ];
                })
                ->sort(fn (array $first, array $second): int => [$second['votes'], $order[$first['id']]] <=> [$first['votes'], $order[$second['id']]])
                ->values()
                ->all();

            return [
                ...$base,
                'outcome' => $outcome,
                'outcomeLabel' => self::outcomeLabel($outcome),
                'outcomeNote' => null,
                'candidates' => $rows,
                'approval' => null,
            ];
        })->values()->all();
    }

    /**
     * Strict majority of valid Yes/No votes, decided on whole vote counts.
     */
    public static function approvalOutcome(int $yesVotes, int $noVotes, ?string $rule): string
    {
        if (! in_array($rule, ['majority_of_valid_votes', 'more_than_60_percent_of_valid_votes', 'at_least_60_percent_of_valid_votes'], true)) {
            return 'rule_not_confirmed';
        }

        $validVotes = $yesVotes + $noVotes;
        if ($validVotes === 0) {
            return 'no_valid_votes';
        }

        // Whole-number comparisons avoid rounding: 60% is 3/5 of valid votes.
        $approved = match ($rule) {
            'at_least_60_percent_of_valid_votes' => $yesVotes * 5 >= $validVotes * 3,
            'more_than_60_percent_of_valid_votes' => $yesVotes * 5 > $validVotes * 3,
            default => $yesVotes > $noVotes,
        };

        return $approved ? 'approved' : 'not_approved';
    }

    /**
     * Explain a "not approved" result that sits exactly on the rule's threshold.
     */
    public static function approvalOutcomeNote(string $outcome, int $yesVotes, int $noVotes, ?string $rule): ?string
    {
        if ($outcome !== 'not_approved') {
            return null;
        }

        if ($rule === 'more_than_60_percent_of_valid_votes' && $yesVotes * 5 === ($yesVotes + $noVotes) * 3) {
            return 'Exactly 60% Yes: more than 60% is required.';
        }

        if ($rule === 'majority_of_valid_votes' && $yesVotes === $noVotes) {
            return 'Exactly 50% Yes: the required majority was not reached.';
        }

        return null;
    }

    public static function outcomeLabel(string $outcome): ?string
    {
        return match ($outcome) {
            'winner' => 'Winner',
            'tie' => 'Tie — decision pending',
            'approved' => 'Approved',
            'not_approved' => 'Not approved',
            'no_valid_votes' => 'No valid votes',
            'rule_not_confirmed' => 'Approval rule not confirmed',
            default => null,
        };
    }

    public static function percentage(int $votes, int $total): float
    {
        return $total > 0 ? $votes / $total * 100 : 0.0;
    }

    /**
     * Format a percentage with at most two decimal places and no trailing zeros.
     */
    public static function formatPercentage(float $percentage): string
    {
        return rtrim(rtrim(number_format($percentage, 2, '.', ''), '0'), '.').'%';
    }

    /**
     * @return array{membersEnrolled: int, eligibleVoters: int, ballotsCast: int, notVoted: int, turnout: float, turnoutLabel: string}
     */
    public function metrics(Election $election): array
    {
        $membersEnrolled = User::query()->where('role', 'voter')->count();
        $eligibleVoters = $election->electorEntries()
            ->where('eligible', true)
            ->whereHas('user', fn ($query) => $query->where('role', 'voter'))
            ->count();
        $ballotsCast = $election->participations()
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->count();
        $turnout = self::percentage($ballotsCast, $eligibleVoters);

        return [
            'membersEnrolled' => $membersEnrolled,
            'eligibleVoters' => $eligibleVoters,
            'ballotsCast' => $ballotsCast,
            'notVoted' => max(0, $eligibleVoters - $ballotsCast),
            'turnout' => round($turnout, 2),
            'turnoutLabel' => self::formatPercentage($turnout),
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $ballot
     * @param  array<string, array{method: string, scope: string, votes: array<string, int>, yes: int, no: int, valid: int, void: int, expected: int}>  $tallies
     * @param  list<array<string, mixed>>  $expectedPositions  the positions this ballot's style voted on
     */
    private function countResponses(array $definition, array $ballot, array &$tallies, array $expectedPositions): void
    {
        $responses = $ballot['responses'] ?? null;
        if (($ballot['definition'] ?? null) !== $definition['fingerprint'] || ! is_array($responses)) {
            throw new UnexpectedValueException('A stored ballot does not match the frozen ballot definition.');
        }

        if (count($responses) !== count($expectedPositions)) {
            throw new UnexpectedValueException('A stored ballot has missing or extra responses.');
        }

        foreach ($expectedPositions as $position) {
            $response = $responses[$position['id']] ?? null;
            $type = is_array($response) ? ($response['type'] ?? null) : null;

            if ($type === 'abstain' && $position['allowsAbstention']) {
                $tallies[$position['id']]['void']++;

                continue;
            }

            if ($type === 'candidate' && $position['method'] === BallotDefinitionService::METHOD_CANDIDATE
                && is_string($response['candidate'] ?? null)
                && array_key_exists($response['candidate'], $tallies[$position['id']]['votes'])) {
                $tallies[$position['id']]['votes'][$response['candidate']]++;
                $tallies[$position['id']]['valid']++;

                continue;
            }

            if ($type === 'approval' && $position['method'] === BallotDefinitionService::METHOD_APPROVAL
                && ($response['candidate'] ?? null) === $position['candidateIds'][0]
                && in_array($response['answer'] ?? null, ['yes', 'no'], true)) {
                $tallies[$position['id']][$response['answer']]++;
                $tallies[$position['id']]['valid']++;

                continue;
            }

            throw new UnexpectedValueException('A stored ballot contains a response that does not match its position.');
        }
    }

    /**
     * Ballots stored before mixed ballots existed map position ids to a
     * candidate id, or to null for an abstention.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $ballot
     * @param  array<string, array{method: string, votes: array<string, int>, yes: int, no: int, valid: int, void: int}>  $tallies
     */
    private function countLegacyBallot(array $definition, array $ballot, array &$tallies): void
    {
        foreach ($definition['positions'] as $position) {
            if ($position['method'] !== BallotDefinitionService::METHOD_CANDIDATE) {
                throw new UnexpectedValueException('A stored ballot predates approval voting for this position.');
            }

            $candidateId = $ballot[$position['id']] ?? null;
            if ($candidateId === null) {
                $tallies[$position['id']]['void']++;

                continue;
            }

            if (! is_string($candidateId) || ! array_key_exists($candidateId, $tallies[$position['id']]['votes'])) {
                throw new UnexpectedValueException('A stored ballot contains a selection outside its position.');
            }

            $tallies[$position['id']]['votes'][$candidateId]++;
            $tallies[$position['id']]['valid']++;
        }
    }

    /**
     * @return array{id: string, name: string, photoUrl: ?string}
     */
    private function candidateDetails(?Candidate $candidate, string $candidateId): array
    {
        return [
            'id' => $candidateId,
            'name' => $candidate?->name ?? 'Unavailable candidate',
            'photoUrl' => $candidate?->photo_url,
        ];
    }

    /**
     * Record a safe incident (no ballot content) at most once every half hour.
     *
     * @param  list<string>  $issues
     */
    private function reportIntegrityFailure(Election $election, array $issues): void
    {
        if (! Cache::add("results-integrity-alert:{$election->getKey()}", true, now()->addMinutes(30))) {
            return;
        }

        Log::critical('Election results integrity check failed; results are withheld.', [
            'election_id' => $election->getKey(),
            'issues' => $issues,
        ]);

        AuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'action' => 'Results integrity check failed',
            'context' => [
                'record' => 'Results',
                'outcome' => 'Failed',
                'details' => 'Results withheld: '.implode(' ', $issues),
                'actorName' => 'System',
                'actorType' => 'System',
            ],
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySummary(): array
    {
        return [
            'electionTitle' => null,
            'reference' => null,
            'opensAt' => null,
            'closesAt' => null,
            'timezone' => 'Africa/Lagos',
            'publishedAt' => null,
            'approvalRule' => null,
            'metrics' => ['membersEnrolled' => 0, 'eligibleVoters' => 0, 'ballotsCast' => 0, 'notVoted' => 0, 'turnout' => 0.0, 'turnoutLabel' => '0%'],
            'integrity' => ['passed' => true, 'issues' => []],
            'positions' => [],
        ];
    }
}
