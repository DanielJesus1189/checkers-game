<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('logs in with valid credentials and returns a token', function () {
    $user = User::factory()->create([
        'email' => 'ana@example.com',
        'password' => 'password',
    ]);

    $response = $this->postJson('/api/login', [
        'email' => 'ana@example.com',
        'password' => 'password',
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'name', 'nickname', 'role', 'rank']]);

    expect($user->tokens()->count())->toBe(1);
});

it('rejects invalid credentials', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->postJson('/api/login', [
        'email' => 'ana@example.com',
        'password' => 'wrong-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('rejects blocked users', function () {
    User::factory()->blocked()->create([
        'email' => 'blocked@example.com',
        'password' => 'password',
    ]);

    $this->postJson('/api/login', [
        'email' => 'blocked@example.com',
        'password' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('requires authentication for the current user endpoint', function () {
    $this->getJson('/api/users/me')->assertUnauthorized();
});

it('returns the authenticated user', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/users/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email);
});

it('revokes the token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/logout')
        ->assertOk();

    expect($user->tokens()->count())->toBe(0);
});

it('does not expose another user email in the user list', function () {
    $viewer = User::factory()->create();
    $other = User::factory()->create();
    Sanctum::actingAs($viewer);

    $response = $this->getJson('/api/users')->assertOk();

    $otherPayload = collect($response->json('data'))->firstWhere('id', $other->id);

    expect($otherPayload)->not->toHaveKey('email');
});
