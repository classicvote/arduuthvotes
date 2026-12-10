<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive changes only: existing positions stay on the ballot, existing
     * elections keep an unfrozen definition until voting opens, and no ballot
     * or participation record is touched.
     */
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->boolean('included')->default(true);
        });

        Schema::table('elections', function (Blueprint $table) {
            $table->string('approval_rule')->nullable();
            $table->timestampTz('approval_rule_confirmed_at')->nullable();
            $table->json('ballot_definition')->nullable();
            $table->timestampTz('ballot_definition_frozen_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('elections', function (Blueprint $table) {
            $table->dropColumn(['approval_rule', 'approval_rule_confirmed_at', 'ballot_definition', 'ballot_definition_frozen_at']);
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('included');
        });
    }
};
