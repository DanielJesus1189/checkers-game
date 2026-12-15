<?php

use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('returns 401 for anonymous accessing admin settings', function () {
    $this->getJson('/api/admin/settings')->assertUnauthorized();
    $this->putJson('/api/admin/settings', [])->assertUnauthorized();
});

it('returns 403 for player accessing admin settings', function () {
    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/admin/settings')->assertForbidden();
    $this->putJson('/api/admin/settings', [])->assertForbidden();
});

it('allows admin to get and update settings', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    $this->getJson('/api/admin/settings')->assertOk();
    $this->putJson('/api/admin/settings', ['exchange_rate' => 15, 'fee_percent' => 12])->assertOk();
    $this->getJson('/api/settings/public')
        ->assertOk()
        ->assertJsonPath('data.exchange_rate', 15)
        ->assertJsonPath('data.fee_percent', 12);

    $this->putJson('/api/admin/settings', ['fee_percent' => 100])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fee_percent');
});

it('does not overwrite administrator settings when the settings seeder is rerun', function () {
    app(SettingsService::class)->put('exchange_rate', '20', 'integer');
    app(SettingsService::class)->put('fee_percent', '15', 'integer');

    $this->seed(SettingsSeeder::class);

    expect(app(SettingsService::class)->exchangeRate())->toBe(20)
        ->and(app(SettingsService::class)->feePercent())->toBe(15);
});
