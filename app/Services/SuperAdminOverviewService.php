<?php

namespace App\Services;

use App\Models\Election;
use App\Models\User;
use App\Support\ElectionResults;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * Read-only aggregate view of an election for the super admin dashboard.
 *
 * Standings only ever contain per-candidate or per-answer totals. Provisional totals are
 * released in whole batches of accepted ballots so that comparing two
 * consecutive updates never isolates a single voter's choice.
 */
class SuperAdminOverviewService
{
    public function __construct(
        private ElectionResults $results,
        private BallotDefinitionService $definitions,
    ) {}

    /**
     * @return array{
     *     serverNow: string,
     *     refreshIntervalSeconds: int,
     *     election: array{id: string, title: string, heading: string, timezone: string, status: string, opensAt: ?string, closesAt: ?string}|null,
     *     metrics: array{membersEnrolled: int, eligibleVoters: int, ballotsCast: int, turnout: float, turnoutLabel: string},
     *     participation: array{voted: int, notVoted: int, turnout: float, turnoutLabel: string, reconciled: bool, issues: list<string>},
     *     standings: array{
     *         state: string,
     *         phase: string,
     *         batchSize: int,
     *         reportedBallots: int,
     *         pendingBallots: int,
     *         positions: list<array<string, mixed>>
     *     }
     * }
     */
    public function snapshot(?Election $election, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(fn (): array => [
            'serverNow' => $now->toIso8601String(),
            'refreshIntervalSeconds' => $election?->refreshIntervalSeconds() ?? (int) config('election.default_refresh_interval_seconds'),
            'election' => $election ? $this->electionDetails($election) : null,
            ...$this->participationFigures($election),
            'standings' => $this->standings($election, $now),
        ]);
    }

