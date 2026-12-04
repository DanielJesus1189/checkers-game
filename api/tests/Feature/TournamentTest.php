<?php

use App\Models\Game;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentPlayer;
use App\Models\User;
use App\Services\TournamentBracketService;
use App\Services\WalletService;
use App\TournamentMatchStatus;
use App\TournamentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function tournamentPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Open Tournament',
        'entry_fee' => 10,
        'max_players' => 4,
        'prize_scheme' => [
            'semifinal' => 30,
            'champion' => 70,
        ],
        'starts_at' => now()->addDay()->toISOString(),
    ], $overrides);
}

function fundTournamentUser(User $user, int $amount = 100): void
{
    app(WalletService::class)->walletFor($user)->update(['balance' => $amount]);
}

it('lists and shows tournaments publicly', function () {
    $tournament = Tournament::factory()->create(['name' => 'Public Cup']);

    $this->getJson('/api/tournaments')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Public Cup');

    $this->getJson('/api/tournaments/'.$tournament->id)
        ->assertOk()
        ->assertJsonPath('data.name', 'Public Cup')
        ->assertJsonStructure(['data' => ['id', 'name', 'status', 'players', 'bracket']]);
});

it('allows a player to join and leave idempotently', function () {
    $user = User::factory()->create();
    fundTournamentUser($user);

    $tournament = Tournament::factory()->create([
        'entry_fee' => 10,
        'max_players' => 4,
        'status' => TournamentStatus::Open,
    ]);

    Sanctum::actingAs($user);

    $this->postJson('/api/tournaments/'.$tournament->id.'/join')->assertOk();
    $this->postJson('/api/tournaments/'.$tournament->id.'/join')->assertOk();

    expect(TournamentPlayer::query()->where('tournament_id', $tournament->id)->where('user_id', $user->id)->count())->toBe(1)
        ->and(app(WalletService::class)->balanceFor($user))->toBe(90);

    $this->deleteJson('/api/tournaments/'.$tournament->id.'/join')->assertOk();

    expect(TournamentPlayer::query()->where('tournament_id', $tournament->id)->count())->toBe(0)
        ->and(app(WalletService::class)->balanceFor($user))->toBe(100)
        ->and($tournament->fresh()->pool)->toBe(0);
});

it('rejects blocked users, full tournaments and insufficient balance', function () {
    $blocked = User::factory()->blocked()->create();
    $player = User::factory()->create();
    fundTournamentUser($player, 5);

    $blockedTournament = Tournament::factory()->create();
    Sanctum::actingAs($blocked);
    $this->postJson('/api/tournaments/'.$blockedTournament->id.'/join')->assertForbidden();

    Sanctum::actingAs($player);
    $tournament = Tournament::factory()->create(['entry_fee' => 10]);
    $this->postJson('/api/tournaments/'.$tournament->id.'/join')->assertUnprocessable();

    $full = Tournament::factory()->create(['entry_fee' => 0, 'max_players' => 4]);
    foreach (User::factory()->count(4)->create() as $registered) {
        TournamentPlayer::create([
            'tournament_id' => $full->id,
            'user_id' => $registered->id,
            'seed' => 1,
        ]);
    }
    $this->postJson('/api/tournaments/'.$full->id.'/join')->assertUnprocessable();
});

