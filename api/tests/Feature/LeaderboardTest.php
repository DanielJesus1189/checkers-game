<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows active players by rank and wins without exposing private fields', function () {
    $top = User::factory()->create(['rank' => 1500, 'nickname' => 'top']);
    $second = User::factory()->create(['rank' => 1300, 'nickname' => 'second']);
    $third = User::factory()->create(['rank' => 1300, 'nickname' => 'third']);

    Game::factory()->ranked()->wonBy($second)->create([
        'player1_id' => $second->id,
        'player2_id' => $top->id,
    ]);
    Game::factory()->ranked()->wonBy($second)->create([
        'player1_id' => $second->id,
        'player2_id' => $top->id,
    ]);

    User::factory()->admin()->create(['rank' => 2000]);
    User::factory()->blocked()->create(['rank' => 1900]);
    User::factory()->create(['rank' => 1800])->delete();

    $response = $this->getJson('/api/leaderboard')->assertOk()->assertJsonCount(3, 'data');

    $response->assertJsonPath('data.0.nickname', 'top')
        ->assertJsonPath('data.0.position', 1)
        ->assertJsonPath('data.1.nickname', 'second')
        ->assertJsonPath('data.1.wins', 2)
        ->assertJsonPath('data.1.position', 2)
        ->assertJsonPath('data.2.nickname', 'third')
        ->assertJsonMissingPath('data.0.email')
        ->assertJsonMissingPath('data.0.balance');
});

it('keeps leaderboard positions stable across pages', function () {
    User::factory()->create(['rank' => 1500]);
    User::factory()->create(['rank' => 1400]);

    $this->getJson('/api/leaderboard?per_page=1&page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.position', 2);
});

it('shows a public player profile with record and leaderboard position', function () {
    $player = User::factory()->create(['nickname' => 'star', 'rank' => 1200, 'photo_url' => 'star.png']);
    $opponent = User::factory()->create(['rank' => 1200]);

    Game::factory()->ranked()->wonBy($player)->create(['player1_id' => $player->id, 'player2_id' => $opponent->id]);
    Game::factory()->ranked()->wonBy($player)->create(['player1_id' => $player->id, 'player2_id' => $opponent->id]);
    Game::factory()->ranked()->draw()->create(['player1_id' => $player->id, 'player2_id' => $opponent->id]);
    Game::factory()->ranked()->wonBy($opponent)->create(['player1_id' => $player->id, 'player2_id' => $opponent->id]);

    $this->getJson("/api/players/{$player->id}")
        ->assertOk()
        ->assertJsonPath('data.nickname', 'star')
        ->assertJsonPath('data.photo_url', 'star.png')
        ->assertJsonPath('data.rank', 1200)
        ->assertJsonPath('data.games_played', 4)
        ->assertJsonPath('data.wins', 2)
        ->assertJsonPath('data.draws', 1)
        ->assertJsonPath('data.losses', 1)
        ->assertJsonPath('data.win_rate', 50)
        ->assertJsonMissingPath('data.email')
        ->assertJsonMissingPath('data.balance');
});

it('does not show profiles for blocked, deleted or admin accounts', function (string $state) {
    $user = match ($state) {
        'blocked' => User::factory()->blocked()->create(),
        'deleted' => tap(User::factory()->create(), fn (User $user) => $user->delete()),
        'admin' => User::factory()->admin()->create(),
    };

    $this->getJson("/api/players/{$user->id}")->assertNotFound();
})->with(['blocked', 'deleted', 'admin']);
