<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('returns 401 for anonymous users resource requests', function (string $method, string $path, array $data) {
    $target = User::factory()->create();
    $path = str_replace('{user}', (string) $target->id, $path);

    $this->json($method, $path, $data)
        ->assertUnauthorized()
        ->assertJsonStructure(['message', 'errors']);
})->with([
    'listing users' => ['GET', '/api/users', []],
    'showing a user' => ['GET', '/api/users/{user}', []],
    'creating a user' => ['POST', '/api/users', []],
    'updating a user' => ['PUT', '/api/users/{user}', []],
    'deleting a user' => ['DELETE', '/api/users/{user}', []],
]);

it('returns 403 when a player uses the admin role middleware', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/users')
        ->assertForbidden()
        ->assertJsonPath('message', 'You do not have permission to access this resource.')
        ->assertJsonStructure(['message', 'errors']);
});

it('allows an administrator through the admin role middleware', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create();
    Sanctum::actingAs($admin);

    $response = $this->getJson('/api/users')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $playerPayload = collect($response->json('data'))->firstWhere('id', $player->id);

    expect($playerPayload['email'])->toBe($player->email)
        ->and($playerPayload)->toHaveKeys(['blocked', 'deleted_at']);
});

it('allows a player to view themselves but forbids viewing another player', function () {
    $player = User::factory()->create();
    $other = User::factory()->create();
    Sanctum::actingAs($player);

    $this->getJson("/api/users/{$player->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $player->id)
        ->assertJsonMissingPath('data.blocked')
        ->assertJsonMissingPath('data.deleted_at');

    $this->getJson("/api/users/{$other->id}")
        ->assertForbidden()
        ->assertJsonStructure(['message', 'errors']);
});

it('allows an administrator to view another user', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create();
    Sanctum::actingAs($admin);

    $this->getJson("/api/users/{$player->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $player->id)
        ->assertJsonPath('data.email', $player->email)
        ->assertJsonPath('data.blocked', false)
        ->assertJsonPath('data.deleted_at', null);
});

it('allows a player to update only themselves through the users resource', function () {
    $player = User::factory()->create();
    $other = User::factory()->create();
    Sanctum::actingAs($player);

    $this->putJson("/api/users/{$player->id}", [
        'name' => 'Updated Player',
        'nickname' => 'updated-player',
    ])->assertOk()->assertJsonPath('data.name', 'Updated Player');

    $this->putJson("/api/users/{$other->id}", [
        'name' => 'Not Allowed',
    ])->assertForbidden();
});

it('allows an administrator to update another user', function () {
    $admin = User::factory()->admin()->create();
    $player = User::factory()->create();
    Sanctum::actingAs($admin);

    $this->putJson("/api/users/{$player->id}", [
        'name' => 'Administrator Update',
        'email' => 'updated@example.com',
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Administrator Update')
        ->assertJsonPath('data.email', 'updated@example.com');
});

it('allows only administrators to create users through the resource endpoint', function () {
    $payload = [
        'name' => 'Created Player',
        'nickname' => 'created-player',
        'email' => 'created@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ];

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/users', $payload)->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson('/api/users', $payload)->assertCreated();

    $created = User::query()->where('email', 'created@example.com')->firstOrFail();

    expect($created->role)->toBe(UserRole::Player)
        ->and($created->rank)->toBe(1000);
});

it('allows only administrators to delete users through the resource endpoint', function () {
    $target = User::factory()->create();

    Sanctum::actingAs(User::factory()->create());
    $this->deleteJson("/api/users/{$target->id}")->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->deleteJson("/api/users/{$target->id}")->assertNoContent();

    $this->assertSoftDeleted($target);
});
