<?php

namespace App\Http\Controllers;

use App\Http\Resources\PlayerProfileResource;
use App\Models\User;
use App\Services\RankingService;
use App\UserRole;
use Illuminate\Http\Exceptions\HttpResponseException;

final class PlayerController extends Controller
{
    public function __construct(private readonly RankingService $ranking) {}

    public function show(User $user): PlayerProfileResource
    {
        if ($user->blocked || $user->trashed() || $user->role !== UserRole::Player) {
            throw new HttpResponseException(response()->json([
                'message' => 'Jogador não encontrado.',
                'errors' => (object) [],
            ], 404));
        }

        $record = $this->ranking->recordFor($user);

        $user->leaderboard_position = $this->ranking->positionFor($user);
        $user->games_played = $record['games'];
        $user->wins = $record['wins'];
        $user->draws = $record['draws'];
        $user->losses = $record['losses'];
        $user->win_rate = $record['win_rate'];

        return new PlayerProfileResource($user);
    }
}
