<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class PurgeJosephinesLegacyUsers extends Command
{
    protected $signature = 'purge:legacy-users';

    protected $description = 'Safely delete specific @josephineslegacy.com users without affecting elections.';

    public function handle(): int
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

        $userIds = DB::table('users')
            ->whereIn('email', $emails)
            ->pluck('id')
            ->all();

        if (empty($userIds)) {
            $this->info('No matching users found to delete.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($userIds) {
            DB::table('participations')->whereIn('user_id', $userIds)->delete();
            DB::table('elector_entries')->whereIn('user_id', $userIds)->delete();
            DB::table('audit_events')->whereIn('actor_id', $userIds)->delete();
            DB::table('password_reset_events')->whereIn('user_id', $userIds)->delete();

            if (DB::getSchemaBuilder()->hasTable('test_user_temp_table')) {
                DB::table('test_user_temp_table')->whereIn('user_id', $userIds)->delete();
            }

            DB::table('users')->whereIn('id', $userIds)->delete();
        });

        $this->info('Successfully deleted ' . count($userIds) . ' users and their associated records.');

        return self::SUCCESS;
    }
}
