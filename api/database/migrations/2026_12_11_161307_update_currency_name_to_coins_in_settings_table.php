<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'currency_name')->update([
            'value' => 'Coins',
            'type' => 'string',
            'updated_at' => now(),
        ]);

        DB::table('settings')->where('key', 'currency_symbol')->update([
            'value' => 'Coins',
            'type' => 'string',
            'updated_at' => now(),
        ]);

        Cache::forget('checkers.settings');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'currency_name')->update([
            'value' => 'Dama Coins',
            'type' => 'string',
            'updated_at' => now(),
        ]);

        DB::table('settings')->where('key', 'currency_symbol')->update([
            'value' => 'DC',
            'type' => 'string',
            'updated_at' => now(),
        ]);

        Cache::forget('checkers.settings');
    }
};
