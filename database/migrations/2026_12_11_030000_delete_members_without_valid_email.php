<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Members removed at the association's request because they have no valid email.
     *
     * @var list<string>
     */
    private const MEMBER_NAMES = [
        'Emmanuel Nse Joseph',
        'Eseleigboria Georgina Okouzi',
        'Mfon Victor Edet',
        'Okon Unyime Mkpong',
        'Onuorha Luemer Nnah',
    ];

    /**
     * Delete the listed voters and their register entries. Each name must match
     * exactly one voter (word order and "Dr." ignored) and none may have a
     * participation record; otherwise nothing is deleted. A database with no
     * voters at all (a fresh install) is left alone.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $voters = DB::table('users')->where('role', 'voter')->get(['id', 'first_name', 'last_name', 'email']);
            if ($voters->isEmpty()) {
                return;
            }

            $userIds = [];
            $problems = [];
            foreach (self::MEMBER_NAMES as $name) {
                $matches = $voters->filter(fn (object $voter): bool => $this->nameKey($voter->first_name.' '.$voter->last_name) === $this->nameKey($name));

                if ($matches->count() !== 1) {
                    $problems[] = "{$name}: {$matches->count()} matching voters";

                    continue;
                }

                $userIds[] = $matches->first()->id;
            }

            if ($problems !== []) {
                throw new RuntimeException('Refusing to delete members: '.implode('; ', $problems).'.');
            }

            if (DB::table('participations')->whereIn('user_id', $userIds)->exists()) {
                throw new RuntimeException('Refusing to delete members: at least one has a participation record.');
            }

            $emails = $voters->whereIn('id', $userIds)->pluck('email')->map(fn (string $email): string => Str::lower($email))->all();

            DB::table('password_reset_tokens')->whereIn(DB::raw('LOWER(email)'), $emails)->delete();
            DB::table('test_user_temp_table')->whereIn(DB::raw('LOWER(email)'), $emails)->delete();
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
            DB::table('elector_entries')->whereIn('user_id', $userIds)->delete();

            foreach ($userIds as $userId) {
                DB::table('audit_events')->insert([
                    'id' => (string) Str::uuid(),
                    'actor_id' => null,
                    'action' => 'member.deleted',
                    'context' => json_encode(['member_user_id' => $userId, 'reason' => 'No valid email; removed at the association\'s request.']),
                    'created_at' => now(),
                ]);
            }

            DB::table('users')->whereIn('id', $userIds)->delete();
        });
    }

    /**
     * Deleted members are not recreated.
     */
    public function down(): void
    {
        //
    }

    /**
     * Lower-case words of a name, sorted, without a leading title.
     */
    private function nameKey(string $name): string
    {
        $words = collect(preg_split('/\s+/', Str::lower(trim($name))))
            ->map(fn (string $word): string => trim($word, ".,"))
            ->reject(fn (string $word): bool => $word === '' || $word === 'dr')
            ->sort()
            ->values();

        return $words->implode(' ');
    }
};
