<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bowling tournaments: teams of individual bowlers, two games each, ranked by
 * pins. No fixtures — every team bowls at the same time on its own lanes.
 *
 * Squads may now include guests: a name with no roster account. Only roster
 * members can sign in, so a captain still has to be one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            // 'group' (round-robin and finals, e.g. Bola Baling) or 'bowling'.
            $table->string('format', 10)->default('group')->after('slug');
        });

        Schema::table('tournament_teams', function (Blueprint $table) {
            // Free text, as the organisers write it: "1 & 2".
            $table->string('lane', 30)->nullable()->after('name');
        });

        Schema::table('tournament_players', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('guest_name')->nullable()->after('user_id');
        });

        Schema::create('tournament_bowling_games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_player_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('game');
            $table->unsignedSmallInteger('score');
            $table->foreignId('recorded_by_user_id')->constrained('users');
            $table->timestamps();

            $table->unique(['tournament_player_id', 'game']);
        });

        Schema::create('tournament_bowling_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_team_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('game');
            // On the private disk; served only to admins and that team's captain.
            $table->string('path');
            $table->foreignId('uploaded_by_user_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_bowling_proofs');
        Schema::dropIfExists('tournament_bowling_games');

        // user_id stays nullable: making it required again would fail on any
        // guest row, and those rows would have to go first.
        Schema::table('tournament_players', function (Blueprint $table) {
            $table->dropColumn('guest_name');
        });

        Schema::table('tournament_teams', function (Blueprint $table) {
            $table->dropColumn('lane');
        });

        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn('format');
        });
    }
};
