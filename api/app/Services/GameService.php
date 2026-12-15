<?php

namespace App\Services;

use App\Exceptions\InsufficientGameBalanceException;
use App\GameEndReason;
use App\GameStatus;
use App\GameType;
use App\Models\Game;
use App\Models\Transaction;
use App\Models\User;
use App\TournamentMatchStatus;
use App\TournamentStatus;
use App\TransactionType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GameService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly RankingService $ranking,
        private readonly TournamentBracketService $tournamentBracket,
    ) {}

    /**
     * Create a game on behalf of the WebSocket server.
     *
     * @param  array<string, mixed>  $data
     * @return array{game: Game, status: int, settlement: array<string, mixed>}
     */
    public function createGame(array $data): array
    {
        $uuid = (string) $data['uuid'];

        $existing = Game::query()->where('uuid', $uuid)->first();

        if ($existing !== null) {
            $game = $this->loadRelations($existing);

            return [
                'game' => $game,
                'status' => 200,
                'settlement' => ['balances' => $this->balancesFor($game)],
            ];
        }

        $type = GameType::from((string) $data['type']);
        $player1 = isset($data['player1_id']) ? User::findOrFail((int) $data['player1_id']) : null;
        $player2 = isset($data['player2_id']) ? User::findOrFail((int) $data['player2_id']) : null;

        foreach ([$player1, $player2] as $player) {
            if ($player?->blocked) {
                throw new AuthorizationException('Um jogador bloqueado não pode iniciar um jogo.');
            }
        }

        $entryFee = $type === GameType::Ranked ? $this->settings->rankedEntryFee() : 0;
        $isPublic = $type === GameType::Ranked || $type === GameType::Tournament
            ? true
            : (bool) ($data['is_public'] ?? true);

        return DB::transaction(function () use (
            $uuid,
            $type,
            $player1,
            $player2,
            $data,
            $entryFee,
            $isPublic,
        ): array {
            $game = Game::create([
                'uuid' => $uuid,
                'type' => $type,
                'status' => GameStatus::Playing,
                'player1_id' => $player1?->id,
                'player2_id' => $player2?->id,
                'bot_level' => $data['bot_level'] ?? null,
                'is_public' => $isPublic,
                'began_at' => now(),
                'entry_fee' => $entryFee,
            ]);

            if ($type === GameType::Ranked && $entryFee > 0) {
                $this->chargeEntries($game, $player1, $player2, $entryFee);
            }

            $game = $this->loadRelations($game);

            return [
                'game' => $game,
                'status' => 201,
                'settlement' => ['balances' => $this->balancesFor($game)],
            ];
        }, 3);
    }

    /**
     * Finish a game and settle rank/money exactly once.
     *
     * @param  array<string, mixed>  $data
     * @return array{game: Game, status: int, settlement: array<string, mixed>}
     */
    public function finishGame(Game $game, array $data): array
    {
        if ($game->status === GameStatus::Ended) {
            return $this->storedResult($game);
        }

        if ($game->status !== GameStatus::Playing) {
            $this->abort(409, 'Só um jogo em curso pode ser terminado.');
        }

        $endReason = GameEndReason::from((string) $data['end_reason']);
        $winnerId = isset($data['winner_id']) ? (int) $data['winner_id'] : null;
        $winner = $this->resolveWinner($game, $winnerId, $endReason);
        $endedAt = Carbon::parse($data['ended_at']);
        $totalTime = max(0, (int) $game->began_at?->diffInSeconds($endedAt));

        return DB::transaction(function () use ($game, $data, $endReason, $winner, $winnerId, $endedAt, $totalTime): array {
            $affected = DB::table('games')
                ->where('id', $game->id)
                ->where('status', GameStatus::Playing->value)
                ->update([
                    'status' => GameStatus::Ended->value,
                    'winner_id' => $winnerId,
                    'end_reason' => $endReason->value,
                    'moves' => json_encode($data['moves'] ?? [], JSON_THROW_ON_ERROR),
                    'player1_moves' => (int) ($data['player1_moves'] ?? 0),
                    'player2_moves' => (int) ($data['player2_moves'] ?? 0),
                    'ended_at' => $endedAt,
                    'total_time' => $totalTime,
                ]);

            if ($affected !== 1) {
                $fresh = $game->fresh();

                if ($fresh?->status === GameStatus::Ended) {
                    return $this->storedResult($fresh);
                }

                $this->abort(409, 'Só um jogo em curso pode ser terminado.');
            }

            $settlement = $this->newSettlement($winner);
            $player1 = $game->player1;
            $player2 = $game->player2;
            $type = $game->type;

            if ($type->affectsRank() && $player1 !== null && $player2 !== null) {
                $ranks = $this->ranking->settle($player1, $player2, $winner);

                DB::table('games')->where('id', $game->id)->update([
                    'player1_rank_before' => $ranks['player1_before'],
                    'player1_rank_after' => $ranks['player1_after'],
                    'player2_rank_before' => $ranks['player2_before'],
                    'player2_rank_after' => $ranks['player2_after'],
                ]);

                DB::table('users')->where('id', $player1->id)->update(['rank' => $ranks['player1_after']]);
                DB::table('users')->where('id', $player2->id)->update(['rank' => $ranks['player2_after']]);

                $settlement['rank_changes'] = [
                    $this->rankChange($player1, 'player1', $ranks['player1_before'], $ranks['player1_after']),
                    $this->rankChange($player2, 'player2', $ranks['player2_before'], $ranks['player2_after']),
                ];
            }

            if ($type === GameType::Ranked) {
                $this->settleRankedMoney($game, $player1, $player2, $winner, $settlement);
            }

            $freshGame = $game->fresh() ?? $game;

            if ($type === GameType::Tournament) {
                // Phase 4 hook: advance the tournament bracket inside this same
                // transaction. No money changes here because tournament entry
                // fees were collected at registration.
                $this->advanceTournamentBracket($freshGame, $settlement);
                $this->addTournamentSettlement($freshGame, $settlement);
            }

            $settlement['balances'] = $this->balancesFor($freshGame);

            return [
                'game' => $this->loadRelations($freshGame),
                'status' => 200,
                'settlement' => $settlement,
            ];
        }, 3);
    }

    /**
     * Cancel a pending or playing game and refund ranked entries.
     *
     * @return array{game: Game, status: int, settlement: array<string, mixed>}
     */
    public function cancelGame(Game $game): array
    {
        if ($game->status === GameStatus::Ended) {
            $this->abort(409, 'Um jogo terminado não pode ser cancelado.');
        }

        if ($game->status === GameStatus::Interrupted) {
            return $this->storedResult($game);
        }

        return DB::transaction(function () use ($game): array {
            $affected = DB::table('games')
                ->where('id', $game->id)
                ->whereIn('status', [GameStatus::Pending->value, GameStatus::Playing->value])
                ->update([
                    'status' => GameStatus::Interrupted->value,
                    'ended_at' => now(),
                ]);

            if ($affected !== 1) {
                return $this->storedResult($game->fresh() ?? $game);
            }

            $settlement = $this->newSettlement(null);

            if ($game->type === GameType::Ranked) {
                $this->refundEntries($game, $settlement);
            }

            $freshGame = $game->fresh() ?? $game;
            $settlement['balances'] = $this->balancesFor($freshGame);

            return [
                'game' => $this->loadRelations($freshGame),
                'status' => 200,
                'settlement' => $settlement,
            ];
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $settlement
     */
    private function chargeEntries(Game $game, ?User $player1, ?User $player2, int $entryFee): void
    {
        foreach ([1 => $player1, 2 => $player2] as $number => $player) {
            if ($player === null) {
                continue;
            }

            try {
                $this->wallets->debitForGame($player, $entryFee, $game);
            } catch (InsufficientGameBalanceException $exception) {
                throw ValidationException::withMessages([
                    sprintf('player%d_id', $number) => $exception->getMessage(),
                ]);
            }
        }
    }

    private function resolveWinner(Game $game, ?int $winnerId, GameEndReason $endReason): ?User
    {
        $participants = array_filter([$game->player1_id, $game->player2_id]);

        if ($winnerId !== null && ! in_array($winnerId, $participants, true)) {
            throw ValidationException::withMessages([
                'winner_id' => 'O vencedor tem de ser um dos dois jogadores.',
            ]);
        }

        if ($winnerId === null && ! $endReason->isDraw() && $game->type !== GameType::Bot) {
            throw ValidationException::withMessages([
                'winner_id' => 'Um vencedor nulo exige que o jogo tenha terminado por empate.',
            ]);
        }

        if ($winnerId !== null && $endReason->isDraw()) {
            throw ValidationException::withMessages([
                'end_reason' => 'Um motivo de empate exige que o vencedor seja nulo.',
            ]);
        }

        return $winnerId !== null ? User::findOrFail($winnerId) : null;
    }

    /**
     * @param  array<string, mixed>  $settlement
     */
    private function settleRankedMoney(
        Game $game,
        ?User $player1,
        ?User $player2,
        ?User $winner,
        array &$settlement,
    ): void {
        $entryFee = (int) $game->entry_fee;

        if ($winner !== null) {
            $prize = $entryFee * 2;

            if ($prize > 0) {
                $this->wallets->creditForGame(
                    $winner,
                    $prize,
                    TransactionType::GamePrize,
                    $game,
                    'game-prize',
                );
            }

            DB::table('games')->where('id', $game->id)->update(['prize' => $prize]);
            $settlement['prize'] = $prize;

            return;
        }

        $this->refundEntries($game, $settlement);
    }

    /**
     * @param  array<string, mixed>  $settlement
     */
    private function refundEntries(Game $game, array &$settlement): void
    {
        $entryFee = (int) $game->entry_fee;

        foreach ([$game->player1, $game->player2] as $player) {
            if (! $player instanceof User || $entryFee <= 0 || ! $this->wallets->hasGameEntry($game, $player)) {
                continue;
            }

            $this->wallets->creditForGame(
                $player,
                $entryFee,
                TransactionType::GameRefund,
                $game,
                'game-refund',
            );

            $settlement['refunds'][] = [
                'user_id' => $player->id,
                'amount' => $entryFee,
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function newSettlement(?User $winner): array
    {
        return [
            'winner_id' => $winner?->id,
            'winner_nickname' => $winner?->nickname,
            'rank_changes' => [],
            'prize' => 0,
            'refunds' => [],
            'balances' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rankChange(User $player, string $side, int $before, int $after): array
    {
        return [
            'side' => $side,
            'user_id' => $player->id,
            'before' => $before,
            'after' => $after,
            'delta' => $after - $before,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function balancesFor(Game $game): array
    {
        return collect([$game->player1, $game->player2])
            ->filter(fn ($player): bool => $player instanceof User)
            ->map(fn (User $player): array => [
                'user_id' => $player->id,
                'balance' => $this->wallets->balanceFor($player),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{game: Game, status: int, settlement: array<string, mixed>}
     */
    private function storedResult(Game $game): array
    {
        $fresh = $game->fresh() ?? $game;
        $fresh = $this->loadRelations($fresh);

        $refunds = Transaction::query()
            ->where('game_id', $fresh->id)
            ->where('type', TransactionType::GameRefund)
            ->get(['user_id', 'amount'])
            ->map(fn (Transaction $transaction): array => [
                'user_id' => $transaction->user_id,
                'amount' => $transaction->amount,
            ])
            ->all();

        $rankChanges = [];

        foreach (['player1', 'player2'] as $side) {
            $player = $fresh->{$side};

            if (! $player instanceof User || $fresh->{$side.'_rank_before'} === null) {
                continue;
            }

            $before = (int) $fresh->{$side.'_rank_before'};
            $after = (int) $fresh->{$side.'_rank_after'};

            $rankChanges[] = $this->rankChange($player, $side, $before, $after);
        }

        $settlement = [
            'winner_id' => $fresh->winner_id,
            'winner_nickname' => $fresh->winner?->nickname,
            'rank_changes' => $rankChanges,
            'prize' => (int) $fresh->prize,
            'refunds' => $refunds,
            'balances' => $this->balancesFor($fresh),
        ];

        if ($fresh->type === GameType::Tournament) {
            $this->addTournamentSettlement($fresh, $settlement, true);
        }

        return [
            'game' => $fresh,
            'status' => 200,
            'settlement' => $settlement,
        ];
    }

    /**
     * Add the API-authoritative bracket result to a tournament game settlement.
     *
     * @param  array<string, mixed>  $settlement
     */
    private function addTournamentSettlement(Game $game, array &$settlement, bool $rebuildPrizes = false): void
    {
        $match = $game->tournamentMatch()->with('tournament')->first();
        if ($match === null) {
            $settlement['tournament'] = [
                'tournament_id' => null,
                'match_id' => null,
                'status' => null,
                'champion_id' => null,
                'round' => null,
                'rematch_count' => null,
                'tournament_prizes' => [],
                'result' => 'unknown',
            ];

            return;
        }

        $tournament = $match->tournament;
        $prizes = $settlement['tournament_prizes'] ?? [];

        if ($rebuildPrizes) {
            $prizes = Transaction::query()
                ->where('tournament_id', $tournament->id)
                ->where('type', TransactionType::TournamentPrize)
                ->where('idempotency_key', 'like', '%:tournament-prize-'.$match->id.':'.$tournament->id)
                ->get(['user_id', 'amount'])
                ->map(fn (Transaction $transaction): array => [
                    'user_id' => $transaction->user_id,
                    'amount' => $transaction->amount,
                    'round' => $match->round,
                    'is_final' => $tournament->winner_id !== null,
                ])
                ->all();
        }

        $drawOrdinal = $game->isDraw()
            ? Game::query()
                ->where('tournament_match_id', $match->id)
                ->where('status', GameStatus::Ended)
                ->whereNull('winner_id')
                ->where('id', '<=', $game->id)
                ->count()
            : null;

        if ($drawOrdinal !== null && $drawOrdinal <= 2) {
            $result = 'rematch';
        } elseif ($match->status === TournamentMatchStatus::Ready) {
            $result = 'rematch';
        } elseif ($match->status === TournamentMatchStatus::Finished && $match->winner_id !== null) {
            if ((int) $match->winner_id !== (int) $game->player1_id) {
                $result = 'eliminated';
            } elseif ($tournament->status === TournamentStatus::Finished) {
                $result = 'champion';
            } else {
                $result = 'advanced';
            }
        } else {
            $result = 'unknown';
        }

        $settlement['tournament_prizes'] = $prizes;
        $settlement['tournament'] = [
            'tournament_id' => $tournament->id,
            'match_id' => $match->id,
            'status' => $tournament->status->value,
            'champion_id' => $tournament->winner_id,
            'match_winner_id' => $match->winner_id,
            'round' => $match->round,
            'rematch_count' => $match->rematch_count,
            'tournament_prizes' => $prizes,
            'result' => $result,
        ];
    }

    private function loadRelations(Game $game): Game
    {
        return $game->loadMissing(['player1', 'player2', 'winner']);
    }

    private function abort(int $status, string $message): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => (object) [],
        ], $status));
    }

    /**
     * Advance tournament bracket inside the finish transaction.
     *
     * @param  array<string, mixed>  $settlement
     */
    private function advanceTournamentBracket(Game $game, array &$settlement): void
    {
        $this->tournamentBracket->recordResult($game, $settlement);
    }
}
