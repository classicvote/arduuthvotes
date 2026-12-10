<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\Participation;
use App\Models\User;
use App\Services\VoterRegisterImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class VoterRegisterImportTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->folder = sys_get_temp_dir().'/voter-import-test-'.Str::random(8);
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->folder.'/*') ?: []);
        rmdir($this->folder);

        parent::tearDown();
    }

    public function test_dry_run_reads_messy_files_and_writes_nothing(): void
    {
        $members = $this->csv('members.csv', "\u{FEFF}\"S/N\",\"Name of Eligible Voters\",\"EMAIL ADDRESSES\",,\n"
            ."1,\"OKAFOR, Dr. Ada Nneka \",\"\u{200E}ada.okafor@example.test\u{200E}\",,\n"
            ."2,\"BELLO,, Dr. Sani\",\"Sani.Bello@Example.TEST \",,\n"
            ."3,,,,\n"
            ."4,,,,\n");
        $houseOfficers = $this->csv('house-officers.csv', "s/n,Name,Email\n1,Dr. Chidi\u{2060} Eze,chidi.eze@example.test\n");

        $this->artisan('voters:import', ['--members' => $members, '--house-officers' => $houseOfficers])
            ->expectsOutputToContain('Dry run: nothing was written.')
            ->expectsOutputToContain('Register complete')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 0);

        $plan = app(VoterRegisterImportService::class)->run(['members' => $members, 'house_officers' => $houseOfficers], [], false);
        $this->assertSame(2, $plan['summary']['members']['named_rows']);
        $this->assertSame(2, $plan['summary']['members']['ignored_placeholders']);
        $this->assertSame(2, $plan['summary']['members']['new']);
        $this->assertSame(1, $plan['summary']['house_officers']['new']);
        $this->assertSame(
            ['ada.okafor@example.test', 'sani.bello@example.test', 'chidi.eze@example.test'],
            array_column($plan['creates'], 'email'),
        );
        $this->assertSame(['Ada Nneka', 'Sani', 'Chidi'], array_column($plan['creates'], 'first_name'));
        $this->assertSame(['Okafor', 'Bello', 'Eze'], array_column($plan['creates'], 'last_name'));
    }

    public function test_apply_creates_categorised_voters_updates_matches_and_is_idempotent(): void
    {
        $existing = User::factory()->create([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => 'ada.okafor@example.test',
            'member_id' => 'ARD-2026-007',
            'role' => 'voter',
        ]);
        $members = $this->csv('members.csv', "Name of Eligible Voters,Email Addresses\n\"OKAFOR, Dr. Ada\",ADA.OKAFOR@example.test\n\"BELLO, Dr. Sani\",sani.bello@example.test\n");
        $houseOfficers = $this->csv('house-officers.csv', "Name,Email\nDr. Chidi Eze,chidi.eze@example.test\n");
        $arguments = ['--members' => $members, '--house-officers' => $houseOfficers, '--apply' => true];

        $this->artisan('voters:import', $arguments)->assertSuccessful();

        $existing->refresh();
        $this->assertSame('Ada', $existing->first_name);
        $this->assertSame('Okafor', $existing->last_name);
        $this->assertSame('member', $existing->member_type);
        $this->assertSame('ARD-2026-007', $existing->member_id);

        $bello = User::query()->where('email', 'sani.bello@example.test')->firstOrFail();
        $this->assertSame('member', $bello->member_type);
        $this->assertSame('ARD-2026-008', $bello->member_id);
        $this->assertTrue((bool) $bello->must_change_password);
        $this->assertSame('voter', $bello->role);

        $eze = User::query()->where('email', 'chidi.eze@example.test')->firstOrFail();
        $this->assertSame('house_officer', $eze->member_type);
        $this->assertSame('ARD-2026-009', $eze->member_id);

        $snapshot = User::query()->orderBy('id')->get(['id', 'first_name', 'last_name', 'member_id', 'member_type', 'updated_at'])->toArray();
        $second = app(VoterRegisterImportService::class)->run(['members' => $members, 'house_officers' => $houseOfficers], [], true);

        $this->assertSame(2, $second['summary']['members']['unchanged']);
        $this->assertSame(1, $second['summary']['house_officers']['unchanged']);
        $this->assertSame([], $second['creates']);
        $this->assertSame($snapshot, User::query()->orderBy('id')->get(['id', 'first_name', 'last_name', 'member_id', 'member_type', 'updated_at'])->toArray());
    }

    public function test_invalid_and_missing_emails_are_rejected_unless_corrected_or_held_as_pending(): void
    {
        $members = $this->csv('members.csv', "Name,Email\n\"ONE, Dr. Ann\",ann.one:example.test\n\"TWO, Dr. Ben\",ben.two@example\n\"THREE, Dr. Cy\",\n");
        $houseOfficers = $this->csv('house-officers.csv', "Name,Email\nDr. Dee Four,\n");

        $plan = app(VoterRegisterImportService::class)->run(['members' => $members, 'house_officers' => $houseOfficers], [], false);
        $this->assertSame(3, $plan['summary']['members']['rejected']);
        $this->assertSame(1, $plan['summary']['house_officers']['rejected']);
        $this->assertFalse($plan['complete']);

        $corrections = $this->csv('corrections.csv', "list,row,original_email,email\nmembers,2,ann.one:example.test,ann.one@example.test\nmembers,3,ben.two@example,ben.two@example.test\n");
        $this->artisan('voters:import', [
            '--members' => $members,
            '--house-officers' => $houseOfficers,
            '--corrections' => $corrections,
            '--placeholder-missing-emails' => true,
            '--apply' => true,
        ])->expectsOutputToContain('Register NOT complete')->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'ann.one@example.test', 'member_type' => 'member']);
        $this->assertDatabaseHas('users', ['email' => 'ben.two@example.test', 'member_type' => 'member']);
        $pending = User::query()->where('email', 'like', '%@'.VoterRegisterImportService::PLACEHOLDER_DOMAIN)->get();
        $this->assertCount(2, $pending);
        $this->assertEqualsCanonicalizing(['member', 'house_officer'], $pending->pluck('member_type')->all());
        $this->assertDatabaseMissing('users', ['email' => 'ann.one:example.test']);
    }

    public function test_a_correction_that_does_not_match_the_source_row_is_a_conflict(): void
    {
        $members = $this->csv('members.csv', "Name,Email\n\"ONE, Dr. Ann\",ann.one:example.test\n");
        $houseOfficers = $this->csv('house-officers.csv', "Name,Email\n");
        $corrections = $this->csv('corrections.csv', "list,row,original_email,email\nmembers,2,someone.else@example.test,ann.one@example.test\n");

        $plan = app(VoterRegisterImportService::class)->run(
            ['members' => $members, 'house_officers' => $houseOfficers],
            ['corrections' => $corrections],
            true,
        );

        $this->assertSame(1, $plan['summary']['members']['conflicts']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_duplicate_emails_across_lists_and_category_changes_are_conflicts(): void
    {
        User::factory()->create(['email' => 'moved@example.test', 'member_id' => 'ARD-2026-001', 'role' => 'voter'])
            ->forceFill(['member_type' => 'house_officer'])->save();
        $members = $this->csv('members.csv', "Name,Email\n\"SAME, Dr. Pat\",shared@example.test\n\"MOVED, Dr. Lee\",moved@example.test\n");
        $houseOfficers = $this->csv('house-officers.csv', "Name,Email\nDr. Pat Same,Shared@example.test\n");

        $plan = app(VoterRegisterImportService::class)->run(['members' => $members, 'house_officers' => $houseOfficers], [], true);

        $this->assertSame(2, $plan['summary']['members']['conflicts']);
        $this->assertSame(1, $plan['summary']['house_officers']['conflicts']);
        $this->assertDatabaseMissing('users', ['email' => 'shared@example.test']);
        $this->assertDatabaseHas('users', ['email' => 'moved@example.test', 'member_type' => 'house_officer']);
    }

    public function test_removing_unlisted_voters_keeps_test_accounts_and_anyone_with_voting_history(): void
    {
        $election = $this->createElection(now()->addDay());
        $listed = User::factory()->create(['email' => 'listed@example.test', 'member_id' => 'ARD-2026-001', 'role' => 'voter']);
        $unlisted = User::factory()->create(['email' => 'unlisted@example.test', 'member_id' => 'ARD-2026-002', 'role' => 'voter']);
        $testAccount = User::factory()->create(['email' => 'tester@example.test', 'member_id' => 'ARD-SYN-001', 'role' => 'voter']);
        $voted = User::factory()->create(['email' => 'voted@example.test', 'member_id' => 'ARD-2026-003', 'role' => 'voter']);
        $this->registerOn($election, $unlisted);
        $previousElection = $this->createElection(now()->subYear());
        $previousElection->forceFill(['year' => 2025, 'lifecycle' => 'closed'])->save();
        Participation::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $previousElection->getKey(),
            'user_id' => $voted->getKey(),
            'acknowledgement' => (string) Str::uuid(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        $members = $this->csv('members.csv', "Name,Email\n\"LISTED, Dr. Kim\",listed@example.test\n");
        $houseOfficers = $this->csv('house-officers.csv', "Name,Email\nDr. New Officer,new.officer@example.test\n");
        $arguments = [
            '--members' => $members,
            '--house-officers' => $houseOfficers,
            '--remove-unlisted' => true,
            '--keep-member-id-prefix' => ['ARD-SYN-'],
        ];

        $this->artisan('voters:import', $arguments)->assertSuccessful();
        $this->assertDatabaseHas('users', ['id' => $unlisted->getKey()]);

        $this->artisan('voters:import', [...$arguments, '--apply' => true])
            ->expectsOutputToContain('1 to remove, 1 kept by prefix, 1 protected')
            ->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $unlisted->getKey()]);
        $this->assertDatabaseMissing('elector_entries', ['user_id' => $unlisted->getKey()]);
        $this->assertDatabaseHas('users', ['id' => $listed->getKey(), 'member_type' => 'member']);
        $this->assertDatabaseHas('users', ['id' => $testAccount->getKey()]);
        $this->assertDatabaseHas('users', ['id' => $voted->getKey()]);
        $this->assertDatabaseHas('participations', ['user_id' => $voted->getKey(), 'status' => 'submitted']);
        $this->assertDatabaseHas('users', ['email' => 'new.officer@example.test', 'member_id' => 'ARD-2026-004']);
        $this->assertCount(1, glob(Storage::disk('local')->path('voter-imports/backups').'/*.json'));
    }

    public function test_listed_voters_are_added_to_the_register_only_before_voting_starts(): void
    {
        $election = $this->createElection(now()->addDay());
        $members = $this->csv('members.csv', "Name,Email\n\"ONE, Dr. Ann\",ann@example.test\n");
        $houseOfficers = $this->csv('house-officers.csv', "Name,Email\nDr. Ben Two,ben@example.test\n");
        $arguments = ['--members' => $members, '--house-officers' => $houseOfficers, '--add-to-register' => true, '--apply' => true];

        $this->artisan('voters:import', $arguments)->assertSuccessful();
        $this->assertSame(2, ElectorEntry::query()->where('election_id', $election->getKey())->where('eligible', true)->count());

        $election->forceFill(['opens_at' => now()->subMinute()])->save();
        $members = $this->csv('members.csv', "Name,Email\n\"ONE, Dr. Ann\",ann@example.test\n\"THREE, Dr. Cy\",cy@example.test\n");

        $this->artisan('voters:import', [...$arguments, '--members' => $members])
            ->expectsOutputToContain('the register was not changed')
            ->assertSuccessful();
        $this->assertSame(2, ElectorEntry::query()->where('election_id', $election->getKey())->count());
    }

    public function test_reports_never_contain_email_addresses(): void
    {
        $members = $this->csv('members.csv', "Name,Email\n\"ONE, Dr. Ann\",ann@example.test\n\"TWO, Dr. Ben\",bad-email\n");
        $houseOfficers = $this->csv('house-officers.csv', "Name,Email\n");

        $this->artisan('voters:import', ['--members' => $members, '--house-officers' => $houseOfficers])->assertSuccessful();

        $reports = glob(Storage::disk('local')->path('voter-imports/reports').'/*.csv');
        $this->assertCount(1, $reports);
        $contents = (string) file_get_contents($reports[0]);
        $this->assertStringContainsString('ONE, Dr. Ann', $contents);
        $this->assertStringNotContainsString('@', $contents);
        $this->assertStringNotContainsString('bad-email', $contents);
    }

    public function test_names_are_split_with_the_surname_before_the_comma(): void
    {
        $this->assertSame(['first_name' => 'Ada Nneka', 'last_name' => 'Okafor'], VoterRegisterImportService::splitName('OKAFOR, Dr. ADA NNEKA'));
        $this->assertSame(['first_name' => 'Sani', 'last_name' => 'Bello'], VoterRegisterImportService::splitName('BELLO,, Dr. Sani`'));
        $this->assertSame(['first_name' => 'Chidi', 'last_name' => 'Eze'], VoterRegisterImportService::splitName('Dr. Chidi Eze'));
        $this->assertNull(VoterRegisterImportService::splitName('Dr. Single'));
    }

    private function csv(string $name, string $contents): string
    {
        $path = $this->folder.'/'.$name;
        file_put_contents($path, $contents);

        return $path;
    }

    private function registerOn(Election $election, User $user): void
    {
        ElectorEntry::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->getKey(),
            'user_id' => $user->getKey(),
            'member_id' => $user->member_id,
            'eligible' => true,
        ]);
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
