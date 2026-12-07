<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(SyntheticUserSeeder::class);
        $this->call(SyntheticElectionSeeder::class);
        if (app()->isLocal() || app()->environment() === 'testing') {
            $this->call(SyntheticAdditionalTestVoterSeeder::class);
            $this->call(AdminSeeder::class);
        }
    }
}
