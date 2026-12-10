<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Voter category. Null for unresolved records; only the server sets it.
     * The enum column becomes a CHECK constraint on PostgreSQL and SQLite and
     * a native ENUM on MySQL.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('member_type', ['member', 'house_officer'])->nullable()->after('role');
            $table->index('member_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['member_type']);
            $table->dropColumn('member_type');
        });
    }
};
