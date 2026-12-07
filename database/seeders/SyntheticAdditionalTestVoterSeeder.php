<?php

namespace Database\Seeders;

use App\Models\Election;
use App\Models\ElectorEntry;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class SyntheticAdditionalTestVoterSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->isLocal() && ! app()->environment('testing')) {
            throw new RuntimeException('Additional synthetic voters are restricted to local and testing environments.');
        }

        $election = Election::query()->where('year', 2026)->firstOrFail();
        $testUsers = [];
        $numberNames = [
            1 => 'One',
            2 => 'Two',
            3 => 'Three',
            4 => 'Four',
            5 => 'Five',
            6 => 'Six',
            7 => 'Seven',
        ];

        foreach (range(1, 7) as $number) {
            $user = User::query()->firstOrNew(['email' => "voter{$number}@example.test"]);
            $memberId = $user->member_id ?: sprintf('ARD-SYN-%03d', $number);
            $memberIdInUse = User::query()
                ->where('member_id', $memberId)
                ->when($user->exists, fn ($query) => $query->whereKeyNot($user->getKey()))
                ->exists();

            while ($memberIdInUse) {
                $memberId = 'ARD-TEST-'.Str::upper(Str::random(10));
                $memberIdInUse = User::query()->where('member_id', $memberId)->exists();
            }

            $attributes = [
                'first_name' => $user->exists ? $user->first_name : 'Synthetic Voter',
                'last_name' => $user->exists ? $user->last_name : $numberNames[$number],
                'member_id' => $memberId,
                'role' => 'voter',
            ];
            if (! $user->exists) {
                $attributes += [
                    'password' => Str::password(48),
                    'must_change_password' => true,
                    'temporary_password_expires_at' => null,
                    'password_changed_at' => null,
                    'email_verified_at' => null,
                ];
            }

            $user->forceFill($attributes)->save();
            $testUsers[] = $user;
        }

        foreach ($testUsers as $user) {
            $entry = ElectorEntry::query()->firstOrNew([
                'election_id' => $election->getKey(),
                'user_id' => $user->getKey(),
            ]);
            if (! $entry->exists) {
                $entry->id = (string) Str::uuid();
            }

            $entry->forceFill([
                'member_id' => $user->member_id,
                'eligible' => true,
            ])->save();
        }
    }
}
