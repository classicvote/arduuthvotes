<?php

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
        Schema::table('elections', function (Blueprint $table): void {
            $table->timestampTz('opens_at')->nullable()->change();
            $table->timestampTz('closes_at')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('elections')->whereNull('opens_at')->orWhereNull('closes_at')->exists()) {
            throw new LogicException('Election schedules must be restored before this migration can be rolled back.');
        }

        Schema::table('elections', function (Blueprint $table): void {
            $table->timestampTz('opens_at')->nullable(false)->change();
            $table->timestampTz('closes_at')->nullable(false)->change();
        });
    }
};
