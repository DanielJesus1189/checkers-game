<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminStoreTournamentRequest;
use App\Http\Requests\AdminUpdateTournamentRequest;
use App\Http\Resources\TournamentDetailResource;
use App\Models\Tournament;
use App\Models\User;
use App\Services\TournamentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTournamentController extends Controller
{
    public function __construct(private readonly TournamentService $tournaments) {}

    public function store(AdminStoreTournamentRequest $request): JsonResponse
    {
        $user = $request->user();
        /** @var User $user */
        $tournament = $this->tournaments->create($request->validated(), $user);

        return (new TournamentDetailResource($tournament->load(['players.user', 'matches'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(AdminUpdateTournamentRequest $request, Tournament $tournament): TournamentDetailResource
    {
        $updated = $this->tournaments->update($tournament, $request->validated());

        return new TournamentDetailResource($updated->load(['players.user', 'matches']));
    }

    public function start(Request $request, Tournament $tournament): TournamentDetailResource
    {
        $user = $request->user();
        /** @var User $user */
        $started = $this->tournaments->start($tournament, $user);

        return new TournamentDetailResource($started->load(['players.user', 'matches.player1', 'matches.player2', 'matches.games']));
    }

    public function cancel(Tournament $tournament): TournamentDetailResource
    {
        $cancelled = $this->tournaments->cancel($tournament);

        return new TournamentDetailResource($cancelled->load(['players.user', 'matches']));
    }
}
