<?php

namespace App\Http\Controllers;

use App\GameStatus;
use App\Http\Resources\LeaderboardEntryResource;
use App\Models\User;
use App\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class LeaderboardController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        $players = User::query()
            ->where('role', UserRole::Player->value)
            ->where('blocked', false)
            ->whereNull('deleted_at')
            ->withCount([
                'gamesAsPlayer1 as player1_games_count' => fn ($query) => $query->where('status', GameStatus::Ended),
                'gamesAsPlayer2 as player2_games_count' => fn ($query) => $query->where('status', GameStatus::Ended),
                'gamesWon as wins_count' => fn ($query) => $query->where('status', GameStatus::Ended),
            ])
            ->orderByDesc('rank')
            ->orderByDesc('wins_count')
            ->orderBy('id')
            ->paginate($perPage);

        $players->getCollection()->each(function (User $player, int $index) use ($players): void {
            $player->games_count = (int) $player->player1_games_count + (int) $player->player2_games_count;
            $player->leaderboard_position = (($players->currentPage() - 1) * $players->perPage()) + $index + 1;
        });

        return LeaderboardEntryResource::collection($players);
    }
}
