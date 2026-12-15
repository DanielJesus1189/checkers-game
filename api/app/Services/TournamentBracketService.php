<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentPlayer;
use App\Models\Transaction;
use App\Models\User;
use App\TournamentMatchStatus;
use App\TournamentStatus;
use App\TransactionType;

final class TournamentBracketService
{
    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    /**
     * Record result of a tournament game. Must be called inside the same transaction as game finish.
     *
     * @param  array<string, mixed>  $settlement
     */
    public function recordResult(Game $game, array &$settlement): void
    {
        if ($game->tournament_match_id === null) {
            return;
        }

        $match = TournamentMatch::query()
            ->with(['tournament', 'player1', 'player2'])
            ->lockForUpdate()
            ->find($game->tournament_match_id);

        if ($match === null || $match->status === TournamentMatchStatus::Finished) {
            return;
        }

        $tournament = $match->tournament;

        if ($game->isDraw()) {
            $this->handleDraw($match, $tournament, $settlement);

            return;
        }

        $winnerId = $game->winner_id;
        if ($winnerId === null) {
            return;
        }

        $this->finishMatch($match, $tournament, (int) $winnerId, $settlement);
    }

    /**
     * Resolver um walkover sem passar por um GameObject falso: a decisão é
     * sempre de um participante, pelo que nunca há empate.
     *
     * @param  array<string, mixed>  $settlement
     */
    public function recordWalkover(TournamentMatch $match, Tournament $tournament, int $winnerId, array &$settlement): void
    {
        $this->finishMatch($match, $tournament, $winnerId, $settlement);
    }

    /**
     * Reconstruir os prémios já creditados de uma partida, sem repetir efeitos.
     *
     * @return list<array{user_id: int, amount: int, round: int, is_final: bool}>
     */
    public function prizesForMatch(TournamentMatch $match, Tournament $tournament): array
    {
        if ($match->winner_id === null) {
            return [];
        }

        $winner = User::find($match->winner_id);

        if ($winner === null) {
            return [];
        }

        $rawKey = sprintf('tournament-prize-%d:%d', $match->id, $tournament->id);
        $transaction = Transaction::query()
            ->where('user_id', $winner->id)
            ->where('tournament_id', $tournament->id)
            ->where('type', TransactionType::TournamentPrize)
            ->where('idempotency_key', $this->wallets->idempotencyKey($winner, $rawKey))
            ->first();

        if ($transaction === null) {
            return [];
        }

        return [[
            'user_id' => $winner->id,
            'amount' => (int) $transaction->amount,
            'round' => (int) $match->round,
            'is_final' => $match->next_match_id === null,
        ]];
    }

    /**
     * @param  array<string, mixed>  $settlement
     */
    private function handleDraw(TournamentMatch $match, Tournament $tournament, array &$settlement): void
    {
        $match->rematch_count += 1;
        $match->save();

        if ($match->rematch_count <= 2) {
            // Need rematch: swap players, set ready
            $tmp = $match->player1_id;
            $match->player1_id = $match->player2_id;
            $match->player2_id = $tmp;
            $match->status = TournamentMatchStatus::Ready;
            $match->save();

            return;
        }

        // After 2 drawn rematches => decide by rank (higher rank wins, equal => lower user id)
        $p1 = $match->player1;
        $p2 = $match->player2;
        if ($p1 === null || $p2 === null) {
            return;
        }

        $winnerId = $this->rankTiebreakWinner($p1, $p2)->id;
        $this->finishMatch($match, $tournament, $winnerId, $settlement);
    }

    private function rankTiebreakWinner(User $p1, User $p2): User
    {
        if ($p1->rank !== $p2->rank) {
            return $p1->rank > $p2->rank ? $p1 : $p2;
        }

        return $p1->id < $p2->id ? $p1 : $p2;
    }

    /**
     * @param  array<string, mixed>  $settlement
     */
    private function finishMatch(TournamentMatch $match, Tournament $tournament, int $winnerId, array &$settlement): void
    {
        $match->winner_id = $winnerId;
        $match->status = TournamentMatchStatus::Finished;
        $match->save();

        $loserId = $match->player1_id === $winnerId ? $match->player2_id : $match->player1_id;

        // Mark loser eliminated
        if ($loserId !== null) {
            TournamentPlayer::query()
                ->where('tournament_id', $tournament->id)
                ->where('user_id', $loserId)
                ->update(['eliminated_round' => $match->round]);
        }

        $isFinal = $match->next_match_id === null;
        $prize = 0;

        if ($isFinal) {
            $alreadyPaid = (int) Transaction::query()
                ->where('tournament_id', $tournament->id)
                ->where('type', TransactionType::TournamentPrize)
                ->sum('amount');
            $prize = max(0, (int) $tournament->pool - $alreadyPaid);
        } else {
            $prize = $this->prizeForRound($tournament, $match->round);
        }

        if ($prize > 0) {
            $winner = User::find($winnerId);
            if ($winner !== null) {
                $this->wallets->creditForTournament($winner, $prize, TransactionType::TournamentPrize, $tournament, 'tournament-prize-'.$match->id);
                $settlement['tournament_prizes'][] = ['user_id' => $winnerId, 'amount' => $prize, 'round' => $match->round, 'is_final' => $isFinal];
            }
        }

        // Advance winner to next match
        if (! $isFinal) {
            $next = TournamentMatch::query()->lockForUpdate()->find($match->next_match_id);
            if ($next !== null) {
                if ($match->next_match_slot === 'player1') {
                    $next->player1_id = $winnerId;
                } else {
                    $next->player2_id = $winnerId;
                }
                if ($next->player1_id !== null && $next->player2_id !== null) {
                    $next->status = TournamentMatchStatus::Ready;
                }
                $next->save();
            }
        } else {
            // Final match: tournament finished
            $tournament->update([
                'winner_id' => $winnerId,
                'status' => TournamentStatus::Finished,
            ]);
        }
    }

    private function prizeForRound(Tournament $tournament, int $round): int
    {
        $scheme = $tournament->prize_scheme ?? [];
        $totalRounds = (int) ceil(log($tournament->max_players, 2));
        // Map round to stage key (simplified mapping)
        $stageKey = $this->stageKeyForRound($tournament->max_players, $round, $totalRounds);
        $percent = (float) ($scheme[$stageKey] ?? 0);
        $pool = (int) $tournament->pool;
        $prize = (int) floor(($pool * $percent) / 100);

        // Rounding remainder goes to champion (handled later? Or we distribute and give remainder to final winner)
        // For simplicity in this implementation, we pay per win as per scheme; remainder logic can be refined.
        return $prize;
    }

    private function stageKeyForRound(int $maxPlayers, int $round, int $totalRounds): string
    {
        if ($maxPlayers === 4) {
            return $round === 1 ? 'semifinal' : 'champion';
        }
        if ($maxPlayers === 16) {
            if ($round === 1) {
                return 'round1';
            }
            if ($round === 2) {
                return 'quarterfinal';
            }
            if ($round === 3) {
                return 'semifinal';
            }

            return 'champion';
        }
        // maxPlayers == 8
        if ($round === 1) {
            return 'quarterfinal';
        }
        if ($round === 2) {
            return 'semifinal';
        }

        return 'champion';
    }
}
