<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    /**
     * Clear the test vote of the 2026 election (participations, ballot envelopes
     * and the cached result snapshot) so the system can be tested again. Uses the
     * existing election:clear-ballots command, which backs the records up first and
     * never touches voters, positions, candidates or the schedule.
     */
    public function up(): void
    {
        Artisan::call('election:clear-ballots', ['--year' => 2026, '--apply' => true]);
    }

    /**
     * Cleared ballots cannot be restored by a migration rollback.
     */
    public function down(): void
    {
        //
    }
};
