<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\Participation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TestDataCleanupMigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_placeholder_voters_are_removed_and_real_members_are_kept(): void
    {
        $election = $this->createElection();
        $placeholder = $this->createVoter($election, 'ARD-UUTH-007', 'voter7@arduuth.org', 'Member', '7');
        $realWithSimilarId = $this->createVoter($election, 'ARD-UUTH-008', 'real.person@example.test', 'Amina', 'Okoro');
        $realWithSimilarName = $this->createVoter($election, 'ARD-2026-001', 'voter9@arduuth.org', 'Member', '9');

        $this->runMigration('2026_12_11_020100_delete_generated_placeholder_voters.php');

        $this->assertFalse(User::query()->whereKey($placeholder->id)->exists());
        $this->assertFalse(ElectorEntry::query()->where('user_id', $placeholder->id)->exists());
        $this->assertTrue(User::query()->whereKey($realWithSimilarId->id)->exists());
        $this->assertTrue(User::query()->whereKey($realWithSimilarName->id)->exists());
        $this->assertSame(2, ElectorEntry::query()->count());
    }

    public function test_test_ballots_are_cleared_without_touching_voters(): void
    {
        $election = $this->createElection();
        $voter = $this->createVoter($election, 'ARD-2026-001', 'amina@example.test', 'Amina', 'Okoro');
        Participation::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'user_id' => $voter->id,
            'acknowledgement' => 'ACK-TEST-0001',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        DB::table('ballot_envelopes')->insert([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'ballot_version' => 'test-v1',
            'ciphertext' => 'encrypted',
            'key_version' => 1,
            'created_at' => now(),
        ]);

        $this->runMigration('2026_12_11_020000_clear_2026_test_ballots.php');

        $this->assertSame(0, DB::table('participations')->count());
        $this->assertSame(0, DB::table('ballot_envelopes')->count());
        $this->assertTrue(User::query()->whereKey($voter->id)->exists());
        $this->assertSame(1, ElectorEntry::query()->count());
    }

    private function runMigration(string $file): void
    {
        $migration = require database_path('migrations/'.$file);
        $migration->up();
    }

    private function createElection(): Election
    {
        return Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'Test Election',
            'year' => 2026,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);
    }

    private function createVoter(Election $election, string $memberId, string $email, string $firstName, string $lastName): User
    {
        $voter = User::factory()->create([
            'member_id' => $memberId,
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'role' => 'voter',
        ]);

        ElectorEntry::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'user_id' => $voter->id,
            'member_id' => $memberId,
            'eligible' => true,
        ]);

        return $voter;
    }
}
