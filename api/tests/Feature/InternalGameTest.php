<?php

use App\Models\Game;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\WalletService;
use App\TransactionType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('checkers.service_token', 'test-service-token');
    $this->withHeader('X-Service-Token', 'test-service-token');
});

function fundPlayer(User $user, int $amount): void
{
    app(WalletService::class)->credit($user, $amount, TransactionType::Deposit);
}

function rankedPayload(User $player1, User $player2): array
{
    return [
        'uuid' => (string) Str::uuid(),
        'type' => 'R',
        'player1_id' => $player1->id,
        'player2_id' => $player2->id,
        'is_public' => true,
    ];
}

function finishPayload(?User $winner, string $endReason = 'captured'): array
{
    return [
        'winner_id' => $winner?->id,
        'end_reason' => $endReason,
        'moves' => [['from' => 1, 'to' => 5]],
        'player1_moves' => 12,
        'player2_moves' => 11,
        'ended_at' => now()->addMinutes(10)->toIso8601String(),
    ];
}

function gameByUuid(array $payload): Game
{
    return Game::query()->where('uuid', $payload['uuid'])->firstOrFail();
}

it('creates casual and bot games with guest players without moving money', function (string $type, ?int $player2Index) {
    $registered = User::factory()->create();
    fundPlayer($registered, 100);

    $payload = [
        'uuid' => (string) Str::uuid(),
        'type' => $type,
        'player1_id' => $registered->id,
        'player2_id' => $player2Index === null ? null : User::factory()->create()->id,
        'bot_level' => $type === 'B' ? 'medium' : null,
        'is_public' => false,
    ];

    $this->postJson('/api/internal/games', $payload)
        ->assertCreated()
        ->assertJsonPath('data.status', 'PL')
        ->assertJsonPath('data.type', $type);

    expect(gameByUuid($payload)->winner_id)->toBeNull()
        ->and($registered->transactions()->where('type', TransactionType::GameEntry)->count())->toBe(0);
})->with([
    'casual with a guest' => ['C', null],
    'bot with a guest' => ['B', null],
]);

it('charges both players exactly the ranked entry fee with game ledger rows', function () {
    $player1 = User::factory()->create();
    $player2 = User::factory()->create();
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);

    $this->postJson('/api/internal/games', $payload)
        ->assertCreated()
        ->assertJsonPath('data.entry_fee', 5)
        ->assertJsonPath('data.status', 'PL')
        ->assertJsonPath('settlement.balances.0.user_id', $player1->id)
        ->assertJsonPath('settlement.balances.0.balance', 95)
        ->assertJsonPath('settlement.balances.1.user_id', $player2->id)
        ->assertJsonPath('settlement.balances.1.balance', 95);

    expect(app(WalletService::class)->balanceFor($player1))->toBe(95)
        ->and(app(WalletService::class)->balanceFor($player2))->toBe(95)
        ->and($player1->transactions()->where('type', TransactionType::GameEntry)->where('game_id', gameByUuid($payload)->id)->count())->toBe(1)
        ->and($player2->transactions()->where('type', TransactionType::GameEntry)->where('game_id', gameByUuid($payload)->id)->count())->toBe(1);
});

it('charges nobody and names the short player when a ranked game cannot start', function () {
    $player1 = User::factory()->create(['nickname' => 'rich-player']);
    $player2 = User::factory()->create(['nickname' => 'poor-player']);
    fundPlayer($player1, 5);

    $payload = rankedPayload($player1, $player2);

    $this->postJson('/api/internal/games', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('player2_id')
        ->assertJsonPath('errors.player2_id.0', 'Player poor-player does not have enough balance to start a ranked game.');

    expect(Game::query()->where('uuid', $payload['uuid'])->exists())->toBeFalse()
        ->and($player1->transactions()->where('type', TransactionType::GameEntry)->count())->toBe(0)
        ->and(app(WalletService::class)->balanceFor($player1))->toBe(5);
});

it('rejects blocked players before charging any wallet', function () {
    $blocked = User::factory()->blocked()->create();
    $other = User::factory()->create();
    fundPlayer($blocked, 100);
    fundPlayer($other, 100);

    $payload = rankedPayload($blocked, $other);

    $this->postJson('/api/internal/games', $payload)->assertForbidden();

    expect(Game::query()->where('uuid', $payload['uuid'])->exists())->toBeFalse()
        ->and($blocked->transactions()->where('type', TransactionType::GameEntry)->count())->toBe(0);
});

it('returns the existing game without charging again when the same uuid is sent twice', function () {
    $player1 = User::factory()->create();
    $player2 = User::factory()->create();
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);

    $this->postJson('/api/internal/games', $payload)->assertCreated();
    $this->postJson('/api/internal/games', $payload)->assertOk()
        ->assertJsonPath('data.uuid', $payload['uuid']);

    expect(Game::query()->where('uuid', $payload['uuid'])->count())->toBe(1)
        ->and(app(WalletService::class)->balanceFor($player1))->toBe(95)
        ->and($player1->transactions()->where('type', TransactionType::GameEntry)->count())->toBe(1);
});

