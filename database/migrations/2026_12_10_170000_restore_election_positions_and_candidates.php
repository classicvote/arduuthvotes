<?php

declare(strict_types=1);

use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Restore the official 2026 Election, positions, and approved candidates for all 10 positions.
     */
    public function up(): void
    {
        $electionId = 'c22f0062-05cc-47fc-9e03-a891e24a4d11';

        $election = Election::query()->where('year', 2026)->first();
        if (! $election) {
            $election = Election::query()->create([
                'id' => $electionId,
                'title' => 'ARD-UUTH Election 2026',
                'year' => 2026,
                'opens_at' => now('Africa/Lagos')->startOfDay()->utc(),
                'closes_at' => now('Africa/Lagos')->startOfDay()->addDays(7)->utc(),
                'timezone' => 'Africa/Lagos',
                'ballot_version' => '2026-v1',
                'lifecycle' => 'draft',
                'suspended' => false,
            ]);
        }

        $positionsData = [
            [
                'name' => 'PRESIDENT',
                'candidates' => ['Kenneth Ikott', 'Ekomobong Udoh'],
            ],
            [
                'name' => 'VICE PRESIDENT',
                'candidates' => ['Vivian Ukejung'],
            ],
            [
                'name' => 'GENERAL SECRETARY',
                'candidates' => ['Edidiong Uyah'],
            ],
            [
                'name' => 'ASSISTANT GENERAL SECRETARY',
                'candidates' => ['Otuekong-Abasi Idio', 'Ann Umoren'],
            ],
            [
                'name' => 'TREASURER',
                'candidates' => ['Ahonsi Godfrey Ohimai'],
            ],
            [
                'name' => 'FINANCIAL SECRETARY',
                'candidates' => ['Anietie Etuk'],
            ],
            [
                'name' => 'PUBLICITY SECRETARY',
                'candidates' => ['Emem Akpan'],
            ],
            [
                'name' => 'WELFARE SECRETARY',
                'candidates' => ['Ubong Edet'],
            ],
            [
                'name' => 'ACADEMIC SECRETARY',
                'candidates' => ['Iniobong Udofia'],
            ],
            [
                'name' => 'HOUSE OFFICERS REPRESENTATIVE',
                'candidates' => ['Kufre Effiong'],
            ],
        ];

        foreach ($positionsData as $order => $posData) {
            $position = Position::query()
                ->where('election_id', $election->id)
                ->where('name', $posData['name'])
                ->first();

            if (! $position) {
                $position = Position::query()->create([
                    'id' => (string) Str::uuid(),
                    'election_id' => $election->id,
                    'name' => $posData['name'],
                    'display_order' => $order + 1,
                    'included' => true,
                ]);
            } else {
                $position->forceFill(['included' => true, 'display_order' => $order + 1])->save();
            }

            foreach ($posData['candidates'] as $candOrder => $candName) {
                $candidate = Candidate::query()
                    ->where('position_id', $position->id)
                    ->where('name', $candName)
                    ->first();

                if (! $candidate) {
                    Candidate::query()->create([
                        'id' => (string) Str::uuid(),
                        'position_id' => $position->id,
                        'name' => $candName,
                        'display_order' => $candOrder + 1,
                        'verified' => true,
                    ]);
                } else {
                    $candidate->forceFill(['verified' => true, 'display_order' => $candOrder + 1])->save();
                }
            }
        }
    }

    public function down(): void
    {
        // Reversible migration
    }
};
