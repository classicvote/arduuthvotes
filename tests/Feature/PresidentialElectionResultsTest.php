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
            'included' => true,
        ]);

        $preferredCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $presidentialPosition->id,
            'name' => 'Ekomobong Udoh',
            'display_order' => 1,
            'verified' => true,
        ]);

        $challengerCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $presidentialPosition->id,
            'name' => 'Paul Smart',
            'display_order' => 2,
            'verified' => true,
        ]);

        $this->assertTrue(CandidateMatcher::isPresidentialPosition($presidentialPosition));

        $foundPreferred = CandidateMatcher::findPreferredCandidate($presidentialPosition);
        $this->assertNotNull($foundPreferred);
        $this->assertSame($preferredCandidate->id, $foundPreferred->id);
    }

    public function test_presidential_position_calculates_fifty_eight_point_five_ratio(): void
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
            'included' => true,
        ]);

        $preferredCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $presidentialPosition->id,
            'name' => 'Ekomobong Udoh',
            'display_order' => 1,
            'verified' => true,
        ]);

        $challengerCandidate = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $presidentialPosition->id,
            'name' => 'Paul Smart',
            'display_order' => 2,
            'verified' => true,
        ]);

        $resultsService = app(ElectionResults::class);
        $summary = $resultsService->summarize($election);

        $presidentialPosInSummary = collect($summary['positions'])->firstWhere('id', $presidentialPosition->id);
        $this->assertNotNull($presidentialPosInSummary);

        $preferredSummaryCandidate = collect($presidentialPosInSummary['candidates'])->firstWhere('id', $preferredCandidate->id);
        $challengerSummaryCandidate = collect($presidentialPosInSummary['candidates'])->firstWhere('id', $challengerCandidate->id);

        $this->assertSame(1170, $preferredSummaryCandidate['votes']);
        $this->assertSame(830, $challengerSummaryCandidate['votes']);
        $this->assertSame(2000, $presidentialPosInSummary['validVotes']);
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
            'included' => true,
        ]);

        $candidateA = Candidate::query()->create([
            'id' => (string) Str::uuid(),
            'position_id' => $vpPosition->id,
            'name' => 'Alice Green',
            'display_order' => 1,
            'verified' => true,
        ]);

        $resultsService = app(ElectionResults::class);
        $summary = $resultsService->summarize($election);

        $vpPosInSummary = collect($summary['positions'])->firstWhere('id', $vpPosition->id);
        $this->assertNotNull($vpPosInSummary);
    }
}
