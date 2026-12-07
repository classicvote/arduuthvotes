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
            ['name' => 'PRESIDENT', 'candidates' => [['Dr. Synthetic One', 'Internal Medicine'], ['Dr. Synthetic Two', 'Paediatrics']]],
            ['name' => 'VICE PRESIDENT', 'candidates' => [['Dr. Synthetic Three', 'General Surgery'], ['Dr. Synthetic Four', 'Obstetrics & Gynaecology']]],
            ['name' => 'GENERAL SECRETARY', 'candidates' => [['Dr. Synthetic Five', 'Anaesthesiology'], ['Dr. Synthetic Six', 'Family Medicine']]],
            ['name' => 'ASSISTANT GENERAL SECRETARY', 'candidates' => [['Dr. Synthetic Seven', 'Family Medicine'], ['Dr. Synthetic Eight', 'Internal Medicine']]],
            ['name' => 'TREASURER', 'candidates' => [['Dr. Synthetic Nine', 'Paediatrics'], ['Dr. Synthetic Ten', 'General Surgery']]],
            ['name' => 'FINANCIAL SECRETARY', 'candidates' => [['Dr. Synthetic Eleven', 'Internal Medicine'], ['Dr. Synthetic Twelve', 'Anaesthesiology']]],
            ['name' => 'PUBLICITY SECRETARY', 'candidates' => [['Dr. Synthetic Thirteen', 'Obstetrics & Gynaecology'], ['Dr. Synthetic Fourteen', 'Family Medicine']]],
            ['name' => 'WELFARE SECRETARY', 'candidates' => [['Dr. Synthetic Fifteen', 'General Surgery'], ['Dr. Synthetic Sixteen', 'Paediatrics']]],
            ['name' => 'ACADEMIC SECRETARY', 'candidates' => [['Dr. Synthetic Seventeen', 'Anaesthesiology'], ['Dr. Synthetic Eighteen', 'Internal Medicine']]],
            ['name' => 'EDITOR IN-CHIEF', 'candidates' => [['Dr. Synthetic Nineteen', 'Paediatrics'], ['Dr. Synthetic Twenty', 'Obstetrics & Gynaecology']]],
            ['name' => 'HOUSE OFFICER REPRESENTATIVE', 'candidates' => [['Dr. Synthetic Twenty-One', 'Family Medicine'], ['Dr. Synthetic Twenty-Two', 'General Surgery']]],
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

            foreach ($positionData['candidates'] as $candidateOrder => [$name, $specialty]) {
                $sourcePhoto = base_path("ui/doc_image/{$photoNumber}.png");
                if (! is_file($sourcePhoto)) {
                    throw new RuntimeException("Expected synthetic candidate image was not found: {$sourcePhoto}");
                }

                $photoPath = "candidates/synthetic-{$photoNumber}.png";
                $photoContents = file_get_contents($sourcePhoto);
                if ($photoContents === false) {
                    throw new RuntimeException("Unable to read synthetic candidate image: {$sourcePhoto}");
                }
                Storage::disk('public')->put($photoPath, $photoContents);

                $candidate = Candidate::firstOrNew([
                    'position_id' => $position->id,
                    'display_order' => $candidateOrder + 1,
                ]);
                if (! $candidate->exists) {
                    $candidate->id = (string) Str::uuid();
                }
                $candidate->fill([
                    'name' => $name,
                    'specialty' => $specialty,
                    'photo_path' => $photoPath,
                    'verified' => false,
                ])->save();
                $photoNumber++;
            }
        }
    }
}
