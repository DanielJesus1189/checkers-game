<?php

use App\Models\Game;
use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentMatch;
use App\Models\TournamentPlayer;
use App\Models\User;
use App\Services\TournamentBracketService;
use App\Services\WalletService;
use App\TournamentMatchStatus;
use App\TournamentStatus;
use App\TransactionType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
    app(WalletService::class)->credit($user, $amount, TransactionType::Deposit);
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

    $this->postJson('/api/tournaments/'.$tournament->id.'/join')->assertOk();

    expect(app(WalletService::class)->balanceFor($user))->toBe(90)
        ->and($user->transactions()->where('type', TransactionType::TournamentEntry)->count())->toBe(2)
        ->and($user->transactions()->where('type', TransactionType::TournamentRefund)->count())->toBe(1);

    $this->deleteJson('/api/tournaments/'.$tournament->id.'/join')->assertOk();

    expect(app(WalletService::class)->balanceFor($user))->toBe(100)
        ->and($user->transactions()->where('type', TransactionType::TournamentRefund)->count())->toBe(2);
});

it('refunds the actual entry amount across leave, rejoin and cancellation', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    fundTournamentUser($user, 100);
    $tournament = Tournament::factory()->create([
        'entry_fee' => 10,
        'max_players' => 4,
        'status' => TournamentStatus::Open,
    ]);

    Sanctum::actingAs($user);
    $this->postJson('/api/tournaments/'.$tournament->id.'/join')->assertOk();
    Sanctum::actingAs($admin);
    $this->putJson('/api/admin/tournaments/'.$tournament->id, ['entry_fee' => 20])->assertOk();
    Sanctum::actingAs($user);
    $this->deleteJson('/api/tournaments/'.$tournament->id.'/join')->assertOk();

    expect(app(WalletService::class)->balanceFor($user))->toBe(100)
        ->and($tournament->fresh()->pool)->toBe(0);

    $this->postJson('/api/tournaments/'.$tournament->id.'/join')->assertOk();
    Sanctum::actingAs($admin);
    $this->postJson('/api/admin/tournaments/'.$tournament->id.'/cancel')->assertOk();

    $refundAmounts = $user->transactions()
        ->where('type', TransactionType::TournamentRefund)
        ->orderBy('id')
        ->pluck('amount')
        ->all();

    expect(app(WalletService::class)->balanceFor($user))->toBe(100)
        ->and($tournament->fresh()->pool)->toBe(0)
        ->and($refundAmounts)->toBe([10, 20]);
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
    foreach (User::factory()->count(4)->create() as $player) {
        fundTournamentUser($player);
        Sanctum::actingAs($player);
        $this->postJson('/api/tournaments/'.$open->id.'/join')->assertOk();
    }

    Sanctum::actingAs($admin);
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

it('returns rich ready matches and tournament metadata to the internal coordinator', function () {
    config()->set('checkers.service_token', 'tournament-service-token');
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

    $response = $this->withHeader('X-Service-Token', 'tournament-service-token')
        ->getJson('/api/internal/tournaments/'.$tournament->id.'/next-matches')
        ->assertOk()
        ->assertJsonPath('data.tournament.id', $tournament->id)
        ->assertJsonPath('data.tournament.status', 'in_progress')
        ->assertJsonCount(4, 'data.players')
        ->assertJsonCount(2, 'data.matches');

    expect($response->json('data.matches.0.player1'))->toHaveKeys(['id', 'nickname', 'rank', 'seed'])
        ->and($response->json('data.matches.0.status'))->toBe('ready')
        ->and($response->json('data.matches.0.checkin_deadline_at'))->toBeNull();
});

it('applies a walkover atomically and idempotently with bracket settlement', function () {
    config()->set('checkers.service_token', 'tournament-service-token');
    $admin = User::factory()->admin()->create();
    $players = User::factory()->count(4)->create();
    $tournament = Tournament::factory()->create([
        'entry_fee' => 0,
        'max_players' => 4,
        'pool' => 100,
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
    $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('round', 1)->firstOrFail();
    $winner = $match->player2;
    $endpoint = '/api/internal/tournaments/'.$tournament->id.'/matches/'.$match->id.'/walkover';

    $this->withHeader('X-Service-Token', 'tournament-service-token')
        ->postJson($endpoint, ['winner_id' => $winner->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.winner_id', $winner->id)
        ->assertJsonPath('data.tournament.status', 'in_progress')
        ->assertJsonPath('data.settlement.tournament.result', 'eliminated')
        ->assertJsonPath('data.settlement.tournament_prizes.0.amount', 30);

    $this->postJson($endpoint, ['winner_id' => $winner->id])
        ->assertOk()
        ->assertJsonPath('data.winner_id', $winner->id);

    expect($winner->transactions()->where('type', TransactionType::TournamentPrize)->count())->toBe(1)
        ->and(app(WalletService::class)->balanceFor($winner))->toBe(30)
        ->and($match->fresh()->status)->toBe(TournamentMatchStatus::Finished);
});

it('provides a service-token protected event feed for tournament start and cancellation', function () {
    config()->set('checkers.service_token', 'tournament-service-token');
    $admin = User::factory()->admin()->create();
    $players = User::factory()->count(4)->create();
    $startedTournament = Tournament::factory()->create(['entry_fee' => 0, 'max_players' => 4]);

    foreach ($players as $index => $player) {
        TournamentPlayer::create([
            'tournament_id' => $startedTournament->id,
            'user_id' => $player->id,
            'seed' => $index + 1,
        ]);
    }

    Sanctum::actingAs($admin);
    $this->postJson('/api/admin/tournaments/'.$startedTournament->id.'/start')->assertOk();
    $cancelledTournament = Tournament::factory()->create(['entry_fee' => 0, 'max_players' => 4]);
    $this->postJson('/api/admin/tournaments/'.$cancelledTournament->id.'/cancel')->assertOk();

    $this->getJson('/api/internal/tournament-events?after_id=0')
        ->assertUnauthorized();

    $events = $this->withHeader('X-Service-Token', 'tournament-service-token')
        ->getJson('/api/internal/tournament-events?after_id=0')
        ->assertOk()
        ->assertJsonFragment(['tournament_id' => $startedTournament->id, 'type' => 'started'])
        ->assertJsonFragment(['tournament_id' => $cancelledTournament->id, 'type' => 'cancelled']);

    expect($events->json('data'))->toHaveCount(2)
        ->and(TournamentEvent::query()->count())->toBe(2);
});

it('includes authoritative tournament result data in game finish settlement', function () {
    config()->set('checkers.service_token', 'tournament-service-token');
    $admin = User::factory()->admin()->create();
    $players = User::factory()->count(4)->create(['rank' => 1000]);
    $tournament = Tournament::factory()->create([
        'entry_fee' => 0,
        'max_players' => 4,
        'pool' => 100,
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
    $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('round', 1)->firstOrFail();
    $player1 = $match->player1;
    $player2 = $match->player2;
    $uuid = (string) Str::uuid();
    $internal = $this->withHeader('X-Service-Token', 'tournament-service-token');

    $internal->postJson('/api/internal/games', [
        'uuid' => $uuid,
        'type' => 'T',
        'player1_id' => $player1->id,
        'player2_id' => $player2->id,
        'is_public' => true,
    ])->assertCreated();

    $internal->postJson('/api/internal/tournaments/'.$tournament->id.'/matches/'.$match->id.'/game', [
        'game_uuid' => $uuid,
    ])->assertOk();

    $finishPayload = [
        'winner_id' => $player1->id,
        'end_reason' => 'captured',
        'moves' => [['from' => 1, 'to' => 5]],
        'player1_moves' => 1,
        'player2_moves' => 0,
        'ended_at' => now()->addMinute()->toIso8601String(),
    ];

    $internal->postJson('/api/internal/games/'.$uuid.'/finish', $finishPayload)
        ->assertOk()
        ->assertJsonPath('settlement.tournament.tournament_id', $tournament->id)
        ->assertJsonPath('settlement.tournament.match_id', $match->id)
        ->assertJsonPath('settlement.tournament.status', 'in_progress')
        ->assertJsonPath('settlement.tournament.result', 'advanced')
        ->assertJsonPath('settlement.tournament_prizes.0.amount', 30)
        ->assertJsonPath('settlement.balances.0.user_id', $player1->id);

    $internal->postJson('/api/internal/games/'.$uuid.'/finish', $finishPayload)
        ->assertOk()
        ->assertJsonPath('settlement.tournament.result', 'advanced')
        ->assertJsonPath('settlement.tournament_prizes.0.amount', 30);

    expect($player1->transactions()->where('type', TransactionType::TournamentPrize)->count())->toBe(1);
});

it('uses a new game for tournament rematches and reconstructs the original draw result', function () {
    config()->set('checkers.service_token', 'tournament-service-token');
    $admin = User::factory()->admin()->create();
    $players = User::factory()->count(4)->create(['rank' => 1000]);
    $tournament = Tournament::factory()->create([
        'entry_fee' => 0,
        'max_players' => 4,
        'pool' => 100,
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
    $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('round', 1)->firstOrFail();
    $internal = $this->withHeader('X-Service-Token', 'tournament-service-token');
    $firstUuid = (string) Str::uuid();
    $firstPlayer1Id = $match->player1_id;
    $firstPlayer2Id = $match->player2_id;

    $internal->postJson('/api/internal/games', [
        'uuid' => $firstUuid,
        'type' => 'T',
        'player1_id' => $firstPlayer1Id,
        'player2_id' => $firstPlayer2Id,
        'is_public' => true,
    ])->assertCreated();
    $internal->postJson('/api/internal/tournaments/'.$tournament->id.'/matches/'.$match->id.'/game', [
        'game_uuid' => $firstUuid,
    ])->assertOk();

    $drawPayload = [
        'winner_id' => null,
        'end_reason' => 'draw_agreed',
        'moves' => [['from' => 1, 'to' => 5]],
        'player1_moves' => 1,
        'player2_moves' => 1,
        'ended_at' => now()->addMinute()->toIso8601String(),
    ];
    $internal->postJson('/api/internal/games/'.$firstUuid.'/finish', $drawPayload)
        ->assertOk()
        ->assertJsonPath('settlement.tournament.result', 'rematch');

    $internal->getJson('/api/internal/tournaments/'.$tournament->id.'/next-matches')
        ->assertOk()
        ->assertJsonPath('data.matches.0.status', 'ready')
        ->assertJsonPath('data.matches.0.game_uuid', null);
    $this->getJson('/api/tournaments/'.$tournament->id)
        ->assertOk()
        ->assertJsonPath('data.bracket.0.matches.0.game_uuid', null);

    $match->refresh();
    $secondUuid = (string) Str::uuid();
    $internal->postJson('/api/internal/games', [
        'uuid' => $secondUuid,
        'type' => 'T',
        'player1_id' => $match->player1_id,
        'player2_id' => $match->player2_id,
        'is_public' => true,
    ])->assertCreated();
    $internal->postJson('/api/internal/tournaments/'.$tournament->id.'/matches/'.$match->id.'/game', [
        'game_uuid' => $secondUuid,
    ])->assertOk();

    $internal->getJson('/api/internal/tournaments/'.$tournament->id.'/next-matches')
        ->assertOk()
        ->assertJsonPath('data.matches.0.game_uuid', $secondUuid);
    $this->getJson('/api/tournaments/'.$tournament->id)
        ->assertOk()
        ->assertJsonPath('data.bracket.0.matches.0.game_uuid', $secondUuid);

    $secondWinnerId = $match->fresh()->player1_id;
    $internal->postJson('/api/internal/games/'.$secondUuid.'/finish', [
        'winner_id' => $secondWinnerId,
        'end_reason' => 'captured',
        'moves' => [['from' => 1, 'to' => 5]],
        'player1_moves' => 1,
        'player2_moves' => 0,
        'ended_at' => now()->addMinute()->toIso8601String(),
    ])->assertOk();

    $this->getJson('/api/tournaments/'.$tournament->id)
        ->assertOk()
        ->assertJsonPath('data.bracket.0.matches.0.game_uuid', $secondUuid);
    $internal->postJson('/api/internal/games/'.$firstUuid.'/finish', $drawPayload)
        ->assertOk()
        ->assertJsonPath('settlement.tournament.result', 'rematch');

    expect(Game::query()->where('tournament_match_id', $match->id)->count())->toBe(2);
});
