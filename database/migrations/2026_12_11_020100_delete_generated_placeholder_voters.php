<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Remove the 227 placeholder voters ("Member 1" … "Member 227",
     * voterN@arduuth.org, member IDs ARD-UUTH-001 … ARD-UUTH-227) that the
     * deleted election:restore-roster command inserted. A row is removed only
     * when its member ID, email and name all match the generated pattern for
     * the same number, so no real member can be caught by it.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $userIds = [];
            for ($number = 1; $number <= 227; $number++) {
                $userId = DB::table('users')
                    ->where('member_id', sprintf('ARD-UUTH-%03d', $number))
                    ->where('email', "voter{$number}@arduuth.org")
                    ->where('first_name', 'Member')
                    ->where('last_name', (string) $number)
                    ->value('id');

                if ($userId !== null) {
                    $userIds[] = $userId;
                }
            }

            if ($userIds === []) {
                return;
            }

            if (DB::table('participations')->whereIn('user_id', $userIds)->where('status', 'submitted')->exists()) {
                throw new RuntimeException('Refusing to delete placeholder voters: some have submitted ballots. Clear the test ballots first.');
            }

            foreach (array_chunk($userIds, 200) as $chunk) {
                DB::table('participations')->whereIn('user_id', $chunk)->delete();
                DB::table('elector_entries')->whereIn('user_id', $chunk)->delete();
                DB::table('sessions')->whereIn('user_id', $chunk)->delete();
                DB::table('users')->whereIn('id', $chunk)->delete();
            }
        });
    }

    /**
     * The placeholder voters are not recreated.
     */
    public function down(): void
    {
        //
    }
};
