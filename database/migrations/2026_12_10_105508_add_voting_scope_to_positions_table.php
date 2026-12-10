<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive: every existing position becomes a general position, which is how
     * ballots behaved before this change. Only 'house_officers_only' positions
     * are hidden from Members.
     */
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->string('voting_scope')->default('general')->after('included');
        });
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('voting_scope');
        });
    }
};