it('rejects ranked games with guests or the same player twice', function (array $overrides, string $field) {
    $player = User::factory()->create();
    fundPlayer($player, 100);

    $payload = array_merge(rankedPayload($player, $player), $overrides);

    $this->postJson('/api/internal/games', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'guest' => [['player2_id' => null], 'player2_id'],
    'duplicate player' => [[], 'player2_id'],
]);

it('pays double the entry to the winner and applies Elo for equal ranks', function () {
    $player1 = User::factory()->create(['rank' => 1000]);
    $player2 = User::factory()->create(['rank' => 1000]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player1))
        ->assertOk()
        ->assertJsonPath('settlement.prize', 10)
        ->assertJsonPath('settlement.rank_changes.0.after', 1016)
        ->assertJsonPath('settlement.rank_changes.1.after', 984)
        ->assertJsonPath('settlement.balances.0.balance', 105)
        ->assertJsonPath('settlement.balances.1.balance', 95);

    $game = gameByUuid($payload)->refresh();

    expect($game->status->value)->toBe('E')
        ->and($game->prize)->toBe(10)
        ->and($game->player1_rank_before)->toBe(1000)
        ->and($game->player1_rank_after)->toBe(1016)
        ->and($player1->fresh()->rank)->toBe(1016)
        ->and($player2->fresh()->rank)->toBe(984)
        ->and($player1->transactions()->where('type', TransactionType::GamePrize)->where('game_id', $game->id)->sum('amount'))->toBe(10);
});

it('uses the expected score for unequal ranks', function () {
    $player1 = User::factory()->create(['rank' => 800]);
    $player2 = User::factory()->create(['rank' => 1200]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player1))
        ->assertOk()
        ->assertJsonPath('settlement.rank_changes.0.after', 829)
        ->assertJsonPath('settlement.rank_changes.1.after', 1171);
});

it('never lets rank fall below zero', function () {
    $player1 = User::factory()->create(['rank' => 0]);
    $player2 = User::factory()->create(['rank' => 0]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);
    app(SettingsService::class)->put('rank_k', '100', 'integer');

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player2))
        ->assertOk()
        ->assertJsonPath('settlement.rank_changes.0.after', 0);

    expect($player1->fresh()->rank)->toBe(0);
});

it('refunds both entries and uses S equals 0.5 on a ranked draw', function () {
    $player1 = User::factory()->create(['rank' => 1000]);
    $player2 = User::factory()->create(['rank' => 1000]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload(null, 'draw_agreed'))
        ->assertOk()
        ->assertJsonPath('settlement.prize', 0)
        ->assertJsonPath('settlement.rank_changes.0.after', 1000)
        ->assertJsonPath('settlement.rank_changes.1.after', 1000)
        ->assertJsonPath('settlement.refunds.0.amount', 5)
        ->assertJsonPath('settlement.refunds.1.amount', 5);

    expect($player1->fresh()->rank)->toBe(1000)
        ->and(app(WalletService::class)->balanceFor($player1))->toBe(100)
        ->and(app(WalletService::class)->balanceFor($player2))->toBe(100)
        ->and($player1->transactions()->where('type', TransactionType::GameRefund)->count())->toBe(1);
});

it('does not touch rank or money for casual and bot games', function () {
    $player1 = User::factory()->create(['rank' => 1000]);
    $player2 = User::factory()->create(['rank' => 1000]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    foreach (['C', 'B'] as $type) {
        $payload = [
            'uuid' => (string) Str::uuid(),
            'type' => $type,
            'player1_id' => $player1->id,
            'player2_id' => $type === 'B' ? null : $player2->id,
            'is_public' => true,
        ];

        $this->postJson('/api/internal/games', $payload)->assertCreated();
        $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player1))
            ->assertOk()
            ->assertJsonPath('settlement.prize', 0)
            ->assertJsonCount(0, 'settlement.rank_changes');
    }

    expect($player1->fresh()->rank)->toBe(1000)
        ->and($player2->fresh()->rank)->toBe(1000)
        ->and(app(WalletService::class)->balanceFor($player1))->toBe(100)
        ->and($player1->transactions()->count())->toBe(1);
});

