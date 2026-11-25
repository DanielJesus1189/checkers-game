<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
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
        ->assertJsonPath('user.role', 'player')
        ->assertJsonStructure([
            'token',
            'token_type',
            'user' => ['id', 'name', 'nickname', 'email', 'role', 'rank', 'avatar', 'created_at'],
        ]);

    expect($user->tokens()->count())->toBe(1);
});

it('returns 422 when the login credentials are incorrect', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->postJson('/api/login', [
        'email' => 'ana@example.com',
        'password' => 'wrong-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('returns 403 when a blocked user tries to log in', function () {
    User::factory()->blocked()->create([
        'email' => 'blocked@example.com',
        'password' => 'password',
    ]);

    $this->postJson('/api/login', [
        'email' => 'blocked@example.com',
        'password' => 'password',
    ])
        ->assertForbidden()
        ->assertJsonPath('message', 'This account is blocked.')
        ->assertJsonStructure(['message', 'errors']);
});

it('returns 422 when a soft-deleted user tries to log in', function () {
    $user = User::factory()->create([
        'email' => 'deleted@example.com',
        'password' => 'password',
    ]);
    $user->delete();

    $this->postJson('/api/login', [
        'email' => 'deleted@example.com',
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
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.role', 'player')
        ->assertJsonPath('data.nickname', $user->nickname);
});

it('revokes only the current token on logout and rejects it afterwards', function () {
    $user = User::factory()->create();
    $currentToken = $user->createToken('current')->plainTextToken;
    $otherToken = $user->createToken('other')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$currentToken}")
        ->postJson('/api/logout')
        ->assertOk();

    expect($user->tokens()->count())->toBe(1);

    Auth::forgetGuards();

    $this->withHeader('Authorization', "Bearer {$currentToken}")
        ->getJson('/api/users/me')
        ->assertUnauthorized()
        ->assertJsonStructure(['message', 'errors']);

    $this->withHeader('Authorization', "Bearer {$otherToken}")
        ->getJson('/api/users/me')
        ->assertOk();
});

it('returns 429 after five login attempts for the same email and IP', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/login', [
            'email' => 'limited@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/login', [
        'email' => 'limited@example.com',
        'password' => 'wrong-password',
    ])
        ->assertTooManyRequests()
        ->assertJsonStructure(['message', 'errors']);
});

it('returns 403 and revokes all tokens when a blocked user uses an issued token', function () {
    $user = User::factory()->blocked()->create();
    $currentToken = $user->createToken('current')->plainTextToken;
    $otherToken = $user->createToken('other')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$currentToken}")
        ->getJson('/api/users/me')
        ->assertForbidden()
        ->assertJsonPath('message', 'This account is blocked.')
        ->assertJsonStructure(['message', 'errors']);

    expect($user->tokens()->count())->toBe(0);

    Auth::forgetGuards();

    $this->withHeader('Authorization', "Bearer {$otherToken}")
        ->getJson('/api/users/me')
        ->assertUnauthorized();
});
