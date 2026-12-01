<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('requires authentication to read personal game history', function () {
    $this->getJson('/api/users/me/games')->assertUnauthorized();
});

it('returns the player finished games newest first with viewer specific fields', function () {
    $player = User::factory()->create(['nickname' => 'viewer']);
    $opponent = User::factory()->create(['nickname' => 'rival']);
    $stranger = User::factory()->create();

    $older = Game::factory()->ranked()->wonBy($player)->create([
        'player1_id' => $player->id,
        'player2_id' => $opponent->id,
        'ended_at' => now()->subDays(3),
        'total_time' => 540,
        'prize' => 10,
        'player1_rank_before' => 1000,
        'player1_rank_after' => 1016,
        'player2_rank_before' => 1000,
        'player2_rank_after' => 984,
    ]);

    $newer = Game::factory()->casual()->draw()->create([
        'player1_id' => $opponent->id,
        'player2_id' => $player->id,
        'ended_at' => now()->subDay(),
    ]);

    Game::factory()->ranked()->finished()->create([
        'player1_id' => $stranger->id,
        'player2_id' => $opponent->id,
        'ended_at' => now(),
    ]);

    Sanctum::actingAs($player);

    $this->getJson('/api/users/me/games')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.uuid', $newer->uuid)
        ->assertJsonPath('data.0.your_result', 'draw')
        ->assertJsonPath('data.0.opponent.nickname', 'rival')
        ->assertJsonPath('data.1.uuid', $older->uuid)
        ->assertJsonPath('data.1.your_result', 'won')
        ->assertJsonPath('data.1.your_rank_change', 16)
        ->assertJsonPath('data.1.your_prize', 10)
        ->assertJsonPath('data.1.duration_seconds', 540)
        ->assertJsonMissingPath('data.1.opponent.email');
});

it('filters personal history by type, result, opponent and date', function () {
    $player = User::factory()->create();
    $rival = User::factory()->create(['nickname' => 'rival']);
    $other = User::factory()->create(['nickname' => 'other']);

    $won = Game::factory()->ranked()->wonBy($player)->create([
        'player1_id' => $player->id,
        'player2_id' => $rival->id,
        'ended_at' => now()->subDays(2),
    ]);

    Game::factory()->ranked()->wonBy($rival)->create([
        'player1_id' => $player->id,
        'player2_id' => $rival->id,
        'ended_at' => now()->subDays(2),
    ]);

    Game::factory()->ranked()->draw()->create([
        'player1_id' => $player->id,
        'player2_id' => $other->id,
        'ended_at' => now()->subDays(2),
    ]);

    Game::factory()->casual()->wonBy($player)->create([
        'player1_id' => $player->id,
        'player2_id' => $rival->id,
        'ended_at' => now()->subDays(2),
    ]);

    Sanctum::actingAs($player);

    $this->getJson('/api/users/me/games?type=R&result=won&opponent=rival')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.uuid', $won->uuid);

    $this->getJson('/api/users/me/games?result=draw')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/users/me/games?result=lost')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/users/me/games?from='.now()->subDay()->toDateString())
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('paginates personal history', function () {
    $player = User::factory()->create();

    foreach (range(1, 4) as $index) {
        Game::factory()->casual()->create([
            'player1_id' => $player->id,
            'ended_at' => now()->subDays($index),
        ]);
    }

    Sanctum::actingAs($player);

    $this->getJson('/api/users/me/games?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 4)
        ->assertJsonPath('meta.per_page', 2);
});
