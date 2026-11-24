<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGameRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class GameController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): AnonymousResourceCollection
    {
        return GameResource::collection(
            Game::with(['player1', 'player2', 'winner'])->latest()->get(),
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreGameRequest $request): GameResource
    {
        $data = $request->validated();
        $data['uuid'] ??= (string) Str::uuid();

        $game = Game::create($data);

        return new GameResource($game->load(['player1', 'player2', 'winner']));
    }

    /**
     * Display the specified resource.
     */
    public function show(Game $game): GameResource
    {
        return new GameResource($game->load(['player1', 'player2', 'winner']));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(StoreGameRequest $request, Game $game): GameResource
    {
        $game->update($request->validated());

        return new GameResource($game->load(['player1', 'player2', 'winner']));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Game $game): void
    {
        //
    }
}
