<?php

namespace App\Http\Controllers;

use App\Http\Resources\TournamentDetailResource;
use App\Http\Resources\TournamentResource;
use App\Models\Tournament;
use App\Services\TournamentService;
use App\TournamentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TournamentController extends Controller
{
    public function __construct(private readonly TournamentService $tournaments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Tournament::query()->withCount('players')->orderByDesc('created_at');

        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if (in_array($status, array_map(fn ($s) => $s->value, TournamentStatus::cases()), true)) {
                $query->where('status', $status);
            }
        }

        return TournamentResource::collection($query->paginate(15));
    }

    public function show(Tournament $tournament): TournamentDetailResource
    {
        $tournament->load(['players.user', 'matches.player1', 'matches.player2', 'matches.games']);

        return new TournamentDetailResource($tournament);
    }
}
