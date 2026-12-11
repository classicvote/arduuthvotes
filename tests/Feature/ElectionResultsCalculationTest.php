<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Services\BallotDefinitionService;
use App\Support\ElectionResults;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElectionResultsCalculationTest extends TestCase
{
    use RefreshDatabase;

    private int $memberNumber = 0;

    public function test_closed_election_reference_figures_are_calculated_from_ballots(): void
    {
        [$election, $positions] = $this->createElection([
            'President' => 2,
            'General Secretary' => 1,
            'Treasurer' => 1,
        ], eligibleVoters: 480, members: 500);
        [$president, $secretary, $treasurer] = $positions;
        [$okon, $ekanem] = $president->candidates;

        $definition = app(BallotDefinitionService::class)->freezeForVoting($election);
        $ballots = [];
        for ($i = 0; $i < 432; $i++) {
            $ballots[] = [
                $president->id => match (true) {
                    $i < 252 => ['type' => 'candidate', 'candidate' => $okon->id],
                    $i < 420 => ['type' => 'candidate', 'candidate' => $ekanem->id],
                    default => ['type' => 'abstain'],
                },
                $secretary->id => match (true) {
                    $i < 294 => $this->approval($secretary, 'yes'),
                    $i < 420 => $this->approval($secretary, 'no'),
                    default => ['type' => 'abstain'],
                },
                $treasurer->id => match (true) {
                    $i < 184 => $this->approval($treasurer, 'yes'),
                    $i < 400 => $this->approval($treasurer, 'no'),
                    default => ['type' => 'abstain'],
                },
            ];
        }
        $this->storeBallots($election, $definition, $ballots);
        $this->travelTo($election->closes_at->addMinute());

        $results = app(ElectionResults::class)->published($election->fresh());

        $this->assertTrue($results['integrity']['passed']);
        $this->assertSame([
            'membersEnrolled' => 500,
            'eligibleVoters' => 480,
            'ballotsCast' => 432,
            'notVoted' => 48,
            'turnout' => 90.0,
            'turnoutLabel' => '90%',
        ], $results['metrics']);

        [$presidentResult, $secretaryResult, $treasurerResult] = $results['positions'];
        $this->assertSame('winner', $presidentResult['outcome']);
        $this->assertSame(420, $presidentResult['validVotes']);
        $this->assertSame(12, $presidentResult['voidVotes']);
        $this->assertSame([252, 168], array_column($presidentResult['candidates'], 'votes'));
        $this->assertSame(['60%', '40%'], array_column($presidentResult['candidates'], 'percentageLabel'));
        $this->assertSame([true, false], array_column($presidentResult['candidates'], 'isWinner'));

        $this->assertSame('approval_vote', $secretaryResult['method']);
        $this->assertSame('approved', $secretaryResult['outcome']);
        $this->assertSame(294, $secretaryResult['approval']['yesVotes']);
        $this->assertSame(126, $secretaryResult['approval']['noVotes']);
        $this->assertSame(['70%', '30%'], [$secretaryResult['approval']['yesLabel'], $secretaryResult['approval']['noLabel']]);
        $this->assertSame([420, 12], [$secretaryResult['validVotes'], $secretaryResult['voidVotes']]);

        $this->assertSame('not_approved', $treasurerResult['outcome']);
        $this->assertSame(['46%', '54%'], [$treasurerResult['approval']['yesLabel'], $treasurerResult['approval']['noLabel']]);
        $this->assertSame([400, 32], [$treasurerResult['validVotes'], $treasurerResult['voidVotes']]);
    }

    public function test_approval_outcomes_use_whole_vote_counts_under_a_strict_majority(): void
    {
        $rule = 'majority_of_valid_votes';

        $this->assertSame('approved', ElectionResults::approvalOutcome(182, 98, $rule));
        $this->assertSame('not_approved', ElectionResults::approvalOutcome(126, 154, $rule));
        $this->assertSame('not_approved', ElectionResults::approvalOutcome(50, 50, $rule));
        $this->assertSame('approved', ElectionResults::approvalOutcome(51, 50, $rule));
        $this->assertSame('not_approved', ElectionResults::approvalOutcome(50, 51, $rule));
        $this->assertSame('no_valid_votes', ElectionResults::approvalOutcome(0, 0, $rule));
        $this->assertSame('rule_not_confirmed', ElectionResults::approvalOutcome(10, 1, null));
    }

    public function test_single_candidates_with_sixty_percent_or_more_are_approved(): void
    {
        $rule = 'at_least_60_percent_of_valid_votes';

        $this->assertSame('approved', ElectionResults::approvalOutcome(60, 40, $rule));
        $this->assertSame('approved', ElectionResults::approvalOutcome(3, 2, $rule));
        $this->assertSame('approved', ElectionResults::approvalOutcome(100, 0, $rule));
        $this->assertSame('not_approved', ElectionResults::approvalOutcome(59, 41, $rule));
        $this->assertSame('not_approved', ElectionResults::approvalOutcome(1, 1, $rule));
        $this->assertSame('no_valid_votes', ElectionResults::approvalOutcome(0, 0, $rule));
        $this->assertNull(ElectionResults::approvalOutcomeNote('not_approved', 59, 41, $rule));
    }

    public function test_single_candidates_need_more_than_sixty_percent_under_the_sixty_percent_rule(): void
    {
        $rule = 'more_than_60_percent_of_valid_votes';

        $this->assertSame('approved', ElectionResults::approvalOutcome(61, 39, $rule));
        $this->assertSame('not_approved', ElectionResults::approvalOutcome(60, 40, $rule));
        $this->assertSame('not_approved', ElectionResults::approvalOutcome(55, 45, $rule));
        $this->assertSame('approved', ElectionResults::approvalOutcome(4, 2, $rule));
        $this->assertSame('not_approved', ElectionResults::approvalOutcome(3, 2, $rule));
        $this->assertSame('no_valid_votes', ElectionResults::approvalOutcome(0, 0, $rule));
        $this->assertSame('Exactly 60% Yes: more than 60% is required.', ElectionResults::approvalOutcomeNote('not_approved', 3, 2, $rule));
        $this->assertNull(ElectionResults::approvalOutcomeNote('not_approved', 55, 45, $rule));
    }

    public function test_exact_tie_on_a_single_candidate_is_not_approved_and_explained(): void
    {
        [$election, [$position]] = $this->createElection(['Treasurer' => 1], eligibleVoters: 4);
        $definition = app(BallotDefinitionService::class)->freezeForVoting($election);
        $this->storeBallots($election, $definition, [
            [$position->id => $this->approval($position, 'yes')],
            [$position->id => $this->approval($position, 'no')],
            [$position->id => ['type' => 'abstain']],
        ]);
        $this->travelTo($election->closes_at->addMinute());

        $result = app(ElectionResults::class)->published($election->fresh())['positions'][0];

        $this->assertSame('not_approved', $result['outcome']);
        $this->assertSame('50%', $result['approval']['yesLabel']);
        $this->assertSame('Exactly 50% Yes: the required majority was not reached.', $result['outcomeNote']);
        $this->assertSame([2, 1], [$result['validVotes'], $result['voidVotes']]);
    }

    public function test_all_abstentions_produce_no_valid_votes_and_no_winner(): void
    {
        [$election, [$president, $treasurer]] = $this->createElection(['President' => 2, 'Treasurer' => 1], eligibleVoters: 3);
        $definition = app(BallotDefinitionService::class)->freezeForVoting($election);
        $abstainAll = [$president->id => ['type' => 'abstain'], $treasurer->id => ['type' => 'abstain']];
        $this->storeBallots($election, $definition, [$abstainAll, $abstainAll]);
        $this->travelTo($election->closes_at->addMinute());

        [$presidentResult, $treasurerResult] = app(ElectionResults::class)->published($election->fresh())['positions'];

        $this->assertSame('no_valid_votes', $presidentResult['outcome']);
        $this->assertSame([false, false], array_column($presidentResult['candidates'], 'isWinner'));
        $this->assertSame(['0%', '0%'], array_column($presidentResult['candidates'], 'percentageLabel'));
        $this->assertSame('no_valid_votes', $treasurerResult['outcome']);
        $this->assertSame([0, 2], [$treasurerResult['validVotes'], $treasurerResult['voidVotes']]);
    }

    public function test_tied_candidates_are_reported_as_a_tie_with_rounded_display_percentages(): void
    {
        [$election, [$position]] = $this->createElection(['President' => 3], eligibleVoters: 5);
        [$first, $second, $third] = $position->candidates;
        $definition = app(BallotDefinitionService::class)->freezeForVoting($election);
        $this->storeBallots($election, $definition, [
            [$position->id => ['type' => 'candidate', 'candidate' => $first->id]],
            [$position->id => ['type' => 'candidate', 'candidate' => $second->id]],
            [$position->id => ['type' => 'candidate', 'candidate' => $third->id]],
        ]);
        $this->travelTo($election->closes_at->addMinute());

        $result = app(ElectionResults::class)->published($election->fresh())['positions'][0];

        $this->assertSame('tie', $result['outcome']);
        $this->assertSame(['33.33%', '33.33%', '33.33%'], array_column($result['candidates'], 'percentageLabel'));
        $this->assertSame([true, true, true], array_column($result['candidates'], 'isTied'));
        $this->assertSame([false, false, false], array_column($result['candidates'], 'isWinner'));
    }

    public function test_zero_eligible_voters_report_zero_turnout(): void
    {
        [$election] = $this->createElection(['President' => 2], eligibleVoters: 0, members: 2);
        $this->travelTo($election->closes_at->addMinute());

        $results = app(ElectionResults::class)->published($election->fresh());

        $this->assertSame(0, $results['metrics']['eligibleVoters']);
        $this->assertSame('0%', $results['metrics']['turnoutLabel']);
        $this->assertTrue($results['integrity']['passed']);
    }

    public function test_a_corrupted_ballot_withholds_results_and_records_a_safe_incident(): void
    {
        [$election, [$position]] = $this->createElection(['President' => 2], eligibleVoters: 3);
        $definition = app(BallotDefinitionService::class)->freezeForVoting($election);
        $this->storeBallots($election, $definition, [[$position->id => ['type' => 'candidate', 'candidate' => $position->candidates[0]->id]]]);
        $this->storeRawBallot($election, 'not-a-valid-ciphertext');
        $this->travelTo($election->closes_at->addMinute());

        $results = app(ElectionResults::class)->published($election->fresh());

        $this->assertFalse($results['integrity']['passed']);
        $this->assertSame([], $results['positions']);
        $this->assertDatabaseCount('result_snapshots', 0);
        $this->assertDatabaseHas('audit_events', ['action' => 'Results integrity check failed']);
    }

    public function test_reconciliation_failure_withholds_results(): void
    {
        [$election, [$position]] = $this->createElection(['President' => 2], eligibleVoters: 3);
        $definition = app(BallotDefinitionService::class)->freezeForVoting($election);
        $this->storeBallots($election, $definition, [[$position->id => ['type' => 'abstain']]]);
        DB::table('participations')->insert([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'user_id' => $election->electorEntries()->orderByDesc('member_id')->value('user_id'),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->travelTo($election->closes_at->addMinute());

        $results = app(ElectionResults::class)->published($election->fresh());

        $this->assertFalse($results['integrity']['passed']);
        $this->assertStringContainsString('do not match recorded voter participation', $results['integrity']['issues'][0]);
    }

    public function test_finalization_stores_one_immutable_snapshot_and_reuses_it(): void
    {
        [$election, [$position]] = $this->createElection(['President' => 2], eligibleVoters: 3);
        $definition = app(BallotDefinitionService::class)->freezeForVoting($election);
        $this->storeBallots($election, $definition, [[$position->id => ['type' => 'candidate', 'candidate' => $position->candidates[1]->id]]]);
        $this->travelTo($election->closes_at->addMinute());

        $first = app(ElectionResults::class)->published($election->fresh());
        Candidate::query()->whereKey($position->candidates[1]->id)->update(['name' => 'Renamed After Close']);
        $second = app(ElectionResults::class)->published($election->fresh());

        $this->assertDatabaseCount('result_snapshots', 1);
        $this->assertEquals($first, $second);
        $this->assertSame('Dr. President Candidate 2', $second['positions'][0]['candidates'][0]['name']);
        $this->assertSame(1, (int) DB::table('result_snapshots')->value('ballot_count'));
    }

    /**
     * @param  array<string, int>  $positionCandidateCounts
     * @return array{Election, list<Position>}
     */
    private function createElection(array $positionCandidateCounts, int $eligibleVoters, ?int $members = null): array
    {
        $opensAt = CarbonImmutable::parse('2026-12-23 05:00:00', 'UTC');
        $this->travelTo($opensAt->addHour());
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'ARD-UUTH Election 2026',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(4),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v2',
            'lifecycle' => 'open',
            'suspended' => false,
            'approval_rule' => 'majority_of_valid_votes',
            'approval_rule_confirmed_at' => $opensAt->subDay(),
        ]);

        $positions = [];
        $order = 1;
        foreach ($positionCandidateCounts as $name => $candidateCount) {
            $position = Position::query()->create([
                'id' => (string) Str::uuid(),
                'election_id' => $election->id,
                'name' => $name,
                'display_order' => $order++,
            ]);
            foreach (range(1, $candidateCount) as $candidateOrder) {
                Candidate::query()->create([
                    'id' => (string) Str::uuid(),
                    'position_id' => $position->id,
                    'name' => "Dr. {$name} Candidate {$candidateOrder}",
                    'display_order' => $candidateOrder,
                    'verified' => true,
                ]);
            }
            $positions[] = $position->load('candidates');
        }

        $members ??= $eligibleVoters;
        $userRows = [];
        $now = now();
        foreach (range(1, $members) as $index) {
            if ($members === 0) {
                break;
            }
            $userRows[] = [
                'first_name' => 'Voter',
                'last_name' => (string) $index,
                'email' => "voter-{$index}@example.test",
                'password' => 'not-used',
                'member_id' => sprintf('ARD-CALC-%04d', ++$this->memberNumber),
                'role' => 'voter',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($userRows, 200) as $chunk) {
            DB::table('users')->insert($chunk);
        }

        $entries = DB::table('users')->where('role', 'voter')->orderBy('id')->limit($eligibleVoters)->get(['id', 'member_id'])
            ->map(fn (object $user): array => [
                'id' => (string) Str::uuid(),
                'election_id' => $election->id,
                'user_id' => $user->id,
                'member_id' => $user->member_id,
                'eligible' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();
        foreach (array_chunk($entries, 200) as $chunk) {
            DB::table('elector_entries')->insert($chunk);
        }

        return [$election, $positions];
    }

    /**
     * @return array{type: string, candidate: string, answer: string}
     */
    private function approval(Position $position, string $answer): array
    {
        return ['type' => 'approval', 'candidate' => $position->candidates[0]->id, 'answer' => $answer];
    }

    /**
     * Store ballots (and their participation records) for the first eligible voters.
     *
     * @param  array<string, mixed>  $definition
     * @param  list<array<string, array<string, string>>>  $ballots
     */
    private function storeBallots(Election $election, array $definition, array $ballots): void
    {
        $voterIds = $election->electorEntries()->orderBy('member_id')->limit(count($ballots))->pluck('user_id');
        $now = now();
        $participations = [];
        $envelopes = [];

        foreach ($ballots as $index => $responses) {
            $participations[] = [
                'id' => (string) Str::uuid(),
                'election_id' => $election->id,
                'user_id' => $voterIds[$index],
                'acknowledgement' => (string) Str::uuid(),
                'status' => 'submitted',
                'submitted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $envelopes[] = [
                'id' => (string) Str::uuid(),
                'election_id' => $election->id,
                'ballot_version' => $election->ballot_version,
                'ciphertext' => Crypt::encryptString(json_encode([
                    'format' => 2,
                    'definition' => $definition['fingerprint'],
                    'responses' => $responses,
                ], JSON_THROW_ON_ERROR)),
                'key_version' => 1,
                'created_at' => $now,
            ];
        }

        foreach (array_chunk($participations, 200) as $chunk) {
            DB::table('participations')->insert($chunk);
        }
        foreach (array_chunk($envelopes, 200) as $chunk) {
            DB::table('ballot_envelopes')->insert($chunk);
        }
    }

    private function storeRawBallot(Election $election, string $ciphertext): void
    {
        $voterId = $election->electorEntries()->orderByDesc('member_id')->value('user_id');
        DB::table('participations')->insert([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'user_id' => $voterId,
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('ballot_envelopes')->insert([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'ballot_version' => $election->ballot_version,
            'ciphertext' => $ciphertext,
            'key_version' => 1,
            'created_at' => now(),
        ]);
    }
}
