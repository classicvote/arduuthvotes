<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->isLocal() && app()->environment() !== 'testing') {
            throw new RuntimeException('Administrator accounts may only be seeded in local or testing environments.');
        }

        $accounts = [
            ['name' => 'Design Admin One', 'username' => 'admin1', 'email' => 'admin1@arduuth.test', 'role' => 'super_admin'],
            ['name' => 'Design Admin Two', 'username' => 'admin2', 'email' => 'admin2@arduuth.test', 'role' => 'election_admin'],
        ];

        foreach ($accounts as $account) {
            if (Admin::where('email', $account['email'])->exists()) {
                $this->command->warn("{$account['email']} already exists; password was not reset.");

                continue;
            }

            $password = Str::upper(Str::random(5)).'-'.Str::random(10).'-'.random_int(100, 999);
            Admin::create([
                ...$account,
                'password' => Hash::make($password),
                'status' => 'active',
                'email_verified_at' => now(),
                'must_change_password' => true,
            ]);
            $this->command->line("One-time initial password for {$account['email']}: {$password}");
        }
    }
}
