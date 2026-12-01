<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinishGameRequest;
use App\Http\Requests\StoreInternalGameRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Services\GameService;
use Illuminate\Http\JsonResponse;

final class InternalGameController extends Controller
{
    public function __construct(private readonly GameService $games) {}

    public function store(StoreInternalGameRequest $request): JsonResponse
    {
        return $this->response($this->games->createGame($request->validated()));
    }

    public function finish(FinishGameRequest $request, string $uuid): JsonResponse
    {
        $game = Game::query()->where('uuid', $uuid)->firstOrFail();

        return $this->response($this->games->finishGame($game, $request->validated()));
    }

    public function cancel(string $uuid): JsonResponse
    {
        $game = Game::query()->where('uuid', $uuid)->firstOrFail();

        return $this->response($this->games->cancelGame($game));
    }

    /**
     * @param  array{game: Game, status: int, settlement?: array<string, mixed>}  $result
     */
    private function response(array $result): JsonResponse
    {
        return (new GameResource($result['game']))
            ->additional(['settlement' => $result['settlement'] ?? []])
            ->response()
            ->setStatusCode($result['status']);
    }
}
