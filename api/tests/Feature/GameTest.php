<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('requires authentication to list games', function () {
    $this->getJson('/api/games')->assertUnauthorized();
});

it('lists checkers games with players and enums', function () {
    $player1 = User::factory()->create();
    $player2 = User::factory()->create();

    $game = Game::factory()->create([
        'player1_id' => $player1->id,
        'player2_id' => $player2->id,
        'winner_id' => $player1->id,
        'type' => 'R',
        'status' => 'E',
        'end_reason' => 'captured',
    ]);

    Sanctum::actingAs($player1);

    $response = $this->getJson('/api/games')->assertOk()->assertJsonCount(1, 'data');

    $response
        ->assertJsonPath('data.0.uuid', $game->uuid)
        ->assertJsonPath('data.0.type', 'R')
        ->assertJsonPath('data.0.status', 'E')
        ->assertJsonPath('data.0.player1.id', $player1->id)
        ->assertJsonPath('data.0.player2.id', $player2->id)
        ->assertJsonPath('data.0.winner.id', $player1->id);
});

it('shows a single game to an authenticated user', function () {
    $game = Game::factory()->create(['type' => 'C', 'status' => 'PL']);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/games/{$game->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $game->id)
        ->assertJsonPath('data.uuid', $game->uuid);
});
