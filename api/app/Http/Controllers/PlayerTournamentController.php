<?php

namespace App\Http\Controllers;

use App\Http\Resources\TournamentDetailResource;
use App\Http\Resources\TournamentResource;
use App\Models\Tournament;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PlayerTournamentController extends Controller
{
    public function __construct(private readonly TournamentService $tournaments) {}

    public function join(Request $request, Tournament $tournament): JsonResponse
    {
        $user = $request->user();
        /** @var User $user */
        $result = $this->tournaments->register($tournament, $user);

        return (new TournamentDetailResource($result['tournament']))->response()->setStatusCode(200);
    }

    public function leave(Request $request, Tournament $tournament): JsonResponse
    {
        $user = $request->user();
        /** @var User $user */
        $result = $this->tournaments->unregister($tournament, $user);

        return (new TournamentDetailResource($result['tournament']))->response()->setStatusCode(200);
    }

    public function myTournaments(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        /** @var User $user */
        $tournaments = Tournament::query()
            ->whereHas('players', fn ($q) => $q->where('user_id', $user->id))
            ->withCount('players')
            ->orderByDesc('created_at')
            ->paginate(15);

        return TournamentResource::collection($tournaments);
    }
}
