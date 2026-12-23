<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which bowling games captains may key in. Game 2 starts locked so nobody
 * types a game 1 score into the wrong column; admins open it when game 2
 * starts, and can lock game 1 then. Admins can always correct either.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->boolean('bowling_game1_open')->default(true)->after('format');
            $table->boolean('bowling_game2_open')->default(false)->after('bowling_game1_open');
        });
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn(['bowling_game1_open', 'bowling_game2_open']);
        });
    }
};
