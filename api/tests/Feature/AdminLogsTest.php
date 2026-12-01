<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('returns 401 for anonymous accessing admin logs', function () {
    $this->getJson('/api/admin/logs')->assertUnauthorized();
});

it('returns 403 for player accessing admin logs', function () {
    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/admin/logs')->assertForbidden();
});

it('allows admin to list logs', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    $this->getJson('/api/admin/logs')->assertOk();
});
