<?php

namespace App\Services;

use App\GameStatus;
use App\Models\Game;
use App\Models\User;
use App\UserRole;

final class RankingService
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Apply the Elo formula from the settings table to a finished game.
     *
     * @return array{
     *     player1_before: int,
     *     player1_after: int,
     *     player2_before: int,
     *     player2_after: int
     * }
     */
    public function settle(User $player1, User $player2, ?User $winner): array
    {
        $initial = $this->settings->rankInitial();
        $k = $this->settings->rankK();

        $player1Before = max(0, (int) ($player1->rank ?? $initial));
        $player2Before = max(0, (int) ($player2->rank ?? $initial));

        $expectedPlayer1 = 1 / (1 + (10 ** (($player2Before - $player1Before) / 400)));
        $scorePlayer1 = $this->scoreFor($winner, $player1);

        $player1After = max(0, (int) round($player1Before + $k * ($scorePlayer1 - $expectedPlayer1)));
        $player2After = max(0, (int) round($player2Before + $k * ((1 - $scorePlayer1) - (1 - $expectedPlayer1))));

        return [
            'player1_before' => $player1Before,
            'player1_after' => $player1After,
            'player2_before' => $player2Before,
            'player2_after' => $player2After,
        ];
    }

    /**
     * @return array{games: int, wins: int, draws: int, losses: int, win_rate: float}
     */
    public function recordFor(User $user): array
    {
        $games = Game::query()
            ->ofUser($user)
            ->finished()
            ->get(['id', 'winner_id']);

        $wins = $games->filter(fn (Game $game): bool => $game->winner_id === $user->id)->count();
        $draws = $games->filter(fn (Game $game): bool => $game->winner_id === null)->count();

        return [
            'games' => $games->count(),
            'wins' => $wins,
            'draws' => $draws,
            'losses' => $games->count() - $wins - $draws,
            'win_rate' => $games->count() === 0 ? 0.0 : round($wins * 100 / $games->count(), 1),
        ];
    }

    public function positionFor(User $user): int
    {
        $candidates = User::query()
            ->where('role', UserRole::Player->value)
            ->where('blocked', false)
            ->whereNull('deleted_at')
            ->withCount([
                'gamesWon as wins_count' => fn ($query) => $query->where('status', GameStatus::Ended),
            ])
            ->get(['id', 'rank']);

        $candidate = $candidates->firstWhere('id', $user->id);
        $wins = (int) ($candidate?->wins_count ?? 0);

        return $candidates->filter(function (User $other) use ($user, $wins): bool {
            $otherWins = (int) ($other->wins_count ?? 0);

            return (int) $other->rank > (int) $user->rank
                || ((int) $other->rank === (int) $user->rank && $otherWins > $wins)
                || ((int) $other->rank === (int) $user->rank && $otherWins === $wins && $other->id < $user->id);
        })->count() + 1;
    }

    private function scoreFor(?User $winner, User $player): float
    {
        if ($winner === null) {
            return 0.5;
        }

        return $winner->id === $player->id ? 1.0 : 0.0;
    }
}
