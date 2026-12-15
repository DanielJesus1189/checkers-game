<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('registers a player and returns a Sanctum token with the user resource', function () {
    $response = $this->postJson('/api/register', [
        'name' => 'Ana Silva',
        'nickname' => 'ana-silva',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.name', 'Ana Silva')
        ->assertJsonPath('user.nickname', 'ana-silva')
        ->assertJsonPath('user.email', 'ana@example.com')
        ->assertJsonPath('user.role', 'U')
        ->assertJsonPath('user.rank', 1000)
        ->assertJsonStructure([
            'token',
            'token_type',
            'user' => ['id', 'name', 'nickname', 'email', 'role', 'rank', 'photo_url', 'created_at'],
        ])
        ->assertJsonMissingPath('user.password')
        ->assertJsonMissingPath('user.blocked');

    $user = User::query()->where('email', 'ana@example.com')->firstOrFail();

    expect($user->role)->toBe(UserRole::Player)
        ->and($user->rank)->toBe(1000)
        ->and($user->blocked)->toBeFalse()
        ->and($user->wallet)->not->toBeNull()
        ->and($user->wallet->balance)->toBe(0);
});

it('does not allow public registration to inject role, rank, or blocked status', function () {
    $this->postJson('/api/register', [
        'name' => 'Ana Silva',
        'nickname' => 'ana-silva',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'A',
        'rank' => 9999,
        'blocked' => true,
    ])->assertCreated();

    $user = User::query()->where('email', 'ana@example.com')->firstOrFail();

    expect($user->role)->toBe(UserRole::Player)
        ->and($user->rank)->toBe(1000)
        ->and($user->blocked)->toBeFalse();
});

it('returns validation errors for invalid registration fields', function (array $invalidValues, string $field) {
    $payload = array_merge([
        'name' => 'Ana Silva',
        'nickname' => 'ana-silva',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ], $invalidValues);

    $this->postJson('/api/register', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'name is required' => [['name' => null], 'name'],
    'name must be a string' => [['name' => ['Ana']], 'name'],
    'name is limited to 255 characters' => [['name' => str_repeat('a', 256)], 'name'],
    'nickname is required' => [['nickname' => null], 'nickname'],
    'nickname must be a string' => [['nickname' => ['ana']], 'nickname'],
    'nickname is limited to 50 characters' => [['nickname' => str_repeat('a', 51)], 'nickname'],
    'email is required' => [['email' => null], 'email'],
    'email must be valid' => [['email' => 'not-an-email'], 'email'],
    'password is required' => [['password' => null], 'password'],
    'password must be a string' => [['password' => ['password']], 'password'],
    'password must contain at least eight characters' => [['password' => 'short'], 'password'],
    'password confirmation is required' => [['password_confirmation' => null], 'password'],
    'password confirmation must match' => [['password_confirmation' => 'different'], 'password'],
]);

it('rejects duplicate email and nickname values', function () {
    User::factory()->create([
        'email' => 'existing@example.com',
        'nickname' => 'existing-player',
    ]);

    $this->postJson('/api/register', [
        'name' => 'New Player',
        'nickname' => 'existing-player',
        'email' => 'existing@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'nickname']);
});

it('returns 429 after five registration attempts for the same email and IP', function () {
    $payload = [
        'name' => 'Ana Silva',
        'nickname' => 'ana-silva',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ];

    $this->postJson('/api/register', $payload)->assertCreated();

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $this->postJson('/api/register', $payload)->assertUnprocessable();
    }

    $this->postJson('/api/register', $payload)
        ->assertTooManyRequests()
        ->assertJsonStructure(['message', 'errors']);
});
