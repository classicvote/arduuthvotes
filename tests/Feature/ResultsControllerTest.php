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
            'notVoted' => 0,
            'turnout' => 0,
            'turnoutLabel' => '0%',
        ], $response->inertiaProps('results.metrics'));
    }

    public function test_eligible_voters_are_counted_from_the_election_register(): void
    {
        $officer = User::factory()->create(['member_id' => 'ARD-TEST-RESULTS-REG-000', 'role' => 'officer']);
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subHours(2),
            'closes_at' => now()->subMinute(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'closed',
            'suspended' => false,
        ]);

        foreach ([['ARD-TEST-RESULTS-REG-001', true], ['ARD-TEST-RESULTS-REG-002', true], ['ARD-TEST-RESULTS-REG-003', false]] as [$memberId, $eligible]) {
            $voter = User::factory()->create(['member_id' => $memberId, 'role' => 'voter']);
            $election->electorEntries()->create([
                'id' => (string) Str::uuid(),
                'user_id' => $voter->id,
                'member_id' => $memberId,
                'eligible' => $eligible,
            ]);
        }
        User::factory()->create(['member_id' => 'ARD-TEST-RESULTS-REG-004', 'role' => 'voter']);

        $response = $this->actingAs($officer)->get('/results')->assertOk();

        $this->assertSame(4, $response->inertiaProps('results.metrics.membersEnrolled'));
        $this->assertSame(2, $response->inertiaProps('results.metrics.eligibleVoters'));
        $this->assertSame(2, $response->inertiaProps('results.metrics.notVoted'));
        $this->assertTrue($response->inertiaProps('results.integrity.passed'));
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
