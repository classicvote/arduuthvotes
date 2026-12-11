<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\Position;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminElectionSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00', 'UTC'));
    }

    public function test_election_settings_page_shows_schedule_and_ballot_readiness(): void
    {
        $election = $this->createElection();
        $this->createEligibleVoter($election);
        $position = Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'name' => 'President',
            'display_order' => 1,
        ]);
        Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $position->getKey(),
            'name' => 'Approved Candidate',
            'display_order' => 1,
            'verified' => true,
        ]);
        Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $position->getKey(),
            'name' => 'Pending Candidate',
            'display_order' => 2,
            'verified' => false,
        ]);

        $response = $this->authenticateSuperAdmin()->get('/admin/election-settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/Section')
                ->where('section', 'election-settings')
                ->where('electionSettings.eligibleVoters', 1)
                ->where('electionSettings.positions', 1)
                ->where('electionSettings.approvedCandidates', 1)
                ->where('electionSettings.pendingCandidates', 1));

        $this->assertSame('draft', $response->inertiaProps('electionSettings.status'));
        $this->assertTrue($response->inertiaProps('electionSettings.showCountdown'));
        $this->assertTrue($response->inertiaProps('electionSettings.canEdit'));
    }

    public function test_super_admin_saves_a_draft_with_timezone_and_countdown_settings(): void
    {
        $election = $this->createElection();
        $opensAt = CarbonImmutable::now('UTC')->addDays(3)->setTime(8, 0);
        $closesAt = $opensAt->addHours(4);
        $payload = $this->settingsPayload($opensAt, $closesAt, 'UTC', [
            'title' => 'Updated Election',
            'show_countdown' => false,
            'lifecycle' => 'closed',
            'year' => 2025,
            'suspended' => true,
            'ballot_version' => 'attacker-controlled',
        ]);

        $this->authenticateSuperAdmin()
            ->patch('/admin/election-settings', $payload)
            ->assertRedirect();

        $election->refresh();
        $this->assertSame('Updated Election', $election->title);
        $this->assertSame('UTC', $election->timezone);
        $this->assertSame(2026, $election->year);
        $this->assertSame('test-v1', $election->ballot_version);
        $this->assertSame('draft', $election->lifecycle);
        $this->assertFalse($election->suspended);
        $this->assertFalse($election->show_countdown);
        $this->assertTrue($election->opens_at->equalTo($opensAt));
        $this->assertTrue($election->closes_at->equalTo($closesAt));
    }

    public function test_super_admin_schedules_a_future_poll(): void
    {
        $election = $this->createElection();
        $opensAt = CarbonImmutable::now('Africa/Lagos')->addDays(4)->setTime(6, 0);
        $closesAt = $opensAt->addHours(4);

        $this->authenticateSuperAdmin()
            ->post('/admin/election-settings/schedule', $this->settingsPayload($opensAt, $closesAt, 'Africa/Lagos'))
            ->assertRedirect();

        $election->refresh();
        $this->assertSame('open', $election->lifecycle);
        $this->assertTrue($election->opens_at->isFuture());
        $this->assertTrue($election->opens_at->equalTo($opensAt->utc()));
        $this->assertTrue($election->closes_at->equalTo($closesAt->utc()));

        $voter = User::factory()->create(['role' => 'voter']);
        $this->actingAs($voter)->get('/results/status')
            ->assertRedirect('/')
            ->assertSessionHasErrors([
                'email' => 'Voter access opens on '.$opensAt->format('l, F j, Y \a\t g:i A T').'. You cannot sign in or change your password before then.',
            ]);
    }

    public function test_super_admin_can_clear_the_schedule_and_return_poll_to_draft(): void
    {
        $election = $this->createElection();
        $admin = $this->authenticateSuperAdmin();

        $admin->post('/admin/election-settings/reset')->assertRedirect();

        $election->refresh();
        $this->assertNull($election->opens_at);
        $this->assertNull($election->closes_at);
        $this->assertSame('draft', $election->lifecycle);
        $this->assertSame('draft', $election->pollStatus());

        $admin->get('/admin/election-settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('electionSettings.status', 'draft')
                ->where('electionSettings.openDate', '')
                ->where('electionSettings.openTime', '')
                ->where('electionSettings.closeDate', '')
                ->where('electionSettings.closeTime', '')
                ->where('electionSettings.canEdit', true)
                ->where('electionSettings.canReset', true));
    }

    public function test_super_admin_can_save_a_new_schedule_after_resetting_it(): void
    {
        $election = $this->createElection();
        $admin = $this->authenticateSuperAdmin();
        $admin->post('/admin/election-settings/reset')->assertRedirect();
        $opensAt = CarbonImmutable::now('UTC')->addDays(3);

        $admin->post('/admin/election-settings/schedule', $this->settingsPayload($opensAt, $opensAt->addHours(4), 'UTC'))
            ->assertRedirect();

        $this->assertSame('open', $election->fresh()->lifecycle);
        $this->assertTrue($election->fresh()->opens_at->equalTo($opensAt));
    }

    public function test_super_admin_can_reset_the_schedule_after_voting_begins(): void
    {
        $opensAt = CarbonImmutable::now('UTC')->subMinute();
        $election = $this->createElection([
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(2),
            'lifecycle' => 'open',
        ]);

        $this->authenticateSuperAdmin()
            ->post('/admin/election-settings/reset')
            ->assertRedirect();

        $this->assertNull($election->fresh()->opens_at);
        $this->assertNull($election->fresh()->closes_at);
        $this->assertSame('draft', $election->fresh()->lifecycle);
    }

    public function test_super_admin_can_reset_and_reschedule_without_deleting_submitted_ballots(): void
    {
        $election = $this->createElection();
        $voter = User::factory()->create(['role' => 'voter']);
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        $this->authenticateSuperAdmin()
            ->post('/admin/election-settings/reset')
            ->assertRedirect();

        $this->assertNull($election->fresh()->opens_at);
        $this->assertNull($election->fresh()->closes_at);
        $this->assertSame('draft', $election->fresh()->lifecycle);
        $this->assertDatabaseHas('participations', [
            'election_id' => $election->getKey(),
            'user_id' => $voter->getKey(),
            'status' => 'submitted',
        ]);

        $opensAt = CarbonImmutable::now('UTC')->addDays(3);
        $this->post('/admin/election-settings/schedule', $this->settingsPayload($opensAt, $opensAt->addHours(4), 'UTC'))
            ->assertRedirect();

        $this->assertTrue($election->fresh()->opens_at->equalTo($opensAt));
        $this->assertDatabaseHas('participations', [
            'election_id' => $election->getKey(),
            'user_id' => $voter->getKey(),
            'status' => 'submitted',
        ]);
    }

    public function test_super_admin_can_reset_and_clear_all_votes_then_delete_a_member_who_voted(): void
    {
        $closedAt = CarbonImmutable::now('UTC')->subHour();
        $election = $this->createElection([
            'opens_at' => $closedAt->subHours(3),
            'closes_at' => $closedAt,
            'lifecycle' => 'open',
        ]);
        $voter = User::factory()->create(['role' => 'voter', 'member_id' => 'ARD-RESET-001']);
        ElectorEntry::query()->create(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'user_id' => $voter->id, 'member_id' => 'ARD-RESET-001', 'eligible' => true]);
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => $closedAt->subHour(),
        ]);
        DB::table('ballot_envelopes')->insert(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'ballot_version' => 'test-v1', 'ciphertext' => 'encrypted', 'key_version' => 1, 'created_at' => now()]);
        DB::table('result_snapshots')->insert(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'calculation_version' => 1, 'eligible_count' => 1, 'ballot_count' => 1, 'aggregate' => '{}', 'integrity_passed' => true, 'published_at' => $closedAt, 'created_at' => now(), 'updated_at' => now()]);

        $admin = $this->authenticateSuperAdmin();
        $admin->delete('/admin/members/'.$voter->id)->assertSessionHasErrors('member');

        $admin->post('/admin/election-settings/reset', ['clear_ballots' => true])->assertRedirect();

        $this->assertSame('draft', $election->fresh()->lifecycle);
        $this->assertNull($election->fresh()->opens_at);
        $this->assertSame(0, DB::table('participations')->count());
        $this->assertSame(0, DB::table('ballot_envelopes')->count());
        $this->assertSame(0, DB::table('result_snapshots')->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'election.reset_and_cleared']);

        $admin->delete('/admin/members/'.$voter->id)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('users', ['id' => $voter->id]);
    }

    public function test_plain_reset_drops_stale_results_and_lets_non_voters_be_deleted(): void
    {
        $closedAt = CarbonImmutable::now('UTC')->subHour();
        $election = $this->createElection([
            'opens_at' => $closedAt->subHours(3),
            'closes_at' => $closedAt,
            'lifecycle' => 'open',
        ]);
        $member = User::factory()->create(['role' => 'voter', 'member_id' => 'ARD-RESET-002']);
        ElectorEntry::query()->create(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'user_id' => $member->id, 'member_id' => 'ARD-RESET-002', 'eligible' => true]);
        DB::table('result_snapshots')->insert(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'calculation_version' => 1, 'eligible_count' => 1, 'ballot_count' => 0, 'aggregate' => '{}', 'integrity_passed' => true, 'published_at' => $closedAt, 'created_at' => now(), 'updated_at' => now()]);

        $admin = $this->authenticateSuperAdmin();
        $admin->delete('/admin/members/'.$member->id)->assertSessionHasErrors('member');

        $admin->post('/admin/election-settings/reset')->assertRedirect();
        $this->assertSame(0, DB::table('result_snapshots')->count());

        $admin->delete('/admin/members/'.$member->id)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('users', ['id' => $member->id]);
    }

    public function test_voter_results_status_handles_an_unscheduled_election(): void
    {
        $this->createElection([
            'opens_at' => null,
            'closes_at' => null,
            'lifecycle' => 'draft',
        ]);
        $voter = User::factory()->create(['role' => 'voter']);

        $this->actingAs($voter)->get('/results/status')
            ->assertRedirect('/')
            ->assertSessionHasErrors([
                'email' => 'Voter access is unavailable because the election schedule has not been published.',
            ]);
    }

    public function test_first_saved_draft_creates_the_2026_election_record(): void
    {
        $opensAt = CarbonImmutable::now('Africa/Lagos')->addDays(5)->setTime(6, 0);
        $closesAt = $opensAt->addHours(4);

        $this->authenticateSuperAdmin()
            ->patch('/admin/election-settings', $this->settingsPayload($opensAt, $closesAt, 'Africa/Lagos'))
            ->assertRedirect();

        $this->assertDatabaseHas('elections', [
            'year' => 2026,
            'title' => 'ARD-UUTH Election 2026',
            'lifecycle' => 'draft',
            'ballot_version' => '2026-v1',
            'show_countdown' => true,
        ]);
    }

    public function test_super_admin_can_change_settings_after_the_poll_opens(): void
    {
        $opensAt = CarbonImmutable::now('UTC')->subMinute();
        $election = $this->createElection([
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(2),
            'lifecycle' => 'open',
        ]);
        $payload = $this->settingsPayload(
            CarbonImmutable::now('UTC')->addDays(3),
            CarbonImmutable::now('UTC')->addDays(3)->addHours(4),
            'UTC',
            ['title' => 'Must not be saved'],
        );

        $this->authenticateSuperAdmin()
            ->patch('/admin/election-settings', $payload)
            ->assertRedirect();

        $this->assertSame('Must not be saved', $election->fresh()->title);
    }

    public function test_super_admin_can_change_schedule_without_removing_submitted_ballots(): void
    {
        $election = $this->createElection();
        $voter = User::factory()->create(['role' => 'voter']);
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        $opensAt = CarbonImmutable::now('UTC')->addDays(3);

        $this->authenticateSuperAdmin()
            ->patch('/admin/election-settings', $this->settingsPayload($opensAt, $opensAt->addHours(4), 'UTC'))
            ->assertRedirect();

        $this->assertSame('ARD-UUTH Election 2026', $election->fresh()->title);
        $this->assertDatabaseHas('participations', [
            'election_id' => $election->getKey(),
            'user_id' => $voter->getKey(),
            'status' => 'submitted',
        ]);
    }

    public function test_super_admin_can_reset_a_suspended_poll_to_draft(): void
    {
        $election = $this->createElection(['suspended' => true]);
        $admin = $this->authenticateSuperAdmin();

        $admin->get('/admin/election-settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('electionSettings.status', 'suspended')
                ->where('electionSettings.canEdit', true));

        $admin->post('/admin/election-settings/reset')->assertRedirect();

        $this->assertSame('draft', $election->fresh()->pollStatus());
        $this->assertFalse($election->fresh()->suspended);
    }

    public function test_closing_time_must_be_after_opening_time(): void
    {
        $election = $this->createElection();
        $opensAt = CarbonImmutable::now('Africa/Lagos')->addDays(3)->setTime(10, 0);
        $closesAt = $opensAt->setTime(9, 0);

        $this->authenticateSuperAdmin()
            ->patch('/admin/election-settings', $this->settingsPayload($opensAt, $closesAt, 'Africa/Lagos'))
            ->assertSessionHasErrors([
                'close_time' => 'The poll closing time must be after its opening time.',
            ]);

        $this->assertSame('Test Election', $election->fresh()->title);
    }

    public function test_poll_opening_time_must_be_in_the_future(): void
    {
        $election = $this->createElection();
        $opensAt = CarbonImmutable::now('Africa/Lagos')->subDays(2);
        $closesAt = $opensAt->addHours(4);

        $this->authenticateSuperAdmin()
            ->patch('/admin/election-settings', $this->settingsPayload($opensAt, $closesAt, 'Africa/Lagos'))
            ->assertSessionHasErrors([
                'open_date' => 'The poll opening time must be in the future.',
            ]);

        $this->assertSame('Test Election', $election->fresh()->title);
    }

    public function test_support_admin_is_forbidden_from_changing_election_settings(): void
    {
        $this->createElection();
        $supportAdmin = Admin::query()->create([
            'name' => 'Support Administrator',
            'username' => 'support-admin',
            'email' => 'support@example.test',
            'password' => 'long-enough-admin-password',
            'role' => 'support_admin',
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($supportAdmin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->patch('/admin/election-settings', [])
            ->assertForbidden();

        $this->post('/admin/election-settings/reset')->assertForbidden();
    }

    public function test_unauthenticated_admin_is_redirected_to_the_admin_login_page(): void
    {
        $this->get('/admin/election-settings')
            ->assertRedirect('/admin/login');
    }

    public function test_voter_results_status_uses_the_election_countdown_setting(): void
    {
        $opensAt = CarbonImmutable::now('UTC')->subMinute();
        $election = $this->createElection([
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(2),
            'lifecycle' => 'open',
            'show_countdown' => false,
        ]);
        $voter = User::factory()->create(['role' => 'voter']);

        $this->actingAs($voter)->get('/results/status')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('election/ResultsStatus')
                ->where('showCountdown', false)
                ->where('status', 'open')
                ->where('timezone', $election->timezone));
    }

    public function test_lagos_dates_round_trip_across_utc_midnight(): void
    {
        $election = $this->createElection();
        $opensAt = CarbonImmutable::parse('2026-06-05 23:45:00', 'Africa/Lagos');
        $closesAt = CarbonImmutable::parse('2026-06-06 00:30:00', 'Africa/Lagos');
        $admin = $this->authenticateSuperAdmin();
        $admin->patch('/admin/election-settings', $this->settingsPayload($opensAt, $closesAt, 'Africa/Lagos'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($election->fresh()->opens_at->equalTo($opensAt->utc()));
        $this->assertTrue($election->fresh()->closes_at->equalTo($closesAt->utc()));
        $admin->get('/admin/election-settings')->assertInertia(fn ($page) => $page
            ->where('electionSettings.openDate', '2026-06-05')
            ->where('electionSettings.openTime', '23:45')
            ->where('electionSettings.closeDate', '2026-06-06')
            ->where('electionSettings.closeTime', '00:30'));
    }

    public function test_impossible_calendar_date_is_rejected(): void
    {
        $opensAt = CarbonImmutable::now('Africa/Lagos')->addDays(3);
        $this->authenticateSuperAdmin()->patch('/admin/election-settings', $this->settingsPayload($opensAt, $opensAt->addHours(4), 'Africa/Lagos', ['open_date' => '2026-06-31']))->assertSessionHasErrors('open_date');
    }

    private function authenticateSuperAdmin(): self
    {
        $admin = Admin::query()->create([
            'name' => 'Election Super Admin',
            'username' => 'election-super-admin',
            'email' => 'super-admin@example.test',
            'password' => 'long-enough-admin-password',
            'role' => 'super_admin',
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        return $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createElection(array $overrides = []): Election
    {
        $opensAt = CarbonImmutable::now('UTC')->addDays(2);

        return Election::query()->create(array_replace([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(4),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'draft',
            'suspended' => false,
        ], $overrides));
    }

    private function createEligibleVoter(Election $election): User
    {
        $user = User::factory()->create([
            'member_id' => 'ARD-SETTINGS-001',
            'role' => 'voter',
        ]);

        ElectorEntry::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'user_id' => $user->getKey(),
            'member_id' => $user->member_id,
            'eligible' => true,
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function settingsPayload(
        CarbonImmutable $opensAt,
        CarbonImmutable $closesAt,
        string $timezone,
        array $overrides = [],
    ): array {
        $opensAt = $opensAt->setTimezone($timezone);
        $closesAt = $closesAt->setTimezone($timezone);

        return array_replace([
            'title' => 'ARD-UUTH Election 2026',
            'timezone' => $timezone,
            'open_date' => $opensAt->format('Y-m-d'),
            'open_time' => $opensAt->format('H:i'),
            'close_date' => $closesAt->format('Y-m-d'),
            'close_time' => $closesAt->format('H:i'),
            'show_countdown' => true,
        ], $overrides);
    }
}
