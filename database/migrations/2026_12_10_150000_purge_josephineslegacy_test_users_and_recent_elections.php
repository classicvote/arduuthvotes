<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Purge josephineslegacy test user accounts and recent test elections (Dec 9-10).
     */
    public function up(): void
    {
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

        // 1. Resolve user IDs matching emails or josephineslegacy domain
        $userIds = DB::table('users')
            ->whereIn('email', $emails)
            ->orWhere('email', 'like', '%@josephineslegacy.com')
            ->pluck('id')
            ->all();

        if ($userIds !== []) {
            DB::table('participations')->whereIn('user_id', $userIds)->delete();
            DB::table('elector_entries')->whereIn('user_id', $userIds)->delete();
            DB::table('audit_events')->whereIn('actor_id', $userIds)->delete();
            DB::table('password_reset_events')->whereIn('user_id', $userIds)->delete();
            if (DB::getSchemaBuilder()->hasTable('test_user_temp_table')) {
                DB::table('test_user_temp_table')->whereIn('user_id', $userIds)->delete();
            }
            DB::table('users')->whereIn('id', $userIds)->delete();
        }

        // 2. Resolve recent elections created or updated on Dec 9 or Dec 10 2026
        $electionIds = DB::table('elections')
            ->where('created_at', '>=', '2026-12-09 00:00:00')
            ->orWhere('updated_at', '>=', '2026-12-09 00:00:00')
            ->pluck('id')
            ->all();

        if ($electionIds !== []) {
            DB::table('result_snapshots')->whereIn('election_id', $electionIds)->delete();
            DB::table('ballot_envelopes')->whereIn('election_id', $electionIds)->delete();
            DB::table('participations')->whereIn('election_id', $electionIds)->delete();
            DB::table('elector_entries')->whereIn('election_id', $electionIds)->delete();

            $positionIds = DB::table('positions')->whereIn('election_id', $electionIds)->pluck('id')->all();
            if ($positionIds !== []) {
                DB::table('candidates')->whereIn('position_id', $positionIds)->delete();
                DB::table('positions')->whereIn('id', $positionIds)->delete();
            }

            DB::table('elections')->whereIn('id', $electionIds)->delete();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way cleanup migration
    }
};
