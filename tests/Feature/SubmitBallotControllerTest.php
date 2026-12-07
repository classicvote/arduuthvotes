<?php

namespace Tests\Feature;

use App\Models\BallotEnvelope;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubmitBallotControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_eligible_voter_submits_one_encrypted_ballot_and_it_updates_results(): void
    {
        [$election, $positions, $candidates] = $this->createElectionWithTwoPositions();
        $voter = $this->createVoter('ARD-TEST-001', true);
        $this->createVoter('ARD-TEST-002', true);
        $this->createVoter('ARD-TEST-003', false);
        User::factory()->create(['role' => 'officer', 'member_id' => 'ARD-TEST-004']);

        $this->actingAs($voter)
            ->post('/ballot', [
                'choices' => [
                    $positions[0]->id => $candidates[0]->id,
                    $positions[1]->id => null,
                ],
            ])
            ->assertRedirect('/success');

        $successPage = $this->get('/success')->assertOk();
        $this->assertSame('election/Success', $successPage->inertiaPage()['component']);
        $this->assertTrue($successPage->inertiaPage()['clearHistory']);
        $this->assertTrue($successPage->inertiaPage()['encryptHistory']);
        $this->get('/success')->assertRedirect('/results/status');
        $this->get('/ballot')->assertRedirect('/results/status');
        $this->get('/review')->assertRedirect('/results/status');

        $this->assertDatabaseCount('participations', 1);
        $this->assertDatabaseCount('ballot_envelopes', 1);
        $envelope = BallotEnvelope::query()->firstOrFail();
        $this->assertSame(
            [$positions[0]->id => $candidates[0]->id, $positions[1]->id => null],
            json_decode(Crypt::decryptString($envelope->ciphertext), true, 512, JSON_THROW_ON_ERROR),
        );

        $this->from('/review')
            ->actingAs($voter)
            ->post('/ballot', [
                'choices' => [
                    $positions[0]->id => $candidates[0]->id,
                    $positions[1]->id => null,
                ],
            ])
            ->assertRedirect('/review')
            ->assertSessionHasErrors('ballot');

        $this->assertDatabaseCount('participations', 1);
        $this->assertDatabaseCount('ballot_envelopes', 1);

        $this->travel(2)->hours();
        $results = $this->get('/results')->assertOk();
        $this->assertSame([
            'membersEnrolled' => 3,
            'eligibleVoters' => 2,
            'ballotsCast' => 1,
            'turnout' => 50,
        ], $results->inertiaProps('metrics'));
        $this->assertSame(1, $results->inertiaProps("tallies.{$positions[0]->id}.votes.{$candidates[0]->id}"));
        $this->assertSame(1, $results->inertiaProps("tallies.{$positions[1]->id}.void"));
    }

    public function test_candidate_from_another_position_is_rejected_without_recording_a_ballot(): void
    {
        [, $positions, $candidates] = $this->createElectionWithTwoPositions();
        $voter = $this->createVoter('ARD-TEST-005', true);

        $this->from('/review')
            ->actingAs($voter)
            ->post('/ballot', [
                'choices' => [
                    $positions[0]->id => $candidates[0]->id,
                    $positions[1]->id => $candidates[0]->id,
                ],
            ])
            ->assertRedirect('/review')
            ->assertSessionHasErrors("choices.{$positions[1]->id}");

        $this->assertDatabaseCount('participations', 0);
        $this->assertDatabaseCount('ballot_envelopes', 0);
    }

    public function test_ballot_only_displays_approved_candidates(): void
    {
        [$election, $positions] = $this->createElectionWithTwoPositions();
        Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $positions[0]->id,
            'name' => 'Pending Candidate',
            'specialty' => 'Family Medicine',
            'display_order' => 2,
            'verified' => false,
        ]);
        $voter = $this->createVoter('ARD-TEST-011', true);

        $this->actingAs($voter)
            ->withSession(['election_rules_acknowledged' => true])
            ->get('/ballot')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('positions.0.candidates', fn ($candidates) => collect($candidates)
                    ->pluck('name')
                    ->doesntContain('Pending Candidate')));
    }

    public function test_pending_candidate_cannot_be_submitted_on_a_ballot(): void
    {
        [$election, $positions] = $this->createElectionWithTwoPositions();
        $pendingCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $positions[0]->id,
            'name' => 'Pending Candidate',
            'specialty' => 'Family Medicine',
            'display_order' => 2,
            'verified' => false,
        ]);
        $voter = $this->createVoter('ARD-TEST-012', true);

        $this->from('/review')
            ->actingAs($voter)
            ->post('/ballot', [
                'choices' => [
                    $positions[0]->id => $pendingCandidate->id,
                    $positions[1]->id => null,
                ],
            ])
            ->assertRedirect('/review')
            ->assertSessionHasErrors("choices.{$positions[0]->id}");

        $this->assertDatabaseCount('participations', 0);
        $this->assertDatabaseCount('ballot_envelopes', 0);
    }

    public function test_ballot_submission_is_forbidden_after_the_schedule_is_cleared(): void
    {
        [$election, $positions, $candidates] = $this->createElectionWithTwoPositions();
        $election->forceFill([
            'opens_at' => null,
            'closes_at' => null,
            'lifecycle' => 'draft',
        ])->save();
        $voter = $this->createVoter('ARD-TEST-010', true);

        $this->actingAs($voter)
            ->post('/ballot', [
                'choices' => [
                    $positions[0]->id => $candidates[0]->id,
                    $positions[1]->id => null,
                ],
            ])
            ->assertRedirect('/')
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('participations', 0);
        $this->assertDatabaseCount('ballot_envelopes', 0);
    }

    public function test_voter_who_has_not_changed_the_temporary_password_is_forbidden(): void
    {
        config(['election.allow_unchanged_password_ballots' => false]);
        [, $positions, $candidates] = $this->createElectionWithTwoPositions();
        $voter = $this->createVoter('ARD-TEST-006', false);

        $response = $this->actingAs($voter)
            ->withHeaders(['X-Inertia' => 'true'])
            ->post('/ballot', [
                'choices' => [
                    $positions[0]->id => $candidates[0]->id,
                    $positions[1]->id => null,
                ],
            ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('component', 'errors/HttpError')
            ->assertJsonPath('props.error.message', 'Only eligible voters who have changed their password can submit a ballot.');

        $this->assertDatabaseCount('participations', 0);
        $this->assertDatabaseCount('ballot_envelopes', 0);
    }

    public function test_local_demo_bypass_allows_a_voter_who_has_not_changed_their_password(): void
    {
        config(['election.allow_unchanged_password_ballots' => true]);
        [, $positions, $candidates] = $this->createElectionWithTwoPositions();
        $voter = $this->createVoter('ARD-TEST-008', false);

        $this->actingAs($voter)
            ->post('/ballot', [
                'choices' => [
                    $positions[0]->id => $candidates[0]->id,
                    $positions[1]->id => null,
                ],
            ])
            ->assertRedirect('/success');

        $this->assertDatabaseHas('participations', [
            'user_id' => $voter->id,
            'status' => 'submitted',
        ]);
    }

    public function test_production_keeps_the_password_change_requirement_when_demo_bypass_is_enabled(): void
    {
        app()->detectEnvironment(static fn (): string => 'production');
        config(['election.allow_unchanged_password_ballots' => true]);
        [, $positions, $candidates] = $this->createElectionWithTwoPositions();
        $voter = $this->createVoter('ARD-TEST-009', false);

        $this->withoutMiddleware(PreventRequestForgery::class)
            ->actingAs($voter)
            ->withHeaders(['X-Inertia' => 'true'])
            ->post('/ballot', [
                'choices' => [
                    $positions[0]->id => $candidates[0]->id,
                    $positions[1]->id => null,
                ],
            ])
            ->assertForbidden()
            ->assertJsonPath('props.error.message', 'Only eligible voters who have changed their password can submit a ballot.');

        $this->assertDatabaseCount('participations', 0);
    }

    public function test_authenticated_voter_can_sign_out(): void
    {
        config(['session.driver' => 'database']);

        $this->createElectionWithTwoPositions();
        $voter = $this->createVoter('ARD-TEST-007', true);

        $statusPage = $this->actingAs($voter)
            ->get('/results/status')
            ->assertOk();

        $this->assertStringContainsString('no-store', $statusPage->headers->get('Cache-Control'));
        $this->assertDatabaseHas('sessions', ['user_id' => $voter->id]);
        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $voter->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Other browser session',
            'payload' => 'a:0:{}',
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->post('/logout')
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseMissing('sessions', ['user_id' => $voter->id]);
        $this->get('/results/status')->assertRedirect('/login');
        $this->get('/results')->assertRedirect('/login');

        $loginPage = $this->get('/')->assertOk();
        $loginPageData = $loginPage->inertiaPage();
        $this->assertSame('auth/SignIn', $loginPageData['component']);
        $this->assertTrue($loginPageData['clearHistory']);
        $this->assertTrue($loginPageData['encryptHistory']);
    }

    public function test_unauthenticated_submission_redirects_to_login(): void
    {
        $this->createElectionWithTwoPositions();

        $this->post('/ballot')->assertRedirect('/login');
    }

    /**
     * @return array{Election, array{Position, Position}, array{Candidate, Candidate}}
     */
    private function createElectionWithTwoPositions(): array
    {
        $election = Election::query()->create([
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
        $positions = [];
        $candidates = [];

        foreach (['President', 'Treasurer'] as $index => $name) {
            $position = Position::query()->create([
                'id' => (string) Str::uuid(),
                'election_id' => $election->id,
                'name' => $name,
                'display_order' => $index + 1,
            ]);
            $positions[] = $position;
            $candidates[] = Candidate::query()->create([
                'id' => (string) Str::uuid(),
                'position_id' => $position->id,
                'name' => "Test Candidate {$index}",
                'specialty' => 'Family Medicine',
                'display_order' => 1,
                'verified' => true,
            ]);
        }

        return [$election, $positions, $candidates];
    }

    private function createVoter(string $memberId, bool $hasChangedPassword): User
    {
        return User::factory()->create([
            'member_id' => $memberId,
            'role' => 'voter',
            'must_change_password' => ! $hasChangedPassword,
            'password_changed_at' => $hasChangedPassword ? now() : null,
        ]);
    }
}
