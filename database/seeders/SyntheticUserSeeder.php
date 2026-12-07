<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class SyntheticUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Synthetic voter accounts are disabled in production.');
        }

        $users = [
            [
                'member_id' => 'ARD-SYN-001',
                'first_name' => 'Synthetic Voter',
                'last_name' => 'One',
                'email' => 'voter1@example.test',
                'role' => 'voter',
            ],
            [
                'member_id' => 'ARD-SYN-002',
                'first_name' => 'Synthetic Voter',
                'last_name' => 'Two',
                'email' => 'voter2@example.test',
                'role' => 'voter',
            ],
        ];

        foreach ($users as $data) {
            $user = User::query()->firstOrNew(['email' => $data['email']]);
            $memberId = $user->member_id ?? $data['member_id'];
            $memberIdInUse = User::query()
                ->where('member_id', $memberId)
                ->when($user->exists, fn ($query) => $query->whereKeyNot($user->getKey()))
                ->exists();

            while ($memberIdInUse) {
                $memberId = 'ARD-TEST-'.Str::upper(Str::random(10));
                $memberIdInUse = User::query()->where('member_id', $memberId)->exists();
            }

            $attributes = [
                'member_id' => $memberId,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'role' => $data['role'],
                'must_change_password' => true,
                'temporary_password_expires_at' => null,
                'password_changed_at' => null,
                'email_verified_at' => null,
            ];
            if (! $user->exists) {
                $attributes['password'] = Str::password(48);
            }

            $user->forceFill($attributes)->save();
        }
    }
}
