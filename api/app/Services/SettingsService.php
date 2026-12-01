<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

final class SettingsService
{
    private const CACHE_KEY = 'checkers.settings';

    private const CACHE_SECONDS = 300;

    /**
     * @var array<string, string>
     */
    private const CONFIG_DEFAULTS = [
        'currency_name' => 'checkers.currency.name',
        'currency_symbol' => 'checkers.currency.symbol',
        'exchange_rate' => 'checkers.currency.exchange_rate',
        'fee_percent' => 'checkers.fee_percent',
        'rank_initial' => 'checkers.rank.initial',
        'rank_k' => 'checkers.rank.k',
        'ranked_entry_fee' => 'checkers.ranked.entry_fee',
        'game_clock_seconds' => 'checkers.game.clock_seconds',
        'reconnect_grace_seconds' => 'checkers.game.reconnect_grace_seconds',
    ];

    /**
     * @return array<string, string>
     */
    private function values(): array
    {
        /** @var array<string, string> $values */
        $values = Cache::remember(
            self::CACHE_KEY,
            self::CACHE_SECONDS,
            fn (): array => Setting::query()->pluck('value', 'key')->all(),
        );

        return $values;
    }

    public function string(string $key, ?string $default = null): string
    {
        $value = $this->values()[$key] ?? $default ?? config(self::CONFIG_DEFAULTS[$key] ?? '');

        return (string) $value;
    }

    public function integer(string $key, ?int $default = null): int
    {
        $value = $this->values()[$key] ?? $default ?? config(self::CONFIG_DEFAULTS[$key] ?? '');

        return is_numeric($value) ? (int) $value : 0;
    }

    public function exchangeRate(): int
    {
        $rate = $this->integer('exchange_rate');

        if ($rate < 1) {
            throw new InvalidArgumentException('The exchange rate setting must be positive.');
        }

        return $rate;
    }

    public function feePercent(): int
    {
        $fee = $this->integer('fee_percent');

        if ($fee < 0 || $fee >= 100) {
            throw new InvalidArgumentException('The fee percent setting must be between 0 and 99.');
        }

        return $fee;
    }

    public function rankInitial(): int
    {
        return $this->integer('rank_initial');
    }

    public function rankK(): int
    {
        $k = $this->integer('rank_k');

        if ($k < 1) {
            throw new InvalidArgumentException('The rank K setting must be positive.');
        }

        return $k;
    }

    public function rankedEntryFee(): int
    {
        return max(0, $this->integer('ranked_entry_fee'));
    }

    public function put(string $key, string $value, string $type = 'string'): void
    {
        Setting::query()->updateOrInsert(
            ['key' => $key],
            [
                'value' => $value,
                'type' => $type,
                'updated_at' => now(),
            ],
        );

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    public function publicSettings(): array
    {
        return [
            'currency' => [
                'name' => $this->string('currency_name'),
                'symbol' => $this->string('currency_symbol'),
            ],
            'exchange_rate' => $this->integer('exchange_rate'),
            'fee_percent' => $this->integer('fee_percent'),
            'rank_initial' => $this->rankInitial(),
            'rank_k' => $this->rankK(),
            'ranked_entry_fee' => $this->rankedEntryFee(),
            'game_clock_seconds' => $this->integer('game_clock_seconds'),
            'reconnect_grace_seconds' => $this->integer('reconnect_grace_seconds'),
        ];
    }
}
