<?php

use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('exposes public currency settings', function () {
    $this->getJson('/api/settings/public')
        ->assertOk()
        ->assertJsonPath('data.currency.name', 'Dama Coins')
        ->assertJsonPath('data.currency.symbol', 'DC')
        ->assertJsonPath('data.exchange_rate', 10)
        ->assertJsonPath('data.fee_percent', 10)
        ->assertJsonPath('data.rank_initial', 1000)
        ->assertJsonPath('data.rank_k', 32)
        ->assertJsonPath('data.ranked_entry_fee', 5)
        ->assertJsonStructure([
            'data' => [
                'currency' => ['name', 'symbol'],
                'exchange_rate',
                'fee_percent',
                'rank_initial',
                'rank_k',
                'ranked_entry_fee',
            ],
        ]);
});

it('reads settings from the database and invalidates the cache after a write', function () {
    $settings = app(SettingsService::class);
    $settings->put('exchange_rate', '20', 'integer');

    $this->getJson('/api/settings/public')
        ->assertOk()
        ->assertJsonPath('data.exchange_rate', 20);

    $settings->put('exchange_rate', '25', 'integer');

    $this->getJson('/api/settings/public')
        ->assertOk()
        ->assertJsonPath('data.exchange_rate', 25);
});

it('allows anonymous callers to read public settings', function () {
    $this->getJson('/api/settings/public')->assertOk();
});
