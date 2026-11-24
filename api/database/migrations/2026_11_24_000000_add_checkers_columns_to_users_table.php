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
            // Public nickname used in the lobby and leaderboard
            $table->string('nickname')->nullable()->unique()->after('name');

            // ROLE - Player or administrator
            // player - Regular user
            // admin - Can manage users, settings and tournaments
            $table->enum('role', ['player', 'admin'])->default('player')->after('email');

            // Blocked users cannot authenticate nor connect to the game server
            $table->boolean('blocked')->default(false)->after('role');

            // Elo-like ranking; casual and bot games do not change it
            $table->integer('rank')->default(1000)->after('blocked');

            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['nickname', 'role', 'blocked', 'rank']);
        });
    }
};
