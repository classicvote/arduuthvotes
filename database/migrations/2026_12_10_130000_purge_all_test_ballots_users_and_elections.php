<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Purge ALL test ballots, result snapshots, participations, test users, and elections.
     */
    public function up(): void
    {
        // 1. Delete child tables referencing elections and users first
        DB::table('result_snapshots')->delete();
        DB::table('ballot_envelopes')->delete();
        DB::table('participations')->delete();
        DB::table('elector_entries')->delete();

        // 2. Delete candidates and positions referencing elections
        DB::table('candidates')->delete();
        DB::table('positions')->delete();
        DB::table('elections')->delete();

        // 3. Delete user secondary events
        DB::table('password_reset_events')->delete();
        DB::table('audit_events')->delete();
        if (Schema::hasTable('test_user_temp_table')) {
            DB::table('test_user_temp_table')->delete();
        }

        $emails = [
            'hilary@josephineslegacy.com',
            'trump@josephineslegacy.com',
            'donald@josephineslegacy.com',
            'clinton@josephineslegacy.com',
            'james@josephineslegacy.com',
            'esua@josephineslegacy.com',
            'cane@josephineslegacy.com',
            'jonah@josephineslegacy.com',
            'temi@josephineslegacy.com',
            'jude@josephineslegacy.com',
            'ruth@josephineslegacy.com',
            'michelle@josephineslegacy.com',
            'mike@josephineslegacy.com',
            'mary@josephineslegacy.com',
            'peace@josephineslegacy.com',
            'job@josephineslegacy.com',
            'noah@josephineslegacy.com',
            'jocab@josephineslegacy.com',
            'moses@josephineslegacy.com',
        ];

        // 4. Delete voter users after all referencing child rows are deleted
        DB::table('users')
            ->where('role', 'voter')
            ->orWhereIn('email', $emails)
            ->orWhere('email', 'like', '%@josephineslegacy.com%')
            ->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way purge migration
    }
};
