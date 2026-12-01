<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('checkers.service_token', 'test-service-token');
});

it('rejects internal requests without a service token', function (string $method, string $uri) {
    $this->json($method, $uri, [])->assertUnauthorized()->assertJsonStructure(['message', 'errors']);
})->with([
    ['GET', '/api/internal/auth/verify'],
    ['POST', '/api/internal/games'],
]);

it('rejects an incorrect service token', function () {
    $this->withHeader('X-Service-Token', 'wrong-token')
        ->postJson('/api/internal/games', [])
        ->assertUnauthorized()
        ->assertJsonStructure(['message', 'errors']);
});

it('does not allow a player token to replace the service token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('websocket')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/internal/games', [])
        ->assertUnauthorized()
        ->assertJsonStructure(['message', 'errors']);
});

it('resolves the player identity for the websocket join event', function () {
    $user = User::factory()->create([
        'nickname' => 'joiner',
        'rank' => 1234,
    ]);
    $token = $user->createToken('websocket')->plainTextToken;

    $this->withHeaders([
        'X-Service-Token' => 'test-service-token',
        'Authorization' => 'Bearer '.$token,
    ])->getJson('/api/internal/auth/verify')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.nickname', 'joiner')
        ->assertJsonPath('data.rank', 1234)
        ->assertJsonPath('data.balance', 0)
        ->assertJsonPath('data.blocked', false)
        ->assertJsonMissingPath('data.email');
});

it('rejects a blocked player during websocket authentication', function () {
    $user = User::factory()->blocked()->create();
    $token = $user->createToken('websocket')->plainTextToken;

    $this->withHeaders([
        'X-Service-Token' => 'test-service-token',
        'Authorization' => 'Bearer '.$token,
    ])->getJson('/api/internal/auth/verify')
        ->assertForbidden()
        ->assertJsonStructure(['message', 'errors']);
});
