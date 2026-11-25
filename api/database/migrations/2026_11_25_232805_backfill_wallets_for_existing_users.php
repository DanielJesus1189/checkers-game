<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (DB::table('users')->pluck('id') as $userId) {
            DB::table('wallets')->firstOrCreate(
                ['user_id' => $userId],
                [
                    'balance' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Wallets created by this backfill are indistinguishable from wallets
        // created later; the wallets table is dropped with its migration.
    }
};
