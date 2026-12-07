<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('member_id')->nullable()->unique();
            $table->string('role')->default('voter');
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('temporary_password_expires_at')->nullable();
            $table->string('recognition_cookie_hash')->nullable();
        });

        Schema::create('elections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->unsignedInteger('year');
            $table->timestampTz('opens_at');
            $table->timestampTz('closes_at');
            $table->string('timezone')->default('Africa/Lagos');
            $table->string('ballot_version');
            $table->string('lifecycle')->default('draft');
            $table->boolean('suspended')->default(false);
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('elector_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('election_id');
            $table->foreignId('user_id');
            $table->string('member_id');
            $table->boolean('eligible');
            $table->timestampsTz();
            $table->unique(['election_id', 'member_id']);
            $table->unique(['election_id', 'user_id']);
            $table->foreign(['election_id'])->references('id')->on('elections')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('election_id');
            $table->string('name');
            $table->unsignedInteger('display_order');
            $table->timestampsTz();
            $table->unique(['election_id', 'display_order']);
            $table->foreign('election_id')->references('id')->on('elections')->restrictOnDelete();
        });

        Schema::create('candidates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('position_id');
            $table->string('name');
            $table->string('specialty')->nullable();
            $table->unsignedInteger('display_order');
            $table->boolean('verified')->default(false);
            $table->timestampsTz();
            $table->unique(['position_id', 'display_order']);
            $table->foreign('position_id')->references('id')->on('positions')->restrictOnDelete();
        });

        Schema::create('participations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('election_id');
            $table->foreignId('user_id');
            $table->string('acknowledgement')->unique();
            $table->string('status')->default('pending');
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();
            $table->unique(['election_id', 'user_id']);
            $table->foreign('election_id')->references('id')->on('elections')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('ballot_envelopes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('election_id');
            $table->string('ballot_version');
            $table->text('ciphertext');
            $table->unsignedInteger('key_version');
            $table->timestampTz('created_at');
            $table->unique(['election_id', 'ballot_version', 'id']);
            $table->foreign('election_id')->references('id')->on('elections')->restrictOnDelete();
        });

        Schema::create('result_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('election_id')->unique();
            $table->unsignedInteger('calculation_version');
            $table->unsignedInteger('eligible_count');
            $table->unsignedInteger('ballot_count');
            $table->json('aggregate');
            $table->boolean('integrity_passed');
            $table->timestampTz('published_at');
            $table->timestampsTz();
            $table->foreign('election_id')->references('id')->on('elections')->restrictOnDelete();
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('actor_id')->nullable();
            $table->string('action');
            $table->json('context')->nullable();
            $table->timestampTz('created_at');
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('result_snapshots');
        Schema::dropIfExists('ballot_envelopes');
        Schema::dropIfExists('participations');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('elector_entries');
        Schema::dropIfExists('elections');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['member_id']);
            $table->dropColumn(['member_id', 'role', 'must_change_password', 'temporary_password_expires_at', 'recognition_cookie_hash']);
        });
    }
};
