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
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('type', 50);
            $table->text('value');
            $table->timestamps();
        });

        $defaults = [
            'currency_name' => ['string', config('checkers.currency.name')],
            'currency_symbol' => ['string', config('checkers.currency.symbol')],
            'exchange_rate' => ['integer', config('checkers.currency.exchange_rate')],
            'fee_percent' => ['integer', config('checkers.fee_percent')],
        ];

        foreach ($defaults as $key => [$type, $value]) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                [
                    'type' => $type,
                    'value' => (string) $value,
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
        Schema::dropIfExists('settings');
    }
};
