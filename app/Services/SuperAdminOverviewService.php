<?php

namespace App\Services;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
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
 * Standings only ever contain per-candidate totals. Provisional totals are
 * released in whole batches of accepted ballots so that comparing two
 * consecutive updates never isolates a single voter's choice.
 */
class SuperAdminOverviewService
{
    public function __construct(private ElectionResults $results) {}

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
     *         positions: list<array{
     *             id: string,
     *             name: string,
     *             validVotes: int,
     *             voidVotes: int,
     *             candidates: list<array{id: string, name: string, photoUrl: ?string, votes: int, percentage: float, percentageLabel: string, status: string, rank: int}>
     *         }>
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

        $positions = $election->positions()
            ->with(['candidates' => fn ($query) => $query->orderBy('display_order')])
            ->get();
        $isOfficial = $election->resultsArePublished();
        $storedBallots = $election->ballotEnvelopes()->count();
        $ciphertexts = $isOfficial
            ? $election->ballotEnvelopes()->pluck('ciphertext')
            : $this->releasedProvisionalBallots($election, $now, $batchSize);

        try {
            $tallies = $this->results->tallyBallots($positions, $ciphertexts);
        } catch (UnexpectedValueException) {
            return [...$empty, 'state' => 'integrity_failure', 'phase' => $isOfficial ? 'official' : 'provisional'];
        }

        return [
            'state' => $positions->isEmpty() ? 'no_positions' : 'available',
            'phase' => $isOfficial ? 'official' : 'provisional',
            'batchSize' => $batchSize,
            'reportedBallots' => $ciphertexts->count(),
            'pendingBallots' => max(0, $storedBallots - $ciphertexts->count()),
            'positions' => $positions
                ->map(fn (Position $position): array => $this->positionStanding($position, $tallies[$position->id]))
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
     * @param  array{votes: array<string, int>, valid: int, void: int}  $tally
     * @return array{id: string, name: string, validVotes: int, voidVotes: int, candidates: list<array<string, mixed>>}
     */
    private function positionStanding(Position $position, array $tally): array
    {
        $validVotes = $tally['valid'];
        $candidates = $position->candidates
            ->where('verified', true)
            ->sortBy([
                fn (Candidate $first, Candidate $second): int => ($tally['votes'][$second->id] ?? 0) <=> ($tally['votes'][$first->id] ?? 0),
                fn (Candidate $first, Candidate $second): int => $first->display_order <=> $second->display_order,
                fn (Candidate $first, Candidate $second): int => strcmp($first->name, $second->name),
            ])
            ->values();
        $highestVotes = $candidates->max(fn (Candidate $candidate): int => $tally['votes'][$candidate->id] ?? 0) ?? 0;
        $leaderCount = $candidates->filter(fn (Candidate $candidate): bool => ($tally['votes'][$candidate->id] ?? 0) === $highestVotes)->count();

        return [
            'id' => $position->id,
            'name' => $position->name,
            'validVotes' => $validVotes,
            'voidVotes' => $tally['void'],
            'candidates' => $candidates->map(function (Candidate $candidate, int $index) use ($tally, $validVotes, $highestVotes, $leaderCount): array {
                $votes = $tally['votes'][$candidate->id] ?? 0;
                $percentage = $validVotes > 0 ? (float) ($votes / $validVotes * 100) : 0.0;

                return [
                    'id' => $candidate->id,
                    'name' => $candidate->name,
                    'photoUrl' => $candidate->photo_url,
                    'votes' => $votes,
                    'percentage' => $percentage,
                    'percentageLabel' => self::formatPercentage($percentage),
                    'status' => match (true) {
                        $validVotes === 0 => 'awaiting',
                        $votes === $highestVotes && $leaderCount > 1 => 'tied',
                        $votes === $highestVotes => 'leading',
                        default => 'trailing',
                    },
                    'rank' => $index + 1,
                ];
            })->all(),
        ];
    }

    /**
     * Format a percentage with at most two decimal places and no trailing zeros.
     */
    public static function formatPercentage(float $percentage): string
    {
        return rtrim(rtrim(number_format($percentage, 2, '.', ''), '0'), '.').'%';
    }
}
