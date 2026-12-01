<?php

namespace Database\Seeders;

use App\GameEndReason;
use App\GameStatus;
use App\GameType;
use App\Models\Game;
use App\Models\User;
use App\Services\RankingService;
use App\Services\SettingsService;
use App\Services\WalletService;
use App\TransactionType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class GameSeeder extends Seeder
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly RankingService $ranking,
    ) {}

    /**
     * Seed finished games whose ranks, prizes and ledger rows reconcile.
     */
    public function run(): void
    {
        $players = User::query()
            ->where('role', 'U')
            ->where('blocked', false)
            ->orderBy('id')
            ->limit(12)
            ->get()
            ->values();

        if ($players->count() < 2) {
            return;
        }

        $entryFee = $this->settings->rankedEntryFee();

        $scenarios = [
            ['white' => 0, 'black' => 1, 'type' => GameType::Ranked, 'winner' => 0, 'reason' => GameEndReason::Captured, 'public' => true],
            ['white' => 2, 'black' => 3, 'type' => GameType::Ranked, 'winner' => null, 'reason' => GameEndReason::DrawAgreed, 'public' => true],
            ['white' => 4, 'black' => 5, 'type' => GameType::Tournament, 'winner' => 4, 'reason' => GameEndReason::Blocked, 'public' => true],
            ['white' => 6, 'black' => 7, 'type' => GameType::Casual, 'winner' => 7, 'reason' => GameEndReason::Resigned, 'public' => true],
            ['white' => 8, 'black' => null, 'type' => GameType::Bot, 'winner' => 8, 'reason' => GameEndReason::Captured, 'public' => false, 'bot' => 'medium'],
            ['white' => 9, 'black' => 10, 'type' => GameType::Ranked, 'winner' => 10, 'reason' => GameEndReason::Timeout, 'public' => true],
            ['white' => 11, 'black' => 0, 'type' => GameType::Casual, 'winner' => null, 'reason' => GameEndReason::DrawRepetition, 'public' => false],
        ];

        foreach ($scenarios as $index => $scenario) {
            $uuid = sprintf('00000000-0000-4000-8000-%012d', $index + 1);

            if (Game::query()->where('uuid', $uuid)->exists()) {
                continue;
            }

            $player1 = $players->get($scenario['white']);
            $player2 = $scenario['black'] === null ? null : $players->get($scenario['black']);
            $type = $scenario['type'];
            $winner = $scenario['winner'] === null ? null : $players->get($scenario['winner']);
            $beganAt = now()->subDays(10 - $index)->setTime(10, 0);
            $endedAt = (clone $beganAt)->addMinutes(12 + $index);

            $game = Game::create([
                'uuid' => $uuid,
                'player1_id' => $player1?->id,
                'player2_id' => $player2?->id,
                'winner_id' => $winner?->id,
                'type' => $type,
                'status' => GameStatus::Ended,
                'bot_level' => $scenario['bot'] ?? null,
                'began_at' => $beganAt,
                'ended_at' => $endedAt,
                'total_time' => (12 + $index) * 60,
                'player1_moves' => 24 + $index,
                'player2_moves' => 22 + $index,
                'end_reason' => $scenario['reason'],
                'entry_fee' => $type === GameType::Ranked ? $entryFee : 0,
                'prize' => 0,
                'moves' => [
                    ['from' => 1, 'to' => 5],
                    ['from' => 33, 'to' => 29],
                ],
                'is_public' => $scenario['public'],
            ]);

            if ($type === GameType::Ranked && $player1 !== null && $player2 !== null) {
                $this->wallets->debitForGame($player1->fresh(), $entryFee, $game);
                $this->wallets->debitForGame($player2->fresh(), $entryFee, $game);
            }

            if ($type->affectsRank() && $player1 !== null && $player2 !== null) {
                $freshPlayer1 = $player1->fresh();
                $freshPlayer2 = $player2->fresh();
                $ranks = $this->ranking->settle(
                    $freshPlayer1,
                    $freshPlayer2,
                    $winner === null ? null : $winner->fresh(),
                );

                $game->update([
                    'player1_rank_before' => $ranks['player1_before'],
                    'player1_rank_after' => $ranks['player1_after'],
                    'player2_rank_before' => $ranks['player2_before'],
                    'player2_rank_after' => $ranks['player2_after'],
                ]);

                DB::table('users')->where('id', $freshPlayer1->id)->update(['rank' => $ranks['player1_after']]);
                DB::table('users')->where('id', $freshPlayer2->id)->update(['rank' => $ranks['player2_after']]);
            }

            if ($type === GameType::Ranked) {
                if ($winner !== null) {
                    $prize = $entryFee * 2;

                    $this->wallets->creditForGame(
                        $winner->fresh(),
                        $prize,
                        TransactionType::GamePrize,
                        $game,
                        'game-prize',
                    );

                    $game->update(['prize' => $prize]);
                } elseif ($player1 !== null && $player2 !== null) {
                    foreach ([$player1, $player2] as $refundPlayer) {
                        $this->wallets->creditForGame(
                            $refundPlayer->fresh(),
                            $entryFee,
                            TransactionType::GameRefund,
                            $game,
                            'game-refund',
                        );
                    }
                }
            }
        }
    }
}
