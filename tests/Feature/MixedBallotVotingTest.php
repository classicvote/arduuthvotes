<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BallotEnvelope;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Tests\TestCase;

class MixedBallotVotingTest extends TestCase
{
    use RefreshDatabase;

    public function test_voting_method_follows_the_number_of_approved_candidates(): void
    {
        $election = $this->createElection();
        $contested = $this->createPosition($election, 'PRESIDENT', 1, approved: 2);
        $single = $this->createPosition($election, 'GENERAL SECRETARY', 2, approved: 1, pending: 2);
        $large = $this->createPosition($election, 'Treasurer', 3, approved: 5);
        $empty = $this->createPosition($election, 'Welfare Secretary', 4, approved: 0, pending: 1);
        $voter = $this->createVoter($election);

        $ballot = $this->actingAs($voter)
            ->withSession(['election_rules_acknowledged' => true])
            ->get('/ballot')
            ->assertOk()
            ->inertiaProps('ballot');

        $this->assertSame([$contested->id, $single->id, $large->id], array_column($ballot['positions'], 'id'));
        $this->assertNotContains($empty->id, array_column($ballot['positions'], 'id'));
        $this->assertSame(['candidate_selection', 'approval_vote', 'candidate_selection'], array_column($ballot['positions'], 'method'));
        $this->assertSame(['President', 'General Secretary', 'Treasurer'], array_column($ballot['positions'], 'name'));
        $this->assertCount(1, $ballot['positions'][1]['candidates']);
        $this->assertCount(5, $ballot['positions'][2]['candidates']);
        $this->assertSame(
            'Do you approve '.$single->candidates()->where('verified', true)->value('name').' as General Secretary?',
            $ballot['positions'][1]['question'],
        );
        $this->assertSame(64, strlen($ballot['version']));
    }

    public function test_voters_can_vote_yes_no_or_abstain_and_no_counts_as_a_valid_opposing_vote(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1, approved: 2);
        $secretary = $this->createPosition($election, 'General Secretary', 2, approved: 1);
        $presidentCandidate = $president->candidates()->orderBy('display_order')->firstOrFail();
        $secretaryCandidate = $secretary->candidates()->firstOrFail();

        foreach (['yes', 'no', 'no', 'abstain'] as $answer) {
            $voter = $this->createVoter($election);
            $this->actingAs($voter)->post('/ballot', $this->payload($voter, $election, [
                ['position_id' => $president->id, 'type' => 'candidate', 'candidate_id' => $presidentCandidate->id],
                $answer === 'abstain'
                    ? ['position_id' => $secretary->id, 'type' => 'abstain']
                    : ['position_id' => $secretary->id, 'type' => 'approval', 'answer' => $answer],
            ]))->assertRedirect('/success')->assertSessionHasNoErrors();
        }

        $stored = BallotEnvelope::query()->get()->map(fn (BallotEnvelope $envelope): array => json_decode(
            Crypt::decryptString($envelope->ciphertext),
            true,
        )['responses'][$secretary->id]);
        $this->assertContains(['type' => 'approval', 'candidate' => $secretaryCandidate->id, 'answer' => 'no'], $stored->all());
        $this->assertContains(['type' => 'abstain'], $stored->all());

        $this->travelTo($election->closes_at->addMinute());
        $results = $this->actingAs($this->createVoter($election))->get('/results')->assertOk()->inertiaProps('results');
        $secretaryResult = $results['positions'][1];

