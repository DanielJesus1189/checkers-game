<?php

namespace App\Http\Controllers;

use App\GameStatus;
use App\GameType;
use App\Http\Requests\GameHistoryRequest;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class GameController extends Controller
{
    /**
     * List finished games that are safe to show to everyone.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $games = Game::query()
            ->visibleInPublicList()
            ->with(['player1', 'player2', 'winner'])
            ->orderByDesc('ended_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return GameResource::collection($games);
    }

    /**
     * Show the authenticated player's game history.
     */
    public function history(GameHistoryRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        $filters = $request->validated();
        $query = Game::query()
            ->ofUser($user)
            ->finished()
            ->with(['player1', 'player2', 'winner']);

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['result'])) {
            match ($filters['result']) {
                'won' => $query->where('winner_id', $user->id),
                'lost' => $query->whereNotNull('winner_id')->where('winner_id', '!=', $user->id),
                'draw' => $query->whereNull('winner_id'),
            };
        }

        if (isset($filters['from'])) {
            $query->where('ended_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }

        if (isset($filters['to'])) {
            $query->where('ended_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        if (isset($filters['opponent'])) {
            $opponentId = $this->opponentId($filters['opponent']);

            if ($opponentId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($inner) use ($opponentId): void {
                    $inner->where('player1_id', $opponentId)
                        ->orWhere('player2_id', $opponentId);
                });
            }
        }

        return GameResource::collection(
            $query->orderByDesc('ended_at')->orderByDesc('id')->paginate($this->perPage($request)),
        );
    }

    /**
     * Participants may always see their game; everyone else only sees public
     * finished games.
     */
    public function show(Request $request, Game $game): GameResource
    {
        $isPublicFinished = $game->is_public
            && $game->status === GameStatus::Ended
            && in_array($game->type, [
                GameType::Casual,
                GameType::Ranked,
                GameType::Tournament,
            ], true);

        if (! $game->involves($request->user()) && ! $isPublicFinished) {
            throw new AuthorizationException('Não pode ver este jogo.');
        }

        return new GameResource($game->loadMissing(['player1', 'player2', 'winner']));
    }

    /**
     * Lab-era write routes are kept but explicitly locked: only the WebSocket
     * service writes games through /api/internal/games.
     */
    public function store(): never
    {
        $this->denyClientWrite();
    }

    public function update(Game $game): never
    {
        $this->denyClientWrite();
    }

    public function destroy(): never
    {
        $this->denyClientWrite();
    }

    private function denyClientWrite(): never
    {
        throw new AuthorizationException('Os jogos só podem ser escritos pelo servidor de jogo.');
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->query('per_page', 15), 1), 50);
    }

    private function opponentId(mixed $opponent): ?int
    {
        $value = is_string($opponent) ? trim($opponent) : '';

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        return User::query()->where('nickname', $value)->value('id');
    }
}
