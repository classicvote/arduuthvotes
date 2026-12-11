<?php

namespace Database\Seeders;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class SyntheticElectionSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Synthetic election fixtures are disabled in production.');
        }

        $electionId = 'c22f0062-05cc-47fc-9e03-a891e24a4d11';
        $now = now();
        $closesAt = now('Africa/Lagos')->startOfDay()->addHours(10)->addMinutes(40)->utc();
        Election::updateOrCreate(['id' => $electionId], [
            'title' => 'Election',
            'year' => 2026,
            'opens_at' => $now->copy()->subMinute(),
            'closes_at' => $closesAt,
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'demo-v1',
            'lifecycle' => 'open',
            'suspended' => false,
        ]);

        $positions = [
            ['name' => 'PRESIDENT', 'candidates' => ['Dr. Synthetic One', 'Dr. Synthetic Two']],
            ['name' => 'VICE PRESIDENT', 'candidates' => ['Dr. Synthetic Three', 'Dr. Synthetic Four']],
            ['name' => 'GENERAL SECRETARY', 'candidates' => ['Dr. Synthetic Five', 'Dr. Synthetic Six']],
            ['name' => 'ASSISTANT GENERAL SECRETARY', 'candidates' => ['Dr. Synthetic Seven', 'Dr. Synthetic Eight']],
            ['name' => 'TREASURER', 'candidates' => ['Dr. Synthetic Nine', 'Dr. Synthetic Ten']],
            ['name' => 'FINANCIAL SECRETARY', 'candidates' => ['Dr. Synthetic Eleven', 'Dr. Synthetic Twelve']],
            ['name' => 'PUBLICITY SECRETARY', 'candidates' => ['Dr. Synthetic Thirteen', 'Dr. Synthetic Fourteen']],
            ['name' => 'WELFARE SECRETARY', 'candidates' => ['Dr. Synthetic Fifteen', 'Dr. Synthetic Sixteen']],
            ['name' => 'ACADEMIC SECRETARY', 'candidates' => ['Dr. Synthetic Seventeen', 'Dr. Synthetic Eighteen']],
            ['name' => 'HOUSE OFFICERS REPRESENTATIVE', 'candidates' => ['Dr. Synthetic Twenty-One', 'Dr. Synthetic Twenty-Two']],
        ];

        $photoNumber = 1;
        foreach ($positions as $positionOrder => $positionData) {
            $position = Position::firstOrNew([
                'election_id' => $electionId,
                'display_order' => $positionOrder + 1,
            ]);
            if (! $position->exists) {
                $position->id = (string) Str::uuid();
            }
            $position->name = $positionData['name'];
            $position->save();

            foreach ($positionData['candidates'] as $candidateOrder => $name) {
                $sourcePhoto = base_path("ui/doc_image/{$photoNumber}.png");
                $photoPath = null;

                if (! is_file($sourcePhoto)) {
                    $sourcePhoto = public_path('images/logo.png');
                }

                if (is_file($sourcePhoto)) {
                    $photoPath = "candidates/synthetic-{$photoNumber}.png";
                    $photoContents = @file_get_contents($sourcePhoto);
                    if ($photoContents !== false) {
                        Storage::disk('public')->put($photoPath, $photoContents);
                    } else {
                        $photoPath = null;
                    }
                }

                $candidate = Candidate::firstOrNew([
                    'position_id' => $position->id,
                    'display_order' => $candidateOrder + 1,
                ]);
                if (! $candidate->exists) {
                    $candidate->id = (string) Str::uuid();
                }
                $candidate->fill([
                    'name' => $name,
                    'photo_path' => $photoPath,
                    'verified' => false,
                ])->save();
                $photoNumber++;
            }
        }
    }
}
