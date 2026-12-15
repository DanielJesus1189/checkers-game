<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;

final class SettingsSeeder extends Seeder
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $defaults = [
            'currency_name' => ['checkers.currency.name', 'string'],
            'currency_symbol' => ['checkers.currency.symbol', 'string'],
            'exchange_rate' => ['checkers.currency.exchange_rate', 'integer'],
            'fee_percent' => ['checkers.fee_percent', 'integer'],
            'rank_initial' => ['checkers.rank.initial', 'integer'],
            'rank_k' => ['checkers.rank.k', 'integer'],
            'ranked_entry_fee' => ['checkers.ranked.entry_fee', 'integer'],
        ];

        foreach ($defaults as $key => [$configKey, $type]) {
            if (! Setting::query()->where('key', $key)->exists()) {
                $this->settings->put($key, (string) config($configKey), $type);
            }
        }
    }
}
