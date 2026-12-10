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
use Inertia\Inertia;
use Tests\TestCase;

class AdminResultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-24 12:00:00', 'UTC'));
        config(['election.allow_unchanged_password_ballots' => false]);
    }

    public function test_admin_results_page_shows_published_metrics_and_position_tallies(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $winner = $this->createCandidate($president, 'Dr. Amina Ade', 'Community Medicine', 1);
        $runnerUp = $this->createCandidate($president, 'Dr. Bola Bello', 'Paediatrics', 2);
        $treasurer = $this->createPosition($election, 'Treasurer', 2);
        $treasurerCandidate = $this->createCandidate($treasurer, 'Dr. Chidi Obi', 'Surgery', 1);
        $voters = [
            $this->createVoter('ARD-RESULT-001'),
            $this->createVoter('ARD-RESULT-002'),
            $this->createVoter('ARD-RESULT-003'),
        ];

        $this->recordBallot($election, $voters[0], [$president->getKey() => $winner->getKey(), $treasurer->getKey() => $treasurerCandidate->getKey()]);
        $this->recordBallot($election, $voters[1], [$president->getKey() => $winner->getKey(), $treasurer->getKey() => null]);
        $this->recordBallot($election, $voters[2], [$president->getKey() => $runnerUp->getKey(), $treasurer->getKey() => $treasurerCandidate->getKey()]);

        $response = $this->authenticateAdmin()
            ->get('/admin/results')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/Section')
                ->where('section', 'results')
                ->where('resultsReady', true)
                ->where('resultsData.metrics.membersEnrolled', 3)
                ->where('resultsData.metrics.eligibleVoters', 3)
                ->where('resultsData.metrics.ballotsCast', 3)
                ->where('resultsData.metrics.turnout', 100)
                ->where('resultsData.integrity.passed', true)
                ->where('reportsAvailable', true)
                ->where('resultsData.positions.0.id', $president->id)
                ->where('resultsData.positions.0.outcome', 'winner')
                ->where('resultsData.positions.0.candidates.0.votes', 2)
                ->where('resultsData.positions.0.candidates.0.isWinner', true)
                ->where('resultsData.positions.0.candidates.1.votes', 1)
                ->where('resultsData.positions.1.id', $treasurer->id)
                ->where('resultsData.positions.1.method', 'candidate_selection')
                ->where('resultsData.positions.1.validVotes', 2)
                ->where('resultsData.positions.1.voidVotes', 1));

        $this->assertSame(
            ['Dr. Amina Ade', 'Dr. Bola Bello'],
            array_column($response->inertiaProps('resultsData.positions.0.candidates'), 'name'),
        );
        $this->assertSame('closed', $response->inertiaProps('election.status'));
    }

    public function test_admin_results_page_does_not_disclose_vote_totals_before_poll_close(): void
    {
        $election = $this->createElection([
            'opens_at' => CarbonImmutable::now('UTC')->subHour(),
            'closes_at' => CarbonImmutable::now('UTC')->addHour(),
            'lifecycle' => 'open',
        ]);
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Dr. Amina Ade', 'Community Medicine', 1);
        $voter = $this->createVoter('ARD-RESULT-004');
        $this->recordBallot($election, $voter, [$position->getKey() => $candidate->getKey()]);

        $response = $this->authenticateAdmin()
            ->get('/admin/results')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('resultsReady', false)
                ->where('resultsData', null)
                ->where('election.status', 'open'));

        $this->assertNull($response->inertiaProps('resultsData'));
    }

    public function test_partial_refresh_publishes_results_after_the_poll_closes(): void
    {
        $election = $this->createElection([
            'opens_at' => CarbonImmutable::now('UTC')->subHour(),
            'closes_at' => CarbonImmutable::now('UTC')->addMinute(),
            'lifecycle' => 'open',
        ]);
        $this->authenticateAdmin()->get('/admin/results')->assertInertia(fn ($page) => $page
            ->where('resultsReady', false)
            ->where('resultsData', null));
        $version = Inertia::getVersion();
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'admin/Section',
            'X-Inertia-Partial-Data' => 'resultsReady,resultsData,election',
        ];

        $this->travel(2)->minutes();

        $this->withHeaders($headers)->get('/admin/results')
            ->assertOk()
            ->assertJsonPath('props.resultsReady', true)
            ->assertJsonPath('props.election.status', 'closed')
            ->assertJsonPath('props.resultsData.metrics.ballotsCast', 0);
    }

    public function test_super_admin_partial_refresh_publishes_results_after_the_poll_closes(): void
    {
        $election = $this->createElection([
            'opens_at' => CarbonImmutable::now('UTC')->subHour(),
            'closes_at' => CarbonImmutable::now('UTC')->addMinute(),
            'lifecycle' => 'open',
        ]);
        $admin = $this->authenticateAdmin('super_admin');
        $admin->get('/admin/results')->assertInertia(fn ($page) => $page
            ->where('resultsReady', false)
            ->where('resultsData', null));
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => Inertia::getVersion(),
            'X-Inertia-Partial-Component' => 'admin/Section',
            'X-Inertia-Partial-Data' => 'resultsReady,resultsData,election',
        ];

        $this->travel(2)->minutes();

        $admin->withHeaders($headers)->get('/admin/results')
            ->assertOk()
            ->assertJsonPath('props.resultsReady', true)
            ->assertJsonPath('props.election.status', 'closed')
            ->assertJsonPath('props.resultsData.metrics.ballotsCast', 0);
    }

    public function test_unauthenticated_admin_is_redirected_to_admin_login_for_results(): void
    {
        $this->get('/admin/results')->assertRedirect('/admin/login');
    }

    private function authenticateAdmin(string $role = 'election_admin'): self
    {
        $admin = Admin::query()->create([
            'name' => 'Election Manager',
            'username' => 'results-manager',
            'email' => 'results-manager@example.test',
            'password' => 'long-enough-admin-password',
            'role' => $role,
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
        $opensAt = CarbonImmutable::now('UTC')->subDays(2);

        return Election::query()->create(array_replace([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(4),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'closed',
            'suspended' => false,
        ], $overrides));
    }

    private function createPosition(Election $election, string $name, int $displayOrder): Position
    {
        return Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'name' => $name,
            'display_order' => $displayOrder,
        ]);
    }

    private function createCandidate(Position $position, string $name, string $specialty, int $displayOrder): Candidate
    {
        return Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $position->getKey(),
            'name' => $name,
            'specialty' => $specialty,
            'display_order' => $displayOrder,
            'verified' => true,
        ]);
    }

    private function createVoter(string $memberId): User
    {
        $voter = User::factory()->create([
            'member_id' => $memberId,
            'role' => 'voter',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        Election::query()->where('year', 2026)->first()?->electorEntries()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'member_id' => $memberId,
            'eligible' => true,
        ]);

        return $voter;
    }

    /**
     * @param  array<string, string|null>  $choices
     */
    private function recordBallot(Election $election, User $voter, array $choices): void
    {
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        BallotEnvelope::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'ballot_version' => $election->ballot_version,
            'ciphertext' => Crypt::encryptString(json_encode($choices, JSON_THROW_ON_ERROR)),
            'key_version' => 1,
            'created_at' => now(),
        ]);
    }
}
