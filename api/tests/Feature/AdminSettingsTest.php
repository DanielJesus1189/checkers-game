<?php

use App\Models\User;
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
    $this->putJson('/api/admin/settings', ['exchange_rate' => 15])->assertOk();
    $this->getJson('/api/settings/public')->assertOk()->assertJsonPath('data.exchange_rate', 15);
});
