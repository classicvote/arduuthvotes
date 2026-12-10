<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditEvent;
use App\Models\BallotEnvelope;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\Position;
use App\Models\User;
use App\Services\SuperAdminOverviewService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SuperAdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    private const LIVE_STANDINGS = '/admin/super-admin/live-standings';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-23 06:00:00', 'UTC'));
        config(['election.live_standings_batch_size' => 1]);
    }

    public function test_super_admin_overview_renders_the_live_dashboard_without_embedding_standings(): void
    {
        $this->createElection();

        $this->actingAsAdmin('super_admin')
            ->get('/admin/overview')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/SuperAdminOverview')
                ->where('electionHeading', 'Election 2026')
                ->where('refreshIntervalSeconds', 1)
                ->missing('standings')
                ->missing('admin.password')
                ->missing('admin.two_factor_secret'));
    }

    public function test_regular_admin_keeps_the_existing_overview(): void
    {
        $this->createElection();

        $this->actingAsAdmin('election_admin')
            ->get('/admin/overview')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/Overview'));
    }

    public function test_regular_admin_is_refused_live_standings_and_the_attempt_is_audited(): void
    {
        $this->createElection();

        $this->actingAsAdmin('election_admin')
            ->getJson(self::LIVE_STANDINGS)
            ->assertForbidden()
            ->assertJsonMissingPath('standings');

        $this->assertDatabaseHas('audit_events', ['action' => 'Live standings access denied']);
    }

    public function test_voters_and_signed_out_visitors_cannot_read_live_standings(): void
    {
        $this->createElection();

        $this->getJson(self::LIVE_STANDINGS)->assertUnauthorized();

        $voter = $this->createVoter();
        $this->actingAs($voter)->getJson(self::LIVE_STANDINGS)->assertUnauthorized();
    }

    public function test_super_admin_without_verified_two_step_sign_in_is_refused(): void
    {
        $this->createElection();
        $admin = $this->createAdmin('super_admin');

        $this->actingAs($admin, 'admin')
            ->getJson(self::LIVE_STANDINGS)
            ->assertUnauthorized();
    }

    public function test_deactivated_super_admin_loses_access_immediately(): void
    {
        $this->createElection();
        $admin = $this->createAdmin('super_admin');
        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->getJson(self::LIVE_STANDINGS)
            ->assertOk();

        $admin->forceFill(['status' => 'inactive'])->save();

        $this->actingAs($admin->fresh(), 'admin')->withSession(['admin_mfa_verified' => true])
            ->getJson(self::LIVE_STANDINGS)
            ->assertUnauthorized();
    }

    public function test_percentages_exclude_void_votes_and_rank_by_vote_count(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $okon = $this->createCandidate($president, 'Dr. Emem Okon', 1);
        $ekanem = $this->createCandidate($president, 'Dr. Uduak Ekanem', 2);

        $this->castBallots($election, $president, [
            $ekanem->id => 1,
            $okon->id => 2,
            null => 1,
        ]);
        $this->travel(2)->seconds();

        $position = $this->fetchStandings()
            ->assertOk()
            ->assertJsonPath('standings.state', 'available')
            ->assertJsonPath('standings.phase', 'provisional')
            ->json('standings.positions.0');

        $this->assertSame(3, $position['validVotes']);
        $this->assertSame(1, $position['voidVotes']);
        $this->assertSame(['Dr. Emem Okon', 'Dr. Uduak Ekanem'], array_column($position['candidates'], 'name'));
        $this->assertSame([2, 1], array_column($position['candidates'], 'votes'));
        $this->assertSame(['66.67%', '33.33%'], array_column($position['candidates'], 'percentageLabel'));
        $this->assertSame(['leading', 'trailing'], array_column($position['candidates'], 'status'));
        $this->assertEqualsWithDelta(200 / 3, $position['candidates'][0]['percentage'], 0.0001);
    }

    public function test_equal_highest_totals_are_tied_and_zero_vote_positions_await_votes(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $first = $this->createCandidate($president, 'Dr. Ada First', 1);
        $second = $this->createCandidate($president, 'Dr. Ben Second', 2);
        $treasurer = $this->createPosition($election, 'Treasurer', 2);
        $this->createCandidate($treasurer, 'Dr. Uncontested', 1);

        $this->castBallots($election, $president, [$first->id => 2, $second->id => 2]);
        $this->travel(2)->seconds();

        $positions = $this->fetchStandings()->json('standings.positions');

        $this->assertSame(['tied', 'tied'], array_column($positions[0]['candidates'], 'status'));
        $this->assertSame(['50%', '50%'], array_column($positions[0]['candidates'], 'percentageLabel'));
        $this->assertSame(0, $positions[1]['validVotes']);
        $this->assertSame(4, $positions[1]['voidVotes']);
        $this->assertSame('awaiting', $positions[1]['candidates'][0]['status']);
        $this->assertSame('0%', $positions[1]['candidates'][0]['percentageLabel']);
    }

    public function test_provisional_standings_are_released_in_whole_batches_only(): void
    {
        config(['election.live_standings_batch_size' => 5]);
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($president, 'Dr. Emem Okon', 1);

        $this->castBallots($election, $president, [$candidate->id => 7]);
        $this->travel(2)->seconds();

        $this->fetchStandings()
            ->assertJsonPath('standings.reportedBallots', 5)
            ->assertJsonPath('standings.pendingBallots', 2)
            ->assertJsonPath('standings.positions.0.validVotes', 5)
            ->assertJsonPath('metrics.ballotsCast', 7);
    }

    public function test_ballots_from_the_current_second_are_held_back(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($president, 'Dr. Emem Okon', 1);

        $this->castBallots($election, $president, [$candidate->id => 1]);

        $this->fetchStandings()
            ->assertJsonPath('standings.reportedBallots', 0)
            ->assertJsonPath('standings.pendingBallots', 1);
    }

    public function test_turnout_uses_the_eligible_register_and_flags_unreconciled_ballots(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($president, 'Dr. Emem Okon', 1);
        $voters = collect(range(1, 4))->map(fn () => $this->createVoter($election));
        $this->createVoter();
        $this->recordBallot($election, $voters[0], [$president->id => $candidate->id]);

        $this->fetchStandings()
            ->assertJsonPath('metrics.membersEnrolled', 5)
            ->assertJsonPath('metrics.eligibleVoters', 4)
            ->assertJsonPath('metrics.ballotsCast', 1)
            ->assertJsonPath('metrics.turnoutLabel', '25%')
            ->assertJsonPath('participation.notVoted', 3)
            ->assertJsonPath('participation.reconciled', true);

        BallotEnvelope::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'ballot_version' => $election->ballot_version,
            'ciphertext' => Crypt::encryptString(json_encode([$president->id => $candidate->id])),
            'key_version' => 1,
            'created_at' => now(),
        ]);

        $this->fetchStandings()
            ->assertJsonPath('participation.reconciled', false)
            ->assertJsonPath('metrics.ballotsCast', 1)
            ->assertJsonCount(1, 'participation.issues');
    }

    public function test_turnout_is_zero_when_no_members_are_eligible(): void
    {
        $this->createElection();

        $this->fetchStandings()
            ->assertJsonPath('metrics.eligibleVoters', 0)
            ->assertJsonPath('metrics.turnoutLabel', '0%')
            ->assertJsonPath('standings.state', 'no_positions');
    }

    public function test_response_contains_aggregates_only_and_is_never_cached(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($president, 'Dr. Emem Okon', 1);
        $voter = $this->createVoter($election);
        $this->recordBallot($election, $voter, [$president->id => $candidate->id]);
        $this->travel(2)->seconds();

        $response = $this->fetchStandings()->assertOk();
        $body = $response->getContent();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString($voter->email, $body);
        $this->assertStringNotContainsString((string) $voter->member_id, $body);
        $this->assertStringNotContainsString('ciphertext', $body);
        $this->assertStringNotContainsString(BallotEnvelope::query()->value('ciphertext'), $body);
    }

    public function test_ballots_from_another_election_are_never_counted(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($president, 'Dr. Emem Okon', 1);
        $otherElection = $this->createElection(['year' => 2025]);
        $otherPosition = $this->createPosition($otherElection, 'President', 1);
        $otherCandidate = $this->createCandidate($otherPosition, 'Dr. Other', 1);
        $this->castBallots($otherElection, $otherPosition, [$otherCandidate->id => 3]);
        $this->castBallots($election, $president, [$candidate->id => 1]);
        $this->travel(2)->seconds();

        $this->fetchStandings()
            ->assertJsonPath('metrics.ballotsCast', 1)
            ->assertJsonPath('standings.reportedBallots', 1)
            ->assertJsonCount(1, 'standings.positions')
            ->assertJsonPath('standings.positions.0.validVotes', 1);
    }

    public function test_malformed_ballots_report_an_integrity_failure_instead_of_numbers(): void
    {
        $election = $this->createElection();
        $this->createPosition($election, 'President', 1);
        BallotEnvelope::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'ballot_version' => $election->ballot_version,
            'ciphertext' => 'not-a-valid-ciphertext',
            'key_version' => 1,
            'created_at' => now(),
        ]);
        $this->travel(2)->seconds();

        $this->fetchStandings()
            ->assertOk()
            ->assertJsonPath('standings.state', 'integrity_failure')
            ->assertJsonPath('standings.positions', []);
    }

    public function test_closed_poll_reports_official_totals_matching_published_results(): void
    {
        config(['election.live_standings_batch_size' => 5]);
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $okon = $this->createCandidate($president, 'Dr. Emem Okon', 1);
        $ekanem = $this->createCandidate($president, 'Dr. Uduak Ekanem', 2);
        $this->castBallots($election, $president, [$okon->id => 2, $ekanem->id => 1]);
        $this->travel(5)->hours();

        $this->fetchStandings()
            ->assertJsonPath('election.status', 'published')
            ->assertJsonPath('standings.phase', 'official')
            ->assertJsonPath('standings.reportedBallots', 3)
            ->assertJsonPath('standings.positions.0.validVotes', 3);

        $this->actingAsAdmin('super_admin')
            ->get('/admin/results')
            ->assertInertia(fn ($page) => $page
                ->where('resultsData.positions.0.candidates.0.id', $okon->id)
                ->where('resultsData.positions.0.candidates.0.votes', 2)
                ->where('resultsData.positions.0.candidates.1.id', $ekanem->id)
                ->where('resultsData.positions.0.candidates.1.votes', 1));
    }

    public function test_super_admin_viewing_live_standings_is_not_written_to_the_audit_log(): void
    {
        $this->createElection();

        $this->fetchStandings()->assertOk();

        $this->assertSame(0, AuditEvent::query()->count());
    }

    public function test_schedule_and_status_come_from_the_election(): void
    {
        $this->createElection();

        $this->fetchStandings()
            ->assertJsonPath('election.status', 'open')
            ->assertJsonPath('election.heading', 'Election 2026')
            ->assertJsonPath('election.timezone', 'Africa/Lagos')
            ->assertJsonPath('election.opensAt', '2026-12-23T05:00:00+00:00')
            ->assertJsonPath('election.closesAt', '2026-12-23T09:00:00+00:00')
            ->assertJsonPath('serverNow', '2026-12-23T06:00:00+00:00');
    }

    public function test_percentage_labels_use_at_most_two_decimals_without_trailing_zeros(): void
    {
        $this->assertSame('60%', SuperAdminOverviewService::formatPercentage(60.0));
        $this->assertSame('54.25%', SuperAdminOverviewService::formatPercentage(54.25));
        $this->assertSame('33.33%', SuperAdminOverviewService::formatPercentage(100 / 3));
        $this->assertSame('12.5%', SuperAdminOverviewService::formatPercentage(12.5));
    }

    private function fetchStandings(): TestResponse
    {
        return $this->actingAsAdmin('super_admin')->getJson(self::LIVE_STANDINGS);
    }

    private function actingAsAdmin(string $role): self
    {
        $admin = Admin::query()->where('role', $role)->first() ?? $this->createAdmin($role);

        return $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);
    }

    private function createAdmin(string $role): Admin
    {
        return Admin::query()->create([
            'name' => $role === 'super_admin' ? 'Super Admin' : 'Election Manager',
            'username' => Str::slug($role).'-'.Str::random(6),
            'email' => Str::random(8).'@example.test',
            'password' => 'long-enough-admin-password',
            'role' => $role,
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createElection(array $overrides = []): Election
    {
        return Election::query()->create(array_replace([
            'id' => (string) Str::uuid(),
            'title' => 'ARD-UUTH Election 2026',
            'year' => 2026,
            'opens_at' => CarbonImmutable::parse('2026-12-23 05:00:00', 'UTC'),
            'closes_at' => CarbonImmutable::parse('2026-12-23 09:00:00', 'UTC'),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ], $overrides));
    }

    private function createPosition(Election $election, string $name, int $displayOrder): Position
    {
        return Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'name' => $name,
            'display_order' => $displayOrder,
        ]);
    }

    private function createCandidate(Position $position, string $name, int $displayOrder): Candidate
    {
        return Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $position->id,
            'name' => $name,
            'display_order' => $displayOrder,
            'verified' => true,
        ]);
    }

    private function createVoter(?Election $eligibleFor = null): User
    {
        $voter = User::factory()->create([
            'member_id' => 'ARD-'.Str::upper(Str::random(8)),
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        if ($eligibleFor) {
            ElectorEntry::query()->create([
                'id' => (string) Str::uuid(),
                'election_id' => $eligibleFor->id,
                'user_id' => $voter->id,
                'member_id' => $voter->member_id,
                'eligible' => true,
            ]);
        }

        return $voter;
    }

    /**
     * Cast ballots for one position; a null key casts void ballots.
     *
     * @param  array<string, int>  $votesByCandidate
     */
    private function castBallots(Election $election, Position $position, array $votesByCandidate): void
    {
        foreach ($votesByCandidate as $candidateId => $count) {
            foreach (range(1, $count) as $ignored) {
                $choices = [];
                foreach ($election->positions as $electionPosition) {
                    $choices[$electionPosition->id] = $electionPosition->is($position) && $candidateId !== '' ? $candidateId : null;
                }

                $this->recordBallot($election, $this->createVoter($election), $choices);
            }
        }
    }

    /**
     * @param  array<string, string|null>  $choices
     */
    private function recordBallot(Election $election, User $voter, array $choices): void
    {
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->id,
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        BallotEnvelope::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'ballot_version' => $election->ballot_version,
            'ciphertext' => Crypt::encryptString(json_encode($choices, JSON_THROW_ON_ERROR)),
            'key_version' => 1,
            'created_at' => now(),
        ]);
    }
}
