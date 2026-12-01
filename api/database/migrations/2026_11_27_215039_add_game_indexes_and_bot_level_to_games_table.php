<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the fields and indexes introduced by Phase 3 without editing the
     * original Lab 05 migration.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table): void {
            $table->string('bot_level', 32)->nullable()->after('type');

            $table->index('player1_id');
            $table->index('player2_id');
            $table->index('ended_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('games', function (Blueprint $table): void {
            $table->dropIndex(['player1_id']);
            $table->dropIndex(['player2_id']);
            $table->dropIndex(['ended_at']);
            $table->dropColumn('bot_level');
        });
    }
};