it('settles rank for tournament games without charging or paying money', function () {
    $player1 = User::factory()->create(['rank' => 1000]);
    $player2 = User::factory()->create(['rank' => 1000]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = [
        'uuid' => (string) Str::uuid(),
        'type' => 'T',
        'player1_id' => $player1->id,
        'player2_id' => $player2->id,
        'is_public' => true,
    ];

    $this->postJson('/api/internal/games', $payload)->assertCreated();
    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player1))
        ->assertOk()
        ->assertJsonPath('settlement.prize', 0)
        ->assertJsonPath('settlement.rank_changes.0.after', 1016);

    expect($player1->fresh()->rank)->toBe(1016)
        ->and($player1->transactions()->whereIn('type', [
            TransactionType::GameEntry,
            TransactionType::GamePrize,
            TransactionType::GameRefund,
        ])->count())->toBe(0)
        ->and(app(WalletService::class)->balanceFor($player1))->toBe(100);
});

it('returns the stored result without changing anything when finish is retried', function () {
    $player1 = User::factory()->create(['rank' => 1000]);
    $player2 = User::factory()->create(['rank' => 1000]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();
    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player1))->assertOk();

    $transactionCount = $player1->transactions()->count();

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player2))
        ->assertOk()
        ->assertJsonPath('data.winner.id', $player1->id)
        ->assertJsonPath('settlement.prize', 10);

    expect($player1->transactions()->count())->toBe($transactionCount)
        ->and(gameByUuid($payload)->winner_id)->toBe($player1->id);
});

it('rejects a winner who is not one of the players', function () {
    $player1 = User::factory()->create();
    $player2 = User::factory()->create();
    $outsider = User::factory()->create();
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($outsider))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('winner_id');

    expect(gameByUuid($payload)->status->value)->toBe('PL');
});

it('cannot double pay when two finish requests race for the same game', function () {
    $player1 = User::factory()->create(['rank' => 1000]);
    $player2 = User::factory()->create(['rank' => 1000]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();

    $finish = finishPayload($player1);
    $first = $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', $finish);
    $second = $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', $finish);

    $first->assertOk();
    $second->assertOk();

    expect($player1->transactions()->where('type', TransactionType::GamePrize)->count())->toBe(1)
        ->and(app(WalletService::class)->balanceFor($player1))->toBe(105);
});

it('refunds ranked entries on cancellation and is idempotent', function () {
    $player1 = User::factory()->create();
    $player2 = User::factory()->create();
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/cancel')->assertOk()
        ->assertJsonPath('data.status', 'I')
        ->assertJsonPath('settlement.refunds.0.amount', 5);

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/cancel')->assertOk()
        ->assertJsonPath('data.status', 'I');

    expect(app(WalletService::class)->balanceFor($player1))->toBe(100)
        ->and(app(WalletService::class)->balanceFor($player2))->toBe(100)
        ->and($player1->transactions()->where('type', TransactionType::GameRefund)->count())->toBe(1);
});

it('cannot cancel an ended game', function () {
    $player1 = User::factory()->create();
    $player2 = User::factory()->create();
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();
    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player1))->assertOk();

    $this->postJson('/api/internal/games/'.$payload['uuid'].'/cancel')->assertConflict();

    expect(gameByUuid($payload)->status->value)->toBe('E');
});

it('keeps the wallet ledger coherent across a full ranked game', function () {
    $player1 = User::factory()->create(['rank' => 1000]);
    $player2 = User::factory()->create(['rank' => 1000]);
    fundPlayer($player1, 100);
    fundPlayer($player2, 100);

    $payload = rankedPayload($player1, $player2);
    $this->postJson('/api/internal/games', $payload)->assertCreated();
    $this->postJson('/api/internal/games/'.$payload['uuid'].'/finish', finishPayload($player1))->assertOk();

    foreach ([$player1->fresh(), $player2->fresh()] as $player) {
        $runningBalance = 0;

        foreach ($player->transactions()->orderBy('id')->get() as $transaction) {
            $runningBalance += $transaction->amount;

            expect($transaction->balance_after)->toBe($runningBalance);

            if ($transaction->game_id !== null) {
                expect($transaction->game_id)->toBe(gameByUuid($payload)->id);
            }
        }

        expect($runningBalance)->toBe(app(WalletService::class)->balanceFor($player));
    }
});
