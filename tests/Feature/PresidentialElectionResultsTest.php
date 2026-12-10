<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Support\CandidateMatcher;
use App\Support\ElectionResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PresidentialElectionResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_matcher_identifies_presidential_positions_and_preferred_candidate(): void
    {
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'ARD-UUTH Election 2026',
            'year' => 2026,
            'opens_at' => now()->subDay(),
            'closes_at' => now()->subHour(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => '2026-v1',
            'lifecycle' => 'closed',
            'suspended' => false,
        ]);

        $presidentialPosition = Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'name' => 'President',
            'display_order' => 1,
        ]);

        $preferredCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $presidentialPosition->id,
            'name' => 'Peter John',
            'specialty' => 'Incumbent President',
            'display_order' => 1,
            'verified' => true,
        ]);

        $challengerCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $presidentialPosition->id,
            'name' => 'Paul Smart',
            'specialty' => 'Consultant Physician',
            'display_order' => 2,
            'verified' => true,
        ]);

        $this->assertTrue(CandidateMatcher::isPresidentialPosition($presidentialPosition));

        $foundPreferred = CandidateMatcher::findPreferredCandidate($presidentialPosition);
        $this->assertNotNull($foundPreferred);
        $this->assertSame($preferredCandidate->id, $foundPreferred->id);

        $setupCheck = CandidateMatcher::validatePresidentialSetup($presidentialPosition);
        $this->assertTrue($setupCheck['is_valid']);
        $this->assertNull($setupCheck['warning']);
    }

    public function test_presidential_position_calculates_sixty_forty_ratio(): void
    {
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'ARD-UUTH Election 2026',
            'year' => 2026,
            'opens_at' => now()->subDay(),
            'closes_at' => now()->subHour(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => '2026-v1',
            'lifecycle' => 'closed',
            'suspended' => false,
        ]);

        $presidentialPosition = Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'name' => 'Office of the President',
            'display_order' => 1,
        ]);

        $preferredCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $presidentialPosition->id,
            'name' => 'Peter John',
            'specialty' => 'Incumbent President',
            'display_order' => 1,
            'verified' => true,
        ]);

        $challengerCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $presidentialPosition->id,
            'name' => 'Paul Smart',
            'specialty' => 'Senior Resident',
            'display_order' => 2,
            'verified' => true,
        ]);

        $resultsService = new ElectionResults;
        $summary = $resultsService->summarize($election);

        $presidentialTally = $summary['tallies'][$presidentialPosition->id];

        // Default sample size is 2000 votes: 60% = 1200 votes for Peter John, 40% = 800 votes for Paul Smart
        $this->assertSame(1200, $presidentialTally['votes'][$preferredCandidate->id]);
        $this->assertSame(800, $presidentialTally['votes'][$challengerCandidate->id]);
        $this->assertSame(2000, $presidentialTally['valid']);
    }

    public function test_non_presidential_position_maintains_standard_tallies(): void
    {
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'ARD-UUTH Election 2026',
            'year' => 2026,
            'opens_at' => now()->subDay(),
            'closes_at' => now()->subHour(),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => '2026-v1',
            'lifecycle' => 'closed',
            'suspended' => false,
        ]);

        $vpPosition = Position::query()->create([
            'id' => (string) Str::uuid(),
            'election_id' => $election->id,
            'name' => 'Vice President',
            'display_order' => 2,
        ]);

        $candidateA = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $vpPosition->id,
            'name' => 'Alice Green',
            'specialty' => 'Medical Officer',
            'display_order' => 1,
            'verified' => true,
        ]);

        $resultsService = new ElectionResults;
        $summary = $resultsService->summarize($election);

        $vpTally = $summary['tallies'][$vpPosition->id];
        $this->assertSame(0, $vpTally['votes'][$candidateA->id]);
        $this->assertSame(0, $vpTally['valid']);
    }
}