it('allows admins to create, update, start and cancel tournaments', function () {
    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($admin);

    $this->postJson('/api/admin/tournaments', tournamentPayload())
        ->assertCreated()
        ->assertJsonPath('data.status', 'open');

    $tournament = Tournament::query()->latest('id')->firstOrFail();

    $this->putJson('/api/admin/tournaments/'.$tournament->id, [
        'name' => 'Updated Cup',
    ])->assertOk()->assertJsonPath('data.name', 'Updated Cup');

    foreach (User::factory()->count(4)->create() as $index => $player) {
        TournamentPlayer::create([
            'tournament_id' => $tournament->id,
            'user_id' => $player->id,
            'seed' => $index + 1,
        ]);
    }

    $this->postJson('/api/admin/tournaments/'.$tournament->id.'/start')
        ->assertOk()
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonCount(2, 'data.bracket.0.matches');

    $started = Tournament::with('matches')->findOrFail($tournament->id);
    expect($started->matches)->toHaveCount(3)
        ->and($started->matches->every(fn (TournamentMatch $match) => in_array($match->status, [TournamentMatchStatus::Ready, TournamentMatchStatus::Pending], true)))->toBeTrue();

    $open = Tournament::factory()->create();
    foreach (User::factory()->count(4)->create() as $index => $player) {
        TournamentPlayer::create([
            'tournament_id' => $open->id,
            'user_id' => $player->id,
            'seed' => $index + 1,
        ]);
        fundTournamentUser($player);
    }

    $this->postJson('/api/admin/tournaments/'.$open->id.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('builds a 4 player bracket with ready semifinals and advances a winner', function () {
    $admin = User::factory()->admin()->create();
    $players = User::factory()->count(4)->create();

    $tournament = Tournament::factory()->create([
        'entry_fee' => 0,
        'max_players' => 4,
        'prize_scheme' => ['semifinal' => 30, 'champion' => 70],
    ]);

    foreach ($players as $index => $player) {
        TournamentPlayer::create([
            'tournament_id' => $tournament->id,
            'user_id' => $player->id,
            'seed' => $index + 1,
        ]);
    }

    Sanctum::actingAs($admin);
    $this->postJson('/api/admin/tournaments/'.$tournament->id.'/start')->assertOk();

    $firstMatches = TournamentMatch::where('tournament_id', $tournament->id)
        ->where('round', 1)
        ->get();

    expect($firstMatches)->toHaveCount(2)
        ->and($firstMatches->every(fn (TournamentMatch $match) => $match->status === TournamentMatchStatus::Ready))->toBeTrue();

    $match = $firstMatches->first();
    $winner = $match->player1;

    $game = Game::factory()->tournament()->finished()->create([
        'tournament_match_id' => $match->id,
        'player1_id' => $match->player1_id,
        'player2_id' => $match->player2_id,
        'winner_id' => $winner->id,
    ]);

    $settlement = [];
    app(TournamentBracketService::class)->recordResult($game, $settlement);

    expect($match->fresh()->status)->toBe(TournamentMatchStatus::Finished)
        ->and($match->fresh()->winner_id)->toBe($winner->id);
});

it('decides a tournament draw by rank after two rematches', function () {
    $admin = User::factory()->admin()->create();
    $white = User::factory()->create(['rank' => 1000]);
    $black = User::factory()->create(['rank' => 1000]);

    $tournament = Tournament::factory()->create(['entry_fee' => 0, 'max_players' => 4]);
    $drawPlayers = [$white, $black, ...User::factory()->count(2)->create()];
    foreach ($drawPlayers as $index => $player) {
        TournamentPlayer::create([
            'tournament_id' => $tournament->id,
            'user_id' => $player->id,
            'seed' => $index + 1,
        ]);
    }

    Sanctum::actingAs($admin);
    $this->postJson('/api/admin/tournaments/'.$tournament->id.'/start')->assertOk();

    $match = TournamentMatch::where('tournament_id', $tournament->id)->where('round', 1)->firstOrFail();
    $game = Game::factory()->tournament()->finished()->create([
        'tournament_match_id' => $match->id,
        'player1_id' => $match->player1_id,
        'player2_id' => $match->player2_id,
        'winner_id' => null,
    ]);

    $bracket = app(TournamentBracketService::class);
    $settlement = [];

    $bracket->recordResult($game, $settlement);
    expect($match->fresh()->rematch_count)->toBe(1)
        ->and($match->fresh()->status)->toBe(TournamentMatchStatus::Ready);

    $game->update(['winner_id' => null]);
    $bracket->recordResult($game->fresh(), $settlement);
    expect($match->fresh()->rematch_count)->toBe(2)
        ->and($match->fresh()->status)->toBe(TournamentMatchStatus::Ready);

    $bracket->recordResult($game->fresh(), $settlement);

    expect($match->fresh()->status)->toBe(TournamentMatchStatus::Finished)
        ->and($match->fresh()->winner_id)->toBe($match->player1_id);
});
