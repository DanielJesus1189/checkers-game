<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('uploads a user photo and rejects non-images', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->post('/api/files/userphoto', [
        'photo' => UploadedFile::fake()->createWithContent(
            'avatar.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='),
        )->mimeType('image/png'),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJson(fn ($json) => $json->where('photo_url', fn ($value) => str_starts_with($value, '/storage/photos/'))->etc());

    $this->post('/api/files/userphoto', [
        'photo' => UploadedFile::fake()->create('avatar.txt', 10, 'text/plain'),
    ], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('requires authentication to upload a user photo', function () {
    Storage::fake('public');

    $this->post('/api/files/userphoto', [
        'photo' => UploadedFile::fake()->createWithContent(
            'avatar.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='),
        )->mimeType('image/png'),
    ], ['Accept' => 'application/json'])->assertUnauthorized();
});

it('allows self and admin photo updates but forbids another player', function () {
    Storage::fake('public');
    Storage::disk('public')->put('photos/old.png', 'old');

    $self = User::factory()->create(['photo_url' => 'old.png']);
    $other = User::factory()->create();

    Sanctum::actingAs($self);
    $this->patchJson("/api/users/{$other->id}/photo-url", ['photo_url' => '/storage/photos/new.png'])
        ->assertForbidden();

    $this->patchJson("/api/users/{$self->id}/photo-url", ['photo_url' => '/storage/photos/new.png'])
        ->assertOk()
        ->assertJsonPath('data.photo_url', 'new.png');
    Storage::disk('public')->assertMissing('photos/old.png');

    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($admin);
    $this->patchJson("/api/users/{$other->id}/photo-url", ['photo_url' => '/storage/photos/admin.png'])
        ->assertOk();
});

it('clears photo_url and blocks blocked users', function () {
    Storage::fake('public');
    Storage::disk('public')->put('photos/old.png', 'old');

    $user = User::factory()->create(['photo_url' => 'old.png']);
    Sanctum::actingAs($user);
    $this->patchJson("/api/users/{$user->id}/photo-url", ['photo_url' => null])
        ->assertOk()
        ->assertJsonPath('data.photo_url', null);
    Storage::disk('public')->assertMissing('photos/old.png');

    $blocked = User::factory()->blocked()->create();
    Sanctum::actingAs($blocked);
    $this->patchJson("/api/users/{$blocked->id}/photo-url", ['photo_url' => null])
        ->assertForbidden();
});

it('returns the authenticated user from me', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/users/me')
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'name', 'nickname', 'email', 'photo_url', 'role']])
        ->assertJsonPath('data.role', $user->role->value);
});

it('gamesQuery includes both player positions and excludes unrelated games', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $asPlayer1 = Game::factory()->create(['player1_id' => $user->id, 'player2_id' => $other->id]);
    $asPlayer2 = Game::factory()->create(['player1_id' => $other->id, 'player2_id' => $user->id]);
    $unrelated = Game::factory()->create();

    $ids = $user->gamesQuery()->pluck('id');

    expect($ids)->toContain($asPlayer1->id)
        ->and($ids)->toContain($asPlayer2->id)
        ->and($ids)->not->toContain($unrelated->id);
});
