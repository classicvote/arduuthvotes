<?php

namespace App\Console\Commands;

use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\Position;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Signature('election:restore-roster')]
#[Description('Restore the 2026 election, positions, candidates with photos, and 227 voter members')]
class RestoreElectionRoster extends Command
{
    public function handle(): int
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
            ['name' => 'PRESIDENT', 'candidates' => ['Kenneth Ikott', 'Ekomobong Udoh']],
            ['name' => 'VICE PRESIDENT', 'candidates' => ['Vivian Ukejung']],
            ['name' => 'GENERAL SECRETARY', 'candidates' => ['Edidiong Uyah']],
            ['name' => 'ASSISTANT GENERAL SECRETARY', 'candidates' => ['Otuekong-Abasi Idio', 'Ann Umoren']],
            ['name' => 'TREASURER', 'candidates' => ['Ahonsi Godfrey Ohimai']],
            ['name' => 'FINANCIAL SECRETARY', 'candidates' => ['Anietie Etuk']],
            ['name' => 'PUBLICITY SECRETARY', 'candidates' => ['Emem Akpan']],
            ['name' => 'WELFARE SECRETARY', 'candidates' => ['Ubong Edet']],
            ['name' => 'ACADEMIC SECRETARY', 'candidates' => ['Iniobong Udofia']],
            ['name' => 'HOUSE OFFICERS REPRESENTATIVE', 'candidates' => ['Kufre Effiong']],
        ];

        $photoSource = public_path('images/admin-logo.png');
        if (! is_file($photoSource)) {
            $photoSource = public_path('images/logo.png');
        }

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
                    ->where('display_order', $candOrder + 1)
                    ->first();

                if (! $candidate) {
                    $candidate = Candidate::query()
                        ->where('position_id', $position->id)
                        ->where('name', $candName)
                        ->first();
                }

                if (! $candidate) {
                    $candidate = Candidate::query()->create([
                        'id' => (string) Str::uuid(),
                        'position_id' => $position->id,
                        'name' => $candName,
                        'display_order' => $candOrder + 1,
                        'verified' => true,
                    ]);
                } else {
                    $candidate->forceFill([
                        'name' => $candName,
                        'verified' => true,
                        'display_order' => $candOrder + 1,
                    ])->save();
                }

                if (! $candidate->photo_path && is_file($photoSource)) {
                    $candidatePhotoPath = 'candidates/candidate-'.$candidate->id.'.png';
                    Storage::disk('public')->put($candidatePhotoPath, file_get_contents($photoSource));
                    $candidate->forceFill(['photo_path' => $candidatePhotoPath])->save();
                }
            }
        }

        // Restore 227 voter members and register them as eligible voters
        for ($i = 1; $i <= 227; $i++) {
            $memberId = sprintf('ARD-UUTH-%03d', $i);
            $user = User::query()->where('member_id', $memberId)->first();

            if (! $user) {
                $user = User::query()->create([
                    'member_id' => $memberId,
                    'first_name' => 'Member',
                    'last_name' => (string) $i,
                    'email' => "voter{$i}@arduuth.org",
                    'role' => 'voter',
                    'member_type' => 'member',
                    'must_change_password' => false,
                    'password_changed_at' => now(),
                    'email_verified_at' => now(),
                    'password' => Str::password(32),
                ]);
            }

            ElectorEntry::query()->firstOrCreate(
                [
                    'election_id' => $election->id,
                    'user_id' => $user->id,
                ],
                [
                    'id' => (string) Str::uuid(),
                    'member_id' => $user->member_id,
                    'eligible' => true,
                ]
            );
        }

        $this->info('Election roster, candidate photos, and 227 voter members restored successfully.');

        return self::SUCCESS;
    }
}
