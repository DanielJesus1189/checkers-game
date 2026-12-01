<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('updates the authenticated user name, nickname, and photo_url', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->putJson('/api/users/me', [
        'name' => 'Ana Costa',
        'nickname' => 'ana-costa',
        'photo_url' => 'https://example.test/photo_urls/ana.png',
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Ana Costa')
        ->assertJsonPath('data.nickname', 'ana-costa')
        ->assertJsonPath('data.photo_url', 'https://example.test/photo_urls/ana.png');

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Ana Costa',
        'nickname' => 'ana-costa',
        'photo_url' => 'https://example.test/photo_urls/ana.png',
    ]);
});

it('allows a player to clear their photo_url', function () {
    $user = User::factory()->create(['photo_url' => 'old-photo_url.png']);
    Sanctum::actingAs($user);

    $this->putJson('/api/users/me', ['photo_url' => null])
        ->assertOk()
        ->assertJsonPath('data.photo_url', null);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'photo_url' => null,
    ]);
});

it('changes the password when the current password is correct', function () {
    $user = User::factory()->create(['password' => 'old-password']);
    Sanctum::actingAs($user);

    $this->putJson('/api/users/me', [
        'current_password' => 'old-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
});

it('returns 422 when a password change omits the current password', function () {
    $user = User::factory()->create(['password' => 'old-password']);
    Sanctum::actingAs($user);

    $this->putJson('/api/users/me', [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

it('returns 422 when a password change has an incorrect current password', function () {
    $user = User::factory()->create(['password' => 'old-password']);
    Sanctum::actingAs($user);

    $this->putJson('/api/users/me', [
        'current_password' => 'incorrect-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

it('ignores role, blocked, and rank fields in profile updates', function () {
    $user = User::factory()->create([
        'role' => UserRole::Player->value,
        'blocked' => false,
        'rank' => 1000,
    ]);
    Sanctum::actingAs($user);

    $this->putJson('/api/users/me', [
        'name' => 'Ana Costa',
        'role' => UserRole::Admin->value,
        'blocked' => true,
        'rank' => 9999,
    ])->assertOk();

    $user->refresh();

    expect($user->role)->toBe(UserRole::Player)
        ->and($user->blocked)->toBeFalse()
        ->and($user->rank)->toBe(1000)
        ->and($user->name)->toBe('Ana Costa');
});

it('returns 401 when an anonymous user tries to update a profile', function () {
    $this->putJson('/api/users/me', ['name' => 'Ana'])->assertUnauthorized();
});
