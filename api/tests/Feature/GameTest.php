<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('lists only finished public non-bot games without authentication', function () {
    $player1 = User::factory()->create();
    $player2 = User::factory()->create();

    $visible = Game::factory()->ranked()->finished()->create([
        'player1_id' => $player1->id,
        'player2_id' => $player2->id,
        'winner_id' => $player1->id,
    ]);

    Game::factory()->casual()->create(['is_public' => false]);
    Game::factory()->bot()->create(['is_public' => true]);
    Game::factory()->casual()->playing()->create(['is_public' => true]);

    $response = $this->getJson('/api/games')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.uuid', $visible->uuid)
        ->assertJsonPath('data.0.type', 'R')
        ->assertJsonPath('data.0.status', 'E')
        ->assertJsonPath('data.0.player1.id', $player1->id)
        ->assertJsonPath('data.0.player2.id', $player2->id)
        ->assertJsonPath('data.0.winner.id', $player1->id);

    $response->assertJsonMissingPath('data.0.player1.email')
        ->assertJsonMissingPath('data.0.player2.email')
        ->assertJsonMissingPath('data.0.winner.email');
});

it('lets participants see a private unfinished game but hides it from everyone else', function () {
    $player1 = User::factory()->create();
    $player2 = User::factory()->create();
    $outsider = User::factory()->create();

    $game = Game::factory()->casual()->playing()->create([
        'player1_id' => $player1->id,
        'player2_id' => $player2->id,
        'is_public' => false,
    ]);

    Sanctum::actingAs($player1);
    $this->getJson("/api/games/{$game->id}")
        ->assertOk()
        ->assertJsonPath('data.uuid', $game->uuid);

    Sanctum::actingAs($outsider);
    $this->getJson("/api/games/{$game->id}")->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->getJson("/api/games/{$game->id}")->assertForbidden();
});

it('allows anonymous spectators to read a public finished game with replay moves', function () {
    $game = Game::factory()->ranked()->finished()->create([
        'moves' => [['from' => 1, 'to' => 5]],
    ]);

    $this->getJson("/api/games/{$game->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'E')
        ->assertJsonPath('data.moves.0.from', 1)
        ->assertJsonMissingPath('data.player1.email');
});

it('locks the lab-era game writes for authenticated players', function (string $method, string $uri, array $data = []) {
    $player = User::factory()->create();
    $game = Game::factory()->create([
        'player1_id' => $player->id,
    ]);

    Sanctum::actingAs($player);

    $this->json($method, str_replace('{game}', (string) $game->id, $uri), $data)
        ->assertForbidden()
        ->assertJsonPath('message', 'Os jogos só podem ser escritos pelo servidor de jogo.');

    expect(Game::query()->count())->toBe(1);
})->with([
    'create' => ['POST', '/api/games', ['type' => 'R']],
    'update' => ['PUT', '/api/games/{game}', ['status' => 'E']],
    'patch' => ['PATCH', '/api/games/{game}', ['status' => 'E']],
    'delete' => ['DELETE', '/api/games/{game}', []],
]);
