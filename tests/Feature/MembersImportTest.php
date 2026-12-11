<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\Participation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class MembersImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_csv_import_updates_existing_member_without_changing_voting_status(): void
    {
        $this->authenticateMemberManager();
        $election = $this->createElection(now()->addDay());
        $existing = User::factory()->create([
            'first_name' => 'Original',
            'last_name' => 'Member',
            'email' => 'doctor@example.test',
            'member_id' => 'ARD-IMPORT-001',
            'role' => 'voter',
        ]);
        $participation = Participation::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'user_id' => $existing->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        $csv = UploadedFile::fake()->createWithContent(
            'members.csv',
            "first_name,last_name,email,member_id,specialty\nDr. Updated,Member,doctor@example.test,ARD-IMPORT-001,Family Medicine\n",
        );

        $this->post('/admin/members/import/preview', ['file' => $csv])
            ->assertRedirect('/admin/members');
        $preview = session('members_import_preview');
        $this->assertSame([], $preview['errors']);
        $this->assertTrue($preview['rows'][0]['existing']);

        $this->post('/admin/members/import/confirm', ['token' => $preview['token']])
            ->assertRedirect('/admin/members');

        $this->assertDatabaseHas('users', [
            'id' => $existing->getKey(),
            'first_name' => 'Updated',
            'last_name' => 'Member',
            'specialty' => 'Family Medicine',
        ]);
        $this->assertDatabaseHas('participations', [
            'id' => $participation->getKey(),
            'status' => 'submitted',
            'submitted_at' => $participation->submitted_at,
        ]);
        $this->assertSame(1, User::query()->count());
    }

    public function test_import_rejects_duplicate_rows_before_any_write(): void
    {
        $this->authenticateMemberManager();
        $csv = UploadedFile::fake()->createWithContent(
            'members.csv',
            "first_name,last_name,email,member_id\nAmina,Okoro,doctor@example.test,ARD-IMPORT-002\nAmina,Okoro,doctor@example.test,ARD-IMPORT-002\n",
        );

        $this->post('/admin/members/import/preview', ['file' => $csv])
            ->assertRedirect('/admin/members');
        $preview = session('members_import_preview');
        $this->assertNotEmpty($preview['errors']);

        $this->post('/admin/members/import/confirm', ['token' => $preview['token']])
            ->assertSessionHasErrors('token');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_import_rejects_file_extensions_outside_excel_and_csv_formats(): void
    {
        $this->authenticateMemberManager();
        $file = UploadedFile::fake()->createWithContent('members.txt', 'not a supported spreadsheet');

        $this->post('/admin/members/import/preview', ['file' => $file])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_member_list_download_contains_all_voters_in_name_order(): void
    {
        $this->authenticateMemberManager();
        User::factory()->create([
            'first_name' => 'Zainab',
            'last_name' => 'Bello',
            'email' => 'zainab@example.test',
            'member_id' => 'ARD-LIST-002',
            'specialty' => 'Paediatrics',
            'role' => 'voter',
        ]);
        User::factory()->create([
            'first_name' => 'Amina',
            'last_name' => 'Okoro',
            'email' => 'amina@example.test',
            'member_id' => 'ARD-LIST-001',
            'specialty' => 'Family Medicine',
            'role' => 'voter',
        ]);
        User::factory()->create([
            'first_name' => 'Administrator',
            'last_name' => 'Account',
            'email' => 'admin-user@example.test',
            'role' => 'admin',
        ]);

        $response = $this->get('/admin/members/export');

        $response
            ->assertDownload('ard-uuth-members.csv')
            ->assertStreamedContent(
                "first_name,last_name,email,member_id,specialty\n".
                "Amina,Okoro,amina@example.test,ARD-LIST-001,\"Family Medicine\"\n".
                "Zainab,Bello,zainab@example.test,ARD-LIST-002,Paediatrics\n",
            );
    }

    public function test_member_list_download_forbids_administrators_without_member_management_access(): void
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

        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->get('/admin/members/export')
            ->assertForbidden();
    }

    public function test_member_register_defaults_to_ten_rows_per_page(): void
    {
        $this->authenticateMemberManager();
        for ($index = 1; $index <= 12; $index++) {
            User::factory()->create([
                'first_name' => 'Member'.$index,
                'role' => 'voter',
            ]);
        }

        $response = $this->get('/admin/members')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/Members')
                ->where('admin.name', 'Election Manager'));

        $this->assertSame(12, $response->inertiaProps('members.total'));
        $this->assertSame(10, $response->inertiaProps('filters.perPage'));
        $this->assertCount(10, $response->inertiaProps('members.data'));
    }

    public function test_eligibility_changes_are_blocked_after_the_poll_opens(): void
    {
        $admin = $this->authenticateMemberManager();
        $election = $this->createElection(now()->subMinute());
        $user = User::factory()->create([
            'member_id' => 'ARD-IMPORT-003',
            'role' => 'voter',
        ]);

        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->post('/admin/members/eligibility', [
                'user_ids' => [$user->getKey()],
                'eligible' => true,
            ])
            ->assertSessionHasErrors('eligible');

        $this->assertDatabaseMissing('elector_entries', [
            'election_id' => $election->getKey(),
            'user_id' => $user->getKey(),
        ]);
    }

    public function test_super_admin_can_change_email_and_delete_unprotected_member(): void
    {
        $admin = $this->authenticateMemberManager();
        $admin->forceFill(['role' => 'super_admin'])->save();
        $user = User::factory()->create(['role' => 'voter', 'email' => 'old@example.test']);
        $this->patch('/admin/members/'.$user->id, ['first_name' => 'Updated', 'last_name' => 'Member', 'email' => 'new@example.test'])->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'new@example.test', 'email_verified_at' => null, 'must_change_password' => true]);
        $this->assertDatabaseHas('audit_events', ['admin_id' => $admin->id, 'action' => 'member.email_updated']);
        $this->delete('/admin/members/'.$user->id)->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('audit_events', ['admin_id' => $admin->id, 'action' => 'member.deleted']);
    }

    public function test_election_admin_cannot_change_email_or_delete_member(): void
    {
        $this->authenticateMemberManager();
        $user = User::factory()->create(['role' => 'voter']);
        $this->patch('/admin/members/'.$user->id, ['first_name' => 'New', 'last_name' => 'Name', 'email' => 'new@example.test'])->assertForbidden();
        $this->delete('/admin/members/'.$user->id)->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email]);
    }

    public function test_super_admin_cannot_delete_member_with_participation(): void
    {
        $admin = $this->authenticateMemberManager();
        $admin->forceFill(['role' => 'super_admin'])->save();
        $election = $this->createElection(now()->addDay());
        $user = User::factory()->create(['role' => 'voter']);
        Participation::query()->create(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'user_id' => $user->id, 'acknowledgement' => (string) Str::uuid(), 'status' => 'submitted', 'submitted_at' => now()]);
        $this->delete('/admin/members/'.$user->id)->assertSessionHasErrors('member');
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('participations', ['user_id' => $user->id]);
    }

    public function test_super_admin_can_delete_non_voting_member_of_open_election_and_clear_unsubmitted_records(): void
    {
        $admin = $this->authenticateMemberManager();
        $admin->forceFill(['role' => 'super_admin'])->save();
        $election = $this->createElection(now()->subHour());
        $election->forceFill(['lifecycle' => 'open'])->save();
        $user = User::factory()->create(['role' => 'voter', 'member_id' => 'ARD-DEL-001']);
        ElectorEntry::query()->create(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'user_id' => $user->id, 'member_id' => 'ARD-DEL-001', 'eligible' => true]);
        Participation::query()->create(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'user_id' => $user->id, 'acknowledgement' => (string) Str::uuid(), 'status' => 'pending']);

        $this->get('/admin/members')->assertInertia(fn ($page) => $page->where('members.data.0.canDelete', true));
        $this->delete('/admin/members/'.$user->id)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('elector_entries', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('participations', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_events', ['admin_id' => $admin->id, 'action' => 'member.deleted']);
    }

    public function test_super_admin_can_correct_email_of_member_after_election_closes_without_removing_participation(): void
    {
        $admin = $this->authenticateMemberManager();
        $admin->forceFill(['role' => 'super_admin'])->save();
        $election = $this->createElection(now()->subDays(2));
        $election->forceFill(['lifecycle' => 'closed', 'closes_at' => now()->subDay()])->save();
        $user = User::factory()->create(['role' => 'voter']);
        Participation::query()->create(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'user_id' => $user->id, 'acknowledgement' => (string) Str::uuid(), 'status' => 'submitted', 'submitted_at' => now()->subDays(2)]);
        $this->patch('/admin/members/'.$user->id, ['first_name' => 'Corrected', 'last_name' => 'Member', 'email' => 'corrected@example.test'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'corrected@example.test']);
        $this->assertDatabaseHas('participations', ['user_id' => $user->id]);
        $this->delete('/admin/members/'.$user->id)->assertSessionHasErrors('member');
    }

    public function test_member_list_shows_and_filters_the_voter_category(): void
    {
        $this->authenticateMemberManager();
        User::factory()->create(['first_name' => 'Ada', 'email' => 'ada@example.test', 'member_id' => 'ARD-CAT-001', 'role' => 'voter'])
            ->forceFill(['member_type' => 'member'])->save();
        User::factory()->create(['first_name' => 'Ben', 'email' => 'pending.abc@pending.invalid', 'member_id' => 'ARD-CAT-002', 'role' => 'voter'])
            ->forceFill(['member_type' => 'house_officer'])->save();
        User::factory()->create(['first_name' => 'Cy', 'email' => 'cy@example.test', 'member_id' => 'ARD-CAT-003', 'role' => 'voter']);

        $this->get('/admin/members?category=house_officer')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.category', 'house_officer')
                ->has('members.data', 1)
                ->where('members.data.0.memberType', 'house_officer')
                ->where('members.data.0.memberTypeLabel', 'House Officer')
                ->where('members.data.0.emailPending', true));

        $this->get('/admin/members?category=none')
            ->assertInertia(fn ($page) => $page
                ->has('members.data', 1)
                ->where('members.data.0.firstName', 'Cy')
                ->where('members.data.0.emailPending', false));

        $this->get('/admin/members?category=admin')->assertSessionHasErrors('category');
    }

    private function authenticateMemberManager(): Admin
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

        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);

        return $admin;
    }

    private function createElection(\DateTimeInterface $opensAt): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => now()->addDays(2),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'draft',
            'suspended' => false,
        ]);
    }
}
