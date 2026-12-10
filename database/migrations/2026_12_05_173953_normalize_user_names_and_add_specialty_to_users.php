<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('users')->orderBy('id')->chunkById(100, function ($users): void {
            foreach ($users as $user) {
                $firstName = trim((string) preg_replace('/^\s*Dr\.?\s*/i', '', (string) $user->first_name));
                $lastName = trim((string) ($user->last_name ?? ''));

                if ($lastName === '') {
                    $lastSpace = strrpos($firstName, ' ');
                    if ($lastSpace === false) {
                        throw new \RuntimeException("A last name could not be inferred for user ID {$user->id}.");
                    }

                    $lastName = trim(substr($firstName, $lastSpace + 1));
                    $firstName = trim(substr($firstName, 0, $lastSpace));
                }

                if ($firstName === '' || $lastName === '') {
                    throw new \RuntimeException("A complete name could not be inferred for user ID {$user->id}.");
                }

                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['first_name' => $firstName, 'last_name' => $lastName]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('last_name')->nullable(false)->after('first_name')->change();
            $table->string('specialty')->nullable()->after('last_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('specialty');
            $table->string('last_name')->nullable()->change();
        });
    }
};
