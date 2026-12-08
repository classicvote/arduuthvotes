<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminCandidatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00', 'UTC'));
    }

    public function test_candidates_page_shows_metrics_and_only_approved_ballot_candidates(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $secretary = $this->createPosition($election, 'Secretary', 2);
        $approvedCandidate = $this->createCandidate($president, 'Amina Ade', true, 1);
        $this->createCandidate($president, 'Bola Bello', false, 2);
        $this->createCandidate($secretary, 'Chidi Obi', true, 1);
        $treasurer = $this->createPosition($election, 'Treasurer', 3);
        $this->createCandidate($treasurer, 'Pending Treasurer', false, 1);

        $otherElection = $this->createElection(['year' => 2025]);
        $otherPosition = $this->createPosition($otherElection, 'President', 1);
        $this->createCandidate($otherPosition, 'Out of year', true, 1);

        $response = $this->authenticateElectionAdmin()
            ->get('/admin/candidates')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/Section')
                ->where('section', 'candidates')
                ->where('canManageCandidates', true));

        $this->assertSame([
            'total' => 4,
            'approved' => 2,
            'pending' => 2,
        ], $response->inertiaProps('candidateMetrics'));
        $this->assertSame([
            'Amina Ade',
            'Bola Bello',
            'Chidi Obi',
            'Pending Treasurer',
        ], array_column($response->inertiaProps('candidates'), 'name'));
        $this->assertSame(['Amina Ade'], array_column($response->inertiaProps('ballotPreview.0.candidates'), 'name'));
        $this->assertSame($approvedCandidate->getKey(), $response->inertiaProps('ballotPreview.0.candidates.0.id'));
        $this->assertSame([], $response->inertiaProps('ballotPreview.2.candidates'));
    }

    public function test_election_admin_creates_a_pending_candidate_with_a_stored_photo(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $photo = UploadedFile::fake()->image('candidate.jpg');

        $this->authenticateElectionAdmin()
            ->post('/admin/candidates', [
                'name' => 'aMINA aDE',
                'specialty' => 'Public Health',
                'position_id' => $position->getKey(),
                'photo' => $photo,
            ])
            ->assertRedirect();

        $candidate = Candidate::query()->where('name', 'Amina Ade')->firstOrFail();
        $this->assertSame('Amina Ade', $candidate->name);
        $this->assertSame($position->getKey(), $candidate->position_id);
        $this->assertSame('Public Health', $candidate->specialty);
        $this->assertSame(1, $candidate->display_order);
        $this->assertFalse($candidate->verified);
        $this->assertNotNull($candidate->photo_path);
        Storage::disk('public')->assertExists($candidate->photo_path);
    }

    public function test_typical_portrait_photos_over_two_megabytes_are_accepted(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $photo = UploadedFile::fake()->image('portrait.png', 1254, 1254)->size(2300);

        $this->authenticateElectionAdmin()
            ->post('/admin/candidates', [
                'name' => 'Large Photo',
                'position_id' => $position->getKey(),
                'photo' => $photo,
            ])
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertExists(Candidate::query()->where('name', 'Large Photo')->value('photo_path'));
    }

    public function test_photos_over_five_megabytes_are_rejected(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);

        $this->authenticateElectionAdmin()
            ->post('/admin/candidates', [
                'name' => 'Huge Photo',
                'position_id' => $position->getKey(),
                'photo' => UploadedFile::fake()->image('huge.png')->size(5200),
            ])
            ->assertSessionHasErrors('photo');
    }

    public function test_candidate_photos_are_included_in_the_register_and_ballot_preview_with_app_base_path(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $photoPath = 'candidates/portrait.png';
        Storage::disk('public')->put($photoPath, 'candidate-photo');
        $candidate = $this->createCandidate($position, 'tope moses', true, 1);
        $candidate->forceFill(['photo_path' => $photoPath])->save();
        DB::table('candidates')->where('id', $candidate->getKey())->update(['name' => 'tope moses']);
        $response = $this->authenticateElectionAdmin()
            ->get('/admin/candidates')
            ->assertOk();

        $photoUrl = $response->inertiaProps('candidates.0.photoUrl');
        $this->assertSame('Tope Moses', $response->inertiaProps('candidates.0.name'));
        $this->assertStringEndsWith('/storage/'.$photoPath, $photoUrl);
        $this->assertSame('Tope Moses', $response->inertiaProps('ballotPreview.0.candidates.0.name'));
        $this->assertSame($photoUrl, $response->inertiaProps('ballotPreview.0.candidates.0.photoUrl'));

        $this->app['url']->forceRootUrl('http://localhost/e-vote');
        $this->assertSame('http://localhost/e-vote/storage/'.$photoPath, $candidate->fresh()->photo_url);
    }

    public function test_candidate_creation_rejects_a_position_from_another_election(): void
    {
        $election = $this->createElection();
        $otherElection = $this->createElection(['year' => 2025]);
        $otherPosition = $this->createPosition($otherElection, 'President', 1);

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->post('/admin/candidates', [
                'name' => 'Amina Ade',
                'position_id' => $otherPosition->getKey(),
            ])
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('position_id');

        $this->assertDatabaseMissing('candidates', ['name' => 'Amina Ade']);
    }

    public function test_candidate_creation_rejects_non_image_uploads(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->post('/admin/candidates', [
                'name' => 'Amina Ade',
                'position_id' => $position->getKey(),
                'photo' => UploadedFile::fake()->create('candidate.png', 10, 'text/plain'),
            ])
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('photo');

        $this->assertDatabaseMissing('candidates', ['name' => 'Amina Ade']);
        $this->assertSame([], Storage::disk('public')->allFiles('candidates'));
    }

    public function test_election_admin_can_edit_a_candidate_and_keep_approval_when_moving_positions(): void
    {
        $election = $this->createElection();
        $president = $this->createPosition($election, 'President', 1);
        $secretary = $this->createPosition($election, 'Secretary', 2);
        $candidate = $this->createCandidate($president, 'Amina Ade', true, 1);
        $this->createCandidate($secretary, 'Existing Secretary', true, 1);

        $this->authenticateElectionAdmin()
            ->patch('/admin/candidates/'.$candidate->getKey(), [
                'name' => 'aMINA aDE UPDATED',
                'specialty' => 'Community Medicine',
                'position_id' => $secretary->getKey(),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'position_id' => $secretary->getKey(),
            'name' => 'Amina Ade Updated',
            'specialty' => 'Community Medicine',
            'display_order' => 2,
            'verified' => true,
        ]);
    }

    public function test_election_admin_can_update_one_candidate_detail_without_changing_other_fields(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);
        $photoPath = 'candidates/amina.png';
        Storage::disk('public')->put($photoPath, 'candidate-photo');
        $candidate->forceFill([
            'specialty' => 'Public Health',
            'photo_path' => $photoPath,
        ])->save();

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->patch('/admin/candidates/'.$candidate->getKey(), [
                'specialty' => 'Community Medicine',
            ])
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'position_id' => $position->getKey(),
            'name' => 'Amina Ade',
            'specialty' => 'Community Medicine',
            'display_order' => 1,
            'photo_path' => $photoPath,
            'verified' => false,
        ]);
        Storage::disk('public')->assertExists($photoPath);
    }

    public function test_election_admin_can_update_candidate_through_a_multipart_method_spoofed_request(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', true, 1);
        $oldPhotoPath = 'candidates/old-photo.png';
        Storage::disk('public')->put($oldPhotoPath, 'old-photo');
        $candidate->forceFill([
            'specialty' => 'Public Health',
            'photo_path' => $oldPhotoPath,
        ])->save();

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->post('/admin/candidates/'.$candidate->getKey(), [
                '_method' => 'PATCH',
                'name' => 'Amina Updated',
                'photo' => UploadedFile::fake()->image('replacement.png'),
            ])
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasNoErrors();

        $updatedCandidate = $candidate->fresh();
        $this->assertSame('Amina Updated', $updatedCandidate->name);
        $this->assertSame('Public Health', $updatedCandidate->specialty);
        $this->assertSame($position->getKey(), $updatedCandidate->position_id);
        $this->assertTrue($updatedCandidate->verified);
        $this->assertNotSame($oldPhotoPath, $updatedCandidate->photo_path);
        Storage::disk('public')->assertMissing($oldPhotoPath);
        Storage::disk('public')->assertExists($updatedCandidate->photo_path);
    }

    public function test_candidate_update_rejects_an_empty_patch_without_changing_the_candidate(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->patch('/admin/candidates/'.$candidate->getKey(), [])
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors([
                'candidate' => 'Choose at least one candidate detail to update.',
            ]);

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'name' => 'Amina Ade',
            'position_id' => $position->getKey(),
            'verified' => false,
        ]);
    }

    public function test_election_admin_can_approve_a_pending_candidate(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);

        $this->authenticateElectionAdmin()
            ->patch('/admin/candidates/'.$candidate->getKey().'/approve')
            ->assertRedirect();

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'verified' => true,
        ]);
    }

    public function test_election_admin_can_delete_a_candidate_and_remove_its_unused_photo(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);
        $photoPath = 'candidates/to-delete.png';
        Storage::disk('public')->put($photoPath, 'candidate-photo');
        $candidate->forceFill(['photo_path' => $photoPath])->save();

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->delete('/admin/candidates/'.$candidate->getKey())
            ->assertRedirect('/admin/candidates');

        $this->assertDatabaseMissing('candidates', ['id' => $candidate->getKey()]);
        Storage::disk('public')->assertMissing($photoPath);
    }

    public function test_deleting_a_candidate_keeps_a_photo_still_used_by_another_candidate(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $photoPath = 'candidates/shared.png';
        Storage::disk('public')->put($photoPath, 'candidate-photo');
        $candidateToDelete = $this->createCandidate($position, 'Amina Ade', false, 1);
        $candidateToKeep = $this->createCandidate($position, 'Bola Bello', true, 2);
        $candidateToDelete->forceFill(['photo_path' => $photoPath])->save();
        $candidateToKeep->forceFill(['photo_path' => $photoPath])->save();

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->delete('/admin/candidates/'.$candidateToDelete->getKey())
            ->assertRedirect('/admin/candidates');

        $this->assertDatabaseMissing('candidates', ['id' => $candidateToDelete->getKey()]);
        $this->assertDatabaseHas('candidates', ['id' => $candidateToKeep->getKey()]);
        Storage::disk('public')->assertExists($photoPath);
    }

    public function test_candidate_deletion_is_locked_after_a_ballot_is_submitted(): void
    {
        Storage::fake('public');
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);
        $photoPath = 'candidates/locked.png';
        Storage::disk('public')->put($photoPath, 'candidate-photo');
        $candidate->forceFill(['photo_path' => $photoPath])->save();
        $voter = User::factory()->create(['role' => 'voter']);
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->delete('/admin/candidates/'.$candidate->getKey())
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('candidate');

        $this->assertDatabaseHas('candidates', ['id' => $candidate->getKey()]);
        Storage::disk('public')->assertExists($photoPath);
    }

    public function test_election_admin_can_bulk_approve_selected_candidates(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $firstCandidate = $this->createCandidate($position, 'Amina Ade', false, 1);
        $secondCandidate = $this->createCandidate($position, 'Bola Bello', false, 2);

        $this->authenticateElectionAdmin()
            ->post('/admin/candidates/approve-selected', [
                'candidate_ids' => [$firstCandidate->getKey(), $secondCandidate->getKey()],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('candidates', ['id' => $firstCandidate->getKey(), 'verified' => true]);
        $this->assertDatabaseHas('candidates', ['id' => $secondCandidate->getKey(), 'verified' => true]);
    }

    public function test_super_admin_can_bulk_approve_selected_candidates(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);

        $this->authenticateSuperAdmin()
            ->post('/admin/candidates/approve-selected', [
                'candidate_ids' => [$candidate->getKey()],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('candidates', ['id' => $candidate->getKey(), 'verified' => true]);
    }

    public function test_super_admin_can_bulk_unapprove_selected_candidates(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $firstCandidate = $this->createCandidate($position, 'Amina Ade', true, 1);
        $secondCandidate = $this->createCandidate($position, 'Bola Bello', true, 2);

        $this->authenticateSuperAdmin()
            ->post('/admin/candidates/unapprove-selected', [
                'candidate_ids' => [$firstCandidate->getKey(), $secondCandidate->getKey()],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('candidates', ['id' => $firstCandidate->getKey(), 'verified' => false]);
        $this->assertDatabaseHas('candidates', ['id' => $secondCandidate->getKey(), 'verified' => false]);
    }

    public function test_candidate_unapproval_is_locked_after_a_ballot_is_submitted(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', true, 1);
        $voter = User::factory()->create(['role' => 'voter']);
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->authenticateSuperAdmin()
            ->from('/admin/candidates')
            ->patch('/admin/candidates/'.$candidate->getKey().'/unapprove')
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('candidate');

        $this->assertDatabaseHas('candidates', ['id' => $candidate->getKey(), 'verified' => true]);
    }

    public function test_bulk_approval_rejects_candidates_from_another_election_without_partial_changes(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);
        $otherElection = $this->createElection(['year' => 2025]);
        $otherPosition = $this->createPosition($otherElection, 'President', 1);
        $otherCandidate = $this->createCandidate($otherPosition, 'Out of year', false, 1);

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->post('/admin/candidates/approve-selected', [
                'candidate_ids' => [$candidate->getKey(), $otherCandidate->getKey()],
            ])
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('candidate_ids');

        $this->assertDatabaseHas('candidates', ['id' => $candidate->getKey(), 'verified' => false]);
        $this->assertDatabaseHas('candidates', ['id' => $otherCandidate->getKey(), 'verified' => false]);
    }

    public function test_bulk_approval_is_locked_after_the_poll_opens(): void
    {
        $opensAt = CarbonImmutable::now('UTC')->subMinute();
        $election = $this->createElection([
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(2),
            'lifecycle' => 'open',
        ]);
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->post('/admin/candidates/approve-selected', [
                'candidate_ids' => [$candidate->getKey()],
            ])
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('candidate');

        $this->assertDatabaseHas('candidates', ['id' => $candidate->getKey(), 'verified' => false]);
    }

    public function test_candidate_changes_are_locked_after_the_poll_opens(): void
    {
        $opensAt = CarbonImmutable::now('UTC')->subMinute();
        $election = $this->createElection([
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(2),
            'lifecycle' => 'open',
        ]);
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->patch('/admin/candidates/'.$candidate->getKey().'/approve')
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('candidate');

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'verified' => false,
        ]);
    }

    public function test_candidate_changes_are_locked_when_the_election_is_closed(): void
    {
        $election = $this->createElection(['lifecycle' => 'closed']);
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);

        $response = $this->authenticateElectionAdmin()
            ->get('/admin/candidates')
            ->assertOk();
        $this->assertTrue($response->inertiaProps('candidateDetailsLocked'));

        $this->from('/admin/candidates')
            ->patch('/admin/candidates/'.$candidate->getKey().'/approve')
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('candidate');

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'verified' => false,
        ]);
    }

    public function test_candidate_changes_are_locked_when_the_election_is_suspended(): void
    {
        $election = $this->createElection(['suspended' => true]);
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);

        $admin = $this->authenticateElectionAdmin();
        $response = $admin->get('/admin/candidates')->assertOk();
        $this->assertTrue($response->inertiaProps('candidateDetailsLocked'));

        $admin->from('/admin/candidates')
            ->patch('/admin/candidates/'.$candidate->getKey().'/approve')
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('candidate');

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'verified' => false,
        ]);
    }

    public function test_candidate_changes_are_locked_after_a_ballot_is_submitted(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);
        $voter = User::factory()->create(['role' => 'voter']);
        $election->participations()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $voter->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->authenticateElectionAdmin()
            ->from('/admin/candidates')
            ->patch('/admin/candidates/'.$candidate->getKey().'/approve')
            ->assertRedirect('/admin/candidates')
            ->assertSessionHasErrors('candidate');

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'verified' => false,
        ]);
    }

    public function test_candidate_management_forbids_support_admins(): void
    {
        $election = $this->createElection();
        $position = $this->createPosition($election, 'President', 1);

        $admin = $this->authenticateSupportAdmin();
        $response = $admin->get('/admin/candidates')->assertOk();
        $this->assertFalse($response->inertiaProps('canManageCandidates'));

        $admin->post('/admin/candidates', [
            'name' => 'Amina Ade',
            'position_id' => $position->getKey(),
        ])
            ->assertForbidden();
        $admin->post('/admin/candidates/approve-selected', [
            'candidate_ids' => [(string) Str::uuid()],
        ])->assertForbidden();
        $candidate = $this->createCandidate($position, 'Amina Ade', false, 1);
        $admin->delete('/admin/candidates/'.$candidate->getKey())->assertForbidden();

        $this->assertDatabaseHas('candidates', ['id' => $candidate->getKey()]);
    }

    public function test_unauthenticated_admin_is_redirected_to_admin_login(): void
    {
        $this->get('/admin/candidates')->assertRedirect('/admin/login');
    }

    public function test_candidate_management_does_not_expose_candidates_from_another_election(): void
    {
        $otherElection = $this->createElection(['year' => 2025]);
        $position = $this->createPosition($otherElection, 'President', 1);
        $candidate = $this->createCandidate($position, 'Other election candidate', false, 1);

        $this->authenticateElectionAdmin()
            ->patch('/admin/candidates/'.$candidate->getKey().'/approve')
            ->assertNotFound();
        $this->delete('/admin/candidates/'.$candidate->getKey())->assertNotFound();

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate->getKey(),
            'verified' => false,
        ]);
    }

    private function authenticateElectionAdmin(): self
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

    private function authenticateSupportAdmin(): self
    {
        $admin = Admin::query()->create([
            'name' => 'Support Administrator',
            'username' => 'support-admin',
            'email' => 'support@example.test',
            'password' => 'long-enough-admin-password',
            'role' => 'support_admin',
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        return $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);
    }

    private function authenticateSuperAdmin(): self
    {
        $admin = Admin::query()->create([
            'name' => 'Super Administrator',
            'username' => 'super-admin',
            'email' => 'super@example.test',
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

    private function createPosition(Election $election, string $name, int $displayOrder): Position
    {
        return Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'name' => $name,
            'display_order' => $displayOrder,
        ]);
    }

    private function createCandidate(
        Position $position,
        string $name,
        bool $verified,
        int $displayOrder,
    ): Candidate {
        return Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $position->getKey(),
            'name' => $name,
            'specialty' => null,
            'display_order' => $displayOrder,
            'verified' => $verified,
        ]);
    }
}