    /**
     * @return array{id: string, title: string, heading: string, timezone: string, status: string, opensAt: ?string, closesAt: ?string}
     */
    private function electionDetails(Election $election): array
    {
        $status = $election->pollStatus();
        if ($status === 'closed' && $election->resultsArePublished()) {
            $status = 'published';
        }

        return [
            'id' => $election->getKey(),
            'title' => $election->title,
            'heading' => 'Election '.$election->year,
            'timezone' => $election->timezone,
            'status' => $status,
            'opensAt' => $election->opens_at?->toIso8601String(),
            'closesAt' => $election->closes_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{
     *     metrics: array{membersEnrolled: int, eligibleVoters: int, ballotsCast: int, turnout: float, turnoutLabel: string},
     *     participation: array{voted: int, notVoted: int, turnout: float, turnoutLabel: string, reconciled: bool, issues: list<string>}
     * }
     */
    private function participationFigures(?Election $election): array
    {
        $membersEnrolled = User::query()->where('role', 'voter')->count();
        $eligibleVoters = 0;
        $ballotsCast = 0;
        $issues = [];

        if ($election) {
            $eligibleRegister = User::query()
                ->where('role', 'voter')
                ->whereHas('electorEntries', fn (Builder $query) => $query
                    ->where('election_id', $election->getKey())
                    ->where('eligible', true));
            $submittedParticipation = fn (Builder $query) => $query
                ->where('election_id', $election->getKey())
                ->where('status', 'submitted')
                ->whereNotNull('submitted_at');

            $eligibleVoters = (clone $eligibleRegister)->count();
            $ballotsCast = $election->participations()
                ->where('status', 'submitted')
                ->whereNotNull('submitted_at')
                ->count();
            $eligibleVotersWhoVoted = (clone $eligibleRegister)->whereHas('participations', $submittedParticipation)->count();
            $storedBallots = $election->ballotEnvelopes()->count();

            if ($storedBallots !== $ballotsCast) {
                $issues[] = "Stored ballots ({$storedBallots}) do not match submitted participation records ({$ballotsCast}).";
            }

            if ($eligibleVotersWhoVoted !== $ballotsCast) {
                $unregistered = $ballotsCast - $eligibleVotersWhoVoted;
                $issues[] = "{$unregistered} submitted ballot(s) do not match a member on the eligible register.";
            }
        }

        $turnout = $eligibleVoters > 0 ? (float) ($ballotsCast / $eligibleVoters * 100) : 0.0;

        return [
            'metrics' => [
                'membersEnrolled' => $membersEnrolled,
                'eligibleVoters' => $eligibleVoters,
                'ballotsCast' => $ballotsCast,
                'turnout' => $turnout,
                'turnoutLabel' => self::formatPercentage($turnout),
            ],
            'participation' => [
                'voted' => $ballotsCast,
                'notVoted' => max(0, $eligibleVoters - $ballotsCast),
                'turnout' => $turnout,
                'turnoutLabel' => self::formatPercentage($turnout),
                'reconciled' => $issues === [],
                'issues' => $issues,
            ],
        ];
    }

    /**
     * @return array{state: string, phase: string, batchSize: int, reportedBallots: int, pendingBallots: int, positions: list<array<string, mixed>>}
     */
    private function standings(?Election $election, CarbonImmutable $now): array
    {
        $batchSize = (int) config('election.live_standings_batch_size');
        $empty = [
            'state' => 'no_election',
            'phase' => 'provisional',
            'batchSize' => $batchSize,
            'reportedBallots' => 0,
            'pendingBallots' => 0,
            'positions' => [],
        ];

        if (! $election) {
            return $empty;
        }

        $definition = $this->definitions->forElection($election);
        $isOfficial = $election->resultsArePublished();
        $storedBallots = $election->ballotEnvelopes()->count();
        $ciphertexts = $isOfficial
            ? $election->ballotEnvelopes()->pluck('ciphertext')
            : $this->releasedProvisionalBallots($election, $now, $batchSize);

        try {
            $tallies = $this->results->tallyBallots($definition, $ciphertexts);
        } catch (UnexpectedValueException) {
            return [...$empty, 'state' => 'integrity_failure', 'phase' => $isOfficial ? 'official' : 'provisional'];
        }

        return [
            'state' => $definition['positions'] === [] ? 'no_positions' : 'available',
            'phase' => $isOfficial ? 'official' : 'provisional',
            'batchSize' => $batchSize,
            'reportedBallots' => $ciphertexts->count(),
            'pendingBallots' => max(0, $storedBallots - $ciphertexts->count()),
            'positions' => collect($this->results->describePositions($definition, $tallies, decideOutcomes: $isOfficial))
                ->map(fn (array $position): array => $this->positionStanding($position))
                ->values()
                ->all(),
        ];
    }

    /**
     * Ballots are released in arrival order, in whole batches only. Ballots from
     * the current second are held back so that a released batch can never gain
     * an earlier ballot later on.
     *
     * @return Collection<int, string>
     */
    private function releasedProvisionalBallots(Election $election, CarbonImmutable $now, int $batchSize): Collection
    {
        $settledBallots = $election->ballotEnvelopes()->where('created_at', '<', $now->startOfSecond());
        $releasable = intdiv((clone $settledBallots)->count(), $batchSize) * $batchSize;

        if ($releasable === 0) {
            return collect();
        }

        return $settledBallots
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($releasable)
            ->pluck('ciphertext');
    }

    /**
     * Shape a described position for the dashboard. Candidate races carry
     * leading/trailing indicators; Yes/No positions carry their two totals.
     * Outcomes are only included once the poll has closed.
     *
     * @param  array<string, mixed>  $position
     * @return array<string, mixed>
     */
    private function positionStanding(array $position): array
    {
        $validVotes = $position['validVotes'];
        $candidates = $position['candidates'];
        $highestVotes = $candidates === [] ? 0 : max(array_column($candidates, 'votes'));
        $leaderCount = count(array_filter($candidates, fn (array $candidate): bool => $candidate['votes'] === $highestVotes));

        return [
            'id' => $position['id'],
            'name' => $position['name'],
            'method' => $position['method'],
            'validVotes' => $validVotes,
            'voidVotes' => $position['voidVotes'],
            'outcome' => $position['outcome'] === 'provisional' ? null : $position['outcome'],
            'outcomeLabel' => $position['outcome'] === 'provisional' ? null : $position['outcomeLabel'],
            'approval' => $position['approval'],
            'candidates' => array_map(fn (array $candidate, int $index): array => [
                'id' => $candidate['id'],
                'name' => $candidate['name'],
                'specialty' => $candidate['specialty'],
                'photoUrl' => $candidate['photoUrl'],
                'votes' => $candidate['votes'],
                'percentage' => $candidate['percentage'],
                'percentageLabel' => $candidate['percentageLabel'],
                'status' => match (true) {
                    $validVotes === 0 => 'awaiting',
                    $candidate['votes'] === $highestVotes && $leaderCount > 1 => 'tied',
                    $candidate['votes'] === $highestVotes => 'leading',
                    default => 'trailing',
                },
                'rank' => $index + 1,
            ], $candidates, array_keys($candidates)),
        ];
    }

    /**
     * Format a percentage with at most two decimal places and no trailing zeros.
     */
    public static function formatPercentage(float $percentage): string
    {
        return ElectionResults::formatPercentage($percentage);
    }
}
