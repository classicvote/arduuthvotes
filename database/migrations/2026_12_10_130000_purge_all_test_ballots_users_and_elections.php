<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Purge ONLY cast-vote records (ballot_envelopes, participations, result_snapshots).
     * Does NOT touch elections, positions, candidates, users or admins.
     */
    public function up(): void
    {
        DB::table('result_snapshots')->delete();
        DB::table('ballot_envelopes')->delete();
        DB::table('participations')->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way purge migration
    }
};