        $this->assertSame(1, $secretaryResult['approval']['yesVotes']);
        $this->assertSame(2, $secretaryResult['approval']['noVotes']);
        $this->assertSame(3, $secretaryResult['validVotes']);
        $this->assertSame(1, $secretaryResult['voidVotes']);
        $this->assertSame('not_approved', $secretaryResult['outcome']);
        $this->assertSame('More than 50% of valid votes', $results['approvalRule']['label']);
    }

    public function test_invalid_ballot_responses_are_rejected_without_recording_anything(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1, approved: 2);
        $secretary = $this->createPosition($election, 'General Secretary', 2, approved: 1);
        $otherElection = $this->createElection(['year' => 2025]);
        $foreignPosition = $this->createPosition($otherElection, 'President', 1, approved: 2);
        $candidate = $president->candidates()->firstOrFail();
        $secretaryCandidate = $secretary->candidates()->firstOrFail();
        $validPresident = ['position_id' => $president->id, 'type' => 'candidate', 'candidate_id' => $candidate->id];
        $validSecretary = ['position_id' => $secretary->id, 'type' => 'approval', 'answer' => 'yes'];
        $voter = $this->createVoter($election);

        $invalidBallots = [
            'missing position' => [$validPresident],
            'duplicate position' => [$validPresident, $validPresident, $validSecretary],
            'unknown position' => [$validPresident, $validSecretary, ['position_id' => (string) Str::uuid(), 'type' => 'abstain']],
            'position from another election' => [$validPresident, $validSecretary, ['position_id' => $foreignPosition->id, 'type' => 'abstain']],
            'candidate from another election' => [['position_id' => $president->id, 'type' => 'candidate', 'candidate_id' => $foreignPosition->candidates()->value('id')], $validSecretary],
            'yes/no on a contested race' => [['position_id' => $president->id, 'type' => 'approval', 'answer' => 'yes'], $validSecretary],
            'candidate selection on an approval race' => [$validPresident, ['position_id' => $secretary->id, 'type' => 'candidate', 'candidate_id' => $secretaryCandidate->id]],
            'client-chosen candidate on approval' => [$validPresident, [...$validSecretary, 'candidate_id' => $candidate->id]],
            'answer other than yes or no' => [$validPresident, ['position_id' => $secretary->id, 'type' => 'approval', 'answer' => 'maybe']],
            'boolean answer' => [$validPresident, ['position_id' => $secretary->id, 'type' => 'approval', 'answer' => false]],
            'candidate combined with abstention' => [['position_id' => $president->id, 'type' => 'abstain', 'candidate_id' => $candidate->id], $validSecretary],
            'client-supplied vote totals' => [[...$validPresident, 'votes' => 500], $validSecretary],
        ];

        foreach ($invalidBallots as $case => $responses) {
            $this->from('/review')->actingAs($voter)
                ->post('/ballot', $this->payload($voter, $election, $responses))
                ->assertRedirect('/review')
                ->assertSessionHasErrors();
            $this->assertSame(0, BallotEnvelope::query()->count(), "Expected [{$case}] to be rejected.");
        }

        $this->from('/review')->actingAs($voter)
            ->post('/ballot', [...$this->payload($voter, $election, [$validPresident, $validSecretary]), 'eligible' => true])
            ->assertSessionHasErrors('ballot');
        $this->from('/review')->actingAs($voter)
            ->post('/ballot', [...$this->payload($voter, $election, [$validPresident, $validSecretary]), 'ballot_version' => str_repeat('a', 64)])
            ->assertSessionHasErrors('ballot');

        $this->assertDatabaseCount('participations', 0);
        $this->assertDatabaseCount('ballot_envelopes', 0);
    }

    public function test_frozen_ballot_definition_is_not_rebuilt_after_a_ballot_is_stored(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1, approved: 2);
        $secretary = $this->createPosition($election, 'General Secretary', 2, approved: 1);
        $voter = $this->createVoter($election);
        $this->actingAs($voter)->post('/ballot', $this->payload($voter, $election, [
            ['position_id' => $president->id, 'type' => 'abstain'],
            ['position_id' => $secretary->id, 'type' => 'approval', 'answer' => 'no'],
        ]))->assertRedirect('/success');
        $frozenFingerprint = $election->fresh()->ballot_definition['fingerprint'];

        Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $secretary->id,
            'name' => 'Late Approved Candidate',
            'display_order' => 9,
            'verified' => true,
        ]);

        $nextVoter = $this->createVoter($election);
        $ballot = $this->actingAs($nextVoter)
            ->withSession(['election_rules_acknowledged' => true])
            ->get('/ballot')
            ->inertiaProps('ballot');

        $this->assertSame($frozenFingerprint, $ballot['version']);
        $this->assertSame('approval_vote', $ballot['positions'][1]['method']);
        $this->assertCount(1, $ballot['positions'][1]['candidates']);
    }

    public function test_submissions_are_refused_when_suspended_or_at_the_closing_time(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1, approved: 2);
        $voter = $this->createVoter($election);
        $payload = $this->payload($voter, $election, [['position_id' => $president->id, 'type' => 'abstain']]);

        $election->forceFill(['suspended' => true])->save();
        $this->actingAs($voter)->withHeaders(['X-Inertia' => 'true'])->post('/ballot', $payload)->assertForbidden();

        $election->forceFill(['suspended' => false])->save();
        $this->travelTo($election->closes_at);
        $this->actingAs($voter)->post('/ballot', $payload);

        $this->assertDatabaseCount('participations', 0);
        $this->assertDatabaseCount('ballot_envelopes', 0);
    }

    public function test_empty_position_blocks_scheduling_until_it_is_excluded(): void
    {
        $election = $this->createElection(['opens_at' => null, 'closes_at' => null, 'lifecycle' => 'draft']);
        $this->createPosition($election, 'President', 1, approved: 2);
        $empty = $this->createPosition($election, 'WELFARE SECRETARY', 2, approved: 0, pending: 1);
        $admin = $this->actingAsAdmin('super_admin');
        $opensAt = CarbonImmutable::now('UTC')->addDays(2);

        $admin->post('/admin/election-settings/schedule', $this->schedulePayload($opensAt))
            ->assertSessionHasErrors(['settings' => 'Welfare Secretary has no approved candidate. Approve a candidate or exclude the position from the ballot.']);
        $this->assertSame('draft', $election->fresh()->lifecycle);

        $admin->patch("/admin/positions/{$empty->id}/inclusion", ['included' => false])->assertSessionHasNoErrors();
        $admin->post('/admin/election-settings/schedule', $this->schedulePayload($opensAt))->assertSessionHasNoErrors();

        $this->assertSame('open', $election->fresh()->lifecycle);
        $this->assertFalse($empty->fresh()->included);
    }

    public function test_single_candidate_positions_need_a_confirmed_approval_rule_before_scheduling(): void
    {
        $election = $this->createElection([
            'opens_at' => null,
            'closes_at' => null,
            'lifecycle' => 'draft',
            'approval_rule' => null,
            'approval_rule_confirmed_at' => null,
        ]);
        $this->createPosition($election, 'General Secretary', 1, approved: 1);
        $admin = $this->actingAsAdmin('super_admin');
        $opensAt = CarbonImmutable::now('UTC')->addDays(2);

        $admin->post('/admin/election-settings/schedule', $this->schedulePayload($opensAt))
            ->assertSessionHasErrors('settings');
        $this->assertNull($election->fresh()->approval_rule);

        $admin->post('/admin/election-settings/schedule', [...$this->schedulePayload($opensAt), 'approval_rule' => 'majority_of_valid_votes'])
            ->assertSessionHasErrors('approval_rule');

        $admin->post('/admin/election-settings/schedule', [...$this->schedulePayload($opensAt), 'approval_rule' => 'more_than_60_percent_of_valid_votes'])
            ->assertSessionHasNoErrors();

        $this->assertSame('more_than_60_percent_of_valid_votes', $election->fresh()->approval_rule);
        $this->assertNotNull($election->fresh()->approval_rule_confirmed_at);
    }

    public function test_positions_cannot_be_excluded_after_voting_starts_or_by_support_admins(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1, approved: 2);

        $this->actingAsAdmin('support_admin')
            ->patch("/admin/positions/{$position->id}/inclusion", ['included' => false])
            ->assertForbidden();
        $this->actingAsAdmin('election_admin')
            ->patch("/admin/positions/{$position->id}/inclusion", ['included' => false])
            ->assertSessionHasErrors('included');

        $this->assertTrue($position->fresh()->included);
    }

    public function test_an_admin_can_restrict_a_position_to_house_officers_before_voting_starts(): void
    {
        $election = $this->createElection(['opens_at' => null, 'closes_at' => null, 'lifecycle' => 'draft']);
        $position = $this->createPosition($election, 'House Officers Representative', 1, approved: 2);
        $this->assertSame('general', $position->fresh()->voting_scope);

        $this->actingAsAdmin('support_admin')
            ->patch("/admin/positions/{$position->id}/scope", ['voting_scope' => 'house_officers_only'])
            ->assertForbidden();

        $this->actingAsAdmin('election_admin')
            ->patch("/admin/positions/{$position->id}/scope", ['voting_scope' => 'house_officers_only'])
            ->assertSessionHasNoErrors();
        $this->assertSame('house_officers_only', $position->fresh()->voting_scope);

        $this->actingAsAdmin('election_admin')
            ->patch("/admin/positions/{$position->id}/scope", ['voting_scope' => 'nonsense'])
            ->assertSessionHasErrors('voting_scope');
    }

    public function test_a_positions_scope_cannot_change_after_voting_starts(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'House Officers Representative', 1, approved: 2);

        $this->actingAsAdmin('election_admin')
            ->patch("/admin/positions/{$position->id}/scope", ['voting_scope' => 'house_officers_only'])
            ->assertSessionHasErrors('voting_scope');

        $this->assertSame('general', $position->fresh()->voting_scope);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createElection(array $overrides = []): Election
    {
        $opensAt = CarbonImmutable::now('UTC')->subHour();

        return Election::query()->create(array_replace([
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
        ], $overrides));
    }

    private function createPosition(Election $election, string $name, int $order, int $approved, int $pending = 0): Position
    {
        $position = Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'name' => $name,
            'display_order' => $order,
        ]);

        foreach (range(1, $approved + $pending) as $index) {
            if ($approved + $pending === 0) {
                break;
            }

            Candidate::query()->create([
                'id' => (string) Str::uuid(),
                'position_id' => $position->id,
                'name' => "Dr. {$name} Nominee {$index}",
                'display_order' => $index,
                'verified' => $index <= $approved,
            ]);
        }

        return $position;
    }

    private function createVoter(Election $election): User
    {
        $voter = User::factory()->create([
            'member_id' => 'ARD-MIX-'.Str::upper(Str::random(8)),
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $election->electorEntries()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->id,
            'member_id' => $voter->member_id,
            'eligible' => true,
        ]);

        return $voter;
    }

    /**
     * @param  list<array<string, mixed>>  $responses
     * @return array<string, mixed>
     */
    private function payload(User $voter, Election $election, array $responses): array
    {
        $version = $this->actingAs($voter)
            ->withSession(['election_rules_acknowledged' => true])
            ->get('/ballot')
            ->inertiaProps('ballot.version');

        return [
            'ballot_version' => $version,
            'submission_token' => (string) Str::uuid(),
            'responses' => $responses,
        ];
    }

    private function actingAsAdmin(string $role): self
    {
        $admin = Admin::query()->create([
            'name' => Str::headline($role),
            'username' => Str::slug($role).'-'.Str::lower(Str::random(5)),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'long-enough-admin-password',
            'role' => $role,
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        return $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function schedulePayload(CarbonImmutable $opensAt): array
    {
        $closesAt = $opensAt->addHours(4);

        return [
            'title' => 'ARD-UUTH Election 2026',
            'timezone' => 'UTC',
            'open_date' => $opensAt->format('Y-m-d'),
            'open_time' => $opensAt->format('H:i'),
            'close_date' => $closesAt->format('Y-m-d'),
            'close_time' => $closesAt->format('H:i'),
            'show_countdown' => true,
        ];
    }
}
