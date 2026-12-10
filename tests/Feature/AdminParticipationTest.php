<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Tests\TestCase;

class AdminParticipationTest extends TestCase
{
    use RefreshDatabase;

    public function test_participation_register_shows_eligible_voters_and_turnout_metrics(): void
    {
        $election = $this->createElection();
        $voted = $this->createVoter($election, 'Amina', 'ARD-PARTICIPATION-001');
        $notVoted = $this->createVoter($election, 'Bola', 'ARD-PARTICIPATION-002');
        $this->createVoter($election, 'Chidi', 'ARD-PARTICIPATION-003', false);
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voted->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $response = $this->authenticateAdmin()->get('/admin/participation')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/Section')
                ->where('section', 'participation'));

        $this->assertSame([
            'eligible' => 2,
            'voted' => 1,
            'notVoted' => 1,
            'turnout' => 50,
        ], $response->inertiaProps('metrics'));
        $this->assertSame(2, $response->inertiaProps('participants.total'));
        $this->assertSame(['voted', 'not_voted'], array_column($response->inertiaProps('participants.data'), 'votingStatus'));
        $this->assertSame('Amina Member', $response->inertiaProps('participants.data.0.name'));
        $this->assertArrayNotHasKey('specialty', $response->inertiaProps('participants.data.0'));
    }

    public function test_participation_page_handles_an_election_that_has_not_been_created(): void
    {
        $response = $this->authenticateAdmin()->get('/admin/participation')->assertOk();

        $this->assertSame([
            'eligible' => 0,
            'voted' => 0,
            'notVoted' => 0,
            'turnout' => 0,
        ], $response->inertiaProps('metrics'));
        $this->assertSame(0, $response->inertiaProps('participants.total'));
    }

    public function test_participation_filters_search_only_eligible_voters_by_submitted_status(): void
    {
        $election = $this->createElection();
        $this->createVoter($election, 'Bola', 'ARD-PARTICIPATION-004');
        $this->createVoter($election, 'Bola', 'ARD-PARTICIPATION-005', false);

        $response = $this->authenticateAdmin()->get('/admin/participation?q=Bola&voting=not_voted&perPage=10')
            ->assertOk();

        $this->assertSame(1, $response->inertiaProps('participants.total'));
        $this->assertSame('Bola Member', $response->inertiaProps('participants.data.0.name'));
        $this->assertSame('not_voted', $response->inertiaProps('participants.data.0.votingStatus'));
        $this->assertSame('Bola', $response->inertiaProps('filters.q'));
    }

    public function test_participation_register_supports_pagination(): void
    {
        $election = $this->createElection();
        for ($index = 1; $index <= 6; $index++) {
            $this->createVoter($election, 'Voter'.$index, sprintf('ARD-PARTICIPATION-%03d', $index + 10));
        }

        $response = $this->authenticateAdmin()->get('/admin/participation?perPage=5&page=2')
            ->assertOk();

        $this->assertSame(6, $response->inertiaProps('participants.total'));
        $this->assertSame(2, $response->inertiaProps('participants.current_page'));
        $this->assertSame(6, $response->inertiaProps('participants.from'));
        $this->assertCount(1, $response->inertiaProps('participants.data'));
    }

    public function test_partial_refresh_shows_a_newly_submitted_ballot_in_the_register(): void
    {
        $election = $this->createElection();
        $voter = $this->createVoter($election, 'Amina', 'ARD-PARTICIPATION-REFRESH-001');
        $this->authenticateAdmin()->get('/admin/participation')->assertOk();
        $version = Inertia::getVersion();
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'admin/Section',
            'X-Inertia-Partial-Data' => 'participants,metrics,election,serverNow',
        ];

        $this->withHeaders($headers)->get('/admin/participation')
            ->assertOk()
            ->assertJsonPath('props.metrics.voted', 0)
            ->assertJsonPath('props.participants.data.0.votingStatus', 'not_voted');

        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->withHeaders($headers)->get('/admin/participation')
            ->assertOk()
            ->assertJsonPath('props.metrics.voted', 1)
            ->assertJsonPath('props.participants.data.0.votingStatus', 'voted');
    }

    public function test_participation_register_defaults_to_ten_rows_per_page(): void
    {
        $election = $this->createElection();
        for ($index = 1; $index <= 12; $index++) {
            $this->createVoter($election, 'Voter'.$index, sprintf('ARD-PARTICIPATION-%03d', $index + 20));
        }

        $response = $this->authenticateAdmin()->get('/admin/participation')->assertOk();

        $this->assertSame(12, $response->inertiaProps('participants.total'));
        $this->assertSame(10, $response->inertiaProps('filters.perPage'));
        $this->assertCount(10, $response->inertiaProps('participants.data'));
    }

    private function authenticateAdmin(): self
    {
        $admin = Admin::query()->create([
            'name' => 'Election Manager',
            'username' => 'election-manager',
            'email' => 'manager@example.test',
            'password' => 'long-enough-admin-password',
            'role' => 'election_admin',
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        return $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);
    }

    private function createElection(): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);
    }

    private function createVoter(Election $election, string $firstName, string $memberId, bool $eligible = true): User
    {
        $voter = User::factory()->create([
            'first_name' => $firstName,
            'last_name' => 'Member',
            'member_id' => $memberId,
            'role' => 'voter',
            'specialty' => 'Community Medicine',
        ]);

        ElectorEntry::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'user_id' => $voter->getKey(),
            'member_id' => $memberId,
            'eligible' => $eligible,
        ]);

        return $voter;
    }
}
