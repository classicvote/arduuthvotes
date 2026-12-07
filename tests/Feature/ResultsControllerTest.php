<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ResultsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_results_show_zero_turnout_when_no_voters_are_eligible(): void
    {
        User::factory()->create([
            'member_id' => 'ARD-TEST-RESULTS-AUTH-001',
            'role' => 'officer',
        ]);
        User::factory()->create([
            'member_id' => 'ARD-TEST-100',
            'role' => 'voter',
            'must_change_password' => true,
            'password_changed_at' => null,
        ]);
        Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->subMinute(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'closed',
            'suspended' => false,
        ]);

        $response = $this->actingAs(User::query()->where('role', 'officer')->firstOrFail())
            ->get('/results')
            ->assertOk();

        $this->assertSame([
            'membersEnrolled' => 1,
            'eligibleVoters' => 0,
            'ballotsCast' => 0,
            'turnout' => 0,
        ], $response->inertiaProps('metrics'));
    }

    public function test_local_password_change_bypass_counts_all_voters_for_turnout(): void
    {
        config(['election.allow_unchanged_password_ballots' => true]);

        $eligibleVoter = User::factory()->create([
            'member_id' => 'ARD-TEST-RESULTS-LOCAL-001',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $bypassVoter = User::factory()->create([
            'member_id' => 'ARD-TEST-RESULTS-LOCAL-002',
            'role' => 'voter',
            'must_change_password' => true,
            'password_changed_at' => null,
        ]);
        $officer = User::factory()->create([
            'member_id' => 'ARD-TEST-RESULTS-LOCAL-003',
            'role' => 'officer',
        ]);
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->subMinute(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'closed',
            'suspended' => false,
        ]);

        foreach ([$eligibleVoter, $bypassVoter] as $voter) {
            $election->participations()->create([
                'id' => (string) Str::uuid(),
                'user_id' => $voter->id,
                'acknowledgement' => (string) Str::uuid(),
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);
        }

        $response = $this->actingAs($officer)
            ->get('/results')
            ->assertOk();

        $this->assertSame([
            'membersEnrolled' => 2,
            'eligibleVoters' => 2,
            'ballotsCast' => 2,
            'turnout' => 100,
        ], $response->inertiaProps('metrics'));
    }

    public function test_production_turnout_eligibility_still_requires_password_change(): void
    {
        app()->detectEnvironment(static fn (): string => 'production');
        config(['election.allow_unchanged_password_ballots' => true]);

        User::factory()->create([
            'member_id' => 'ARD-TEST-RESULTS-PROD-001',
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        User::factory()->create([
            'member_id' => 'ARD-TEST-RESULTS-PROD-002',
            'role' => 'voter',
            'must_change_password' => true,
            'password_changed_at' => null,
        ]);
        $officer = User::factory()->create([
            'member_id' => 'ARD-TEST-RESULTS-PROD-003',
            'role' => 'officer',
        ]);
        Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->subMinute(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'closed',
            'suspended' => false,
        ]);

        $response = $this->actingAs($officer)
            ->get('/results')
            ->assertOk();

        $this->assertSame(1, $response->inertiaProps('metrics.eligibleVoters'));
    }

    public function test_results_redirect_to_status_until_the_poll_closes(): void
    {
        $user = User::factory()->create([
            'member_id' => 'ARD-TEST-RESULTS-AUTH-002',
            'role' => 'officer',
        ]);
        Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->addHour(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);

        $this->actingAs($user)->get('/results')->assertRedirect('/results/status');
    }
}
