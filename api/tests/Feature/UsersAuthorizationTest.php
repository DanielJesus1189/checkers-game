<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('returns 401 for anonymous admin user routes', function (string $method, string $path, array $data) {
    $target = User::factory()->create();
    $path = str_replace('{user}', (string) $target->id, $path);

    $this->json($method, $path, $data)
        ->assertUnauthorized()
        ->assertJsonStructure(['message', 'errors']);
})->with([
    'admin listing users' => ['GET', '/api/admin/users', []],
    'admin creating a user' => ['POST', '/api/admin/users', []],
    'admin showing a user' => ['GET', '/api/admin/users/{user}', []],
    'admin deleting a user' => ['DELETE', '/api/admin/users/{user}', []],
]);

it('returns 403 when a player uses the admin user routes', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/admin/users')
        ->assertForbidden()
        ->assertJsonPath('message', 'You do not have permission to access this resource.')
        ->assertJsonStructure(['message', 'errors']);
});

it('allows an administrator to list users via admin endpoint', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create();
    Sanctum::actingAs($admin);

    $response = $this->getJson('/api/admin/users')
        ->assertOk();

    expect($response->json('data'))->toBeArray();
});

it('allows a player to view themselves but forbids viewing another player via users resource', function () {
    $player = User::factory()->create();
    $other = User::factory()->create();
    Sanctum::actingAs($player);

    $this->getJson("/api/users/{$player->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $player->id);

    $this->getJson("/api/users/{$other->id}")
        ->assertForbidden();
});

it('allows only administrators to create users through admin endpoint', function () {
    $payload = [
        'name' => 'Created Player',
        'nickname' => 'created-player',
        'email' => 'created@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ];

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/admin/users', $payload)->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson('/api/admin/users', $payload)->assertCreated();

    $created = User::query()->where('email', 'created@example.com')->firstOrFail();

    expect($created->role)->toBe(UserRole::Player)
        ->and($created->rank)->toBe(1000);
});

it('allows only administrators to delete users through admin endpoint', function () {
    $target = User::factory()->create();

    Sanctum::actingAs(User::factory()->create());
    $this->deleteJson("/api/admin/users/{$target->id}")->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->deleteJson("/api/admin/users/{$target->id}")->assertNoContent();

    $this->assertSoftDeleted($target);
});
