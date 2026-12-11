<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Services\TournamentBracketService;
use App\TournamentMatchStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InternalTournamentController extends Controller
{
    public function __construct(private readonly TournamentBracketService $bracket) {}

    public function nextMatches(Tournament $tournament): JsonResponse
    {
        $matches = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('status', TournamentMatchStatus::Ready)
            ->with(['player1', 'player2'])
            ->orderBy('round')
            ->orderBy('position')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'round' => $m->round,
                'position' => $m->position,
                'player1' => $m->player1 ? ['id' => $m->player1->id, 'nickname' => $m->player1->nickname] : null,
                'player2' => $m->player2 ? ['id' => $m->player2->id, 'nickname' => $m->player2->nickname] : null,
            ]);

        return response()->json(['data' => $matches]);
    }

    public function linkGame(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        $request->validate([
            'game_uuid' => ['required', 'string', 'uuid'],
        ]);

        if ((int) $match->tournament_id !== (int) $tournament->id) {
            abort(404);
        }

        $game = Game::query()->where('uuid', $request->string('game_uuid')->toString())->first();
        if ($game === null) {
            throw ValidationException::withMessages(['game_uuid' => 'Jogo não encontrado.']);
        }

        // Idempotent: if already linked to this match, ok
        if ($game->tournament_match_id === $match->id) {
            return response()->json(['data' => ['match_id' => $match->id, 'game_uuid' => $game->uuid]], 200);
        }

        if ($match->status !== TournamentMatchStatus::Ready) {
            throw ValidationException::withMessages(['match' => 'A partida não está pronta.']);
        }

        $match->update([
            'status' => TournamentMatchStatus::InProgress,
        ]);
        $game->update([
            'tournament_match_id' => $match->id,
        ]);

        return response()->json(['data' => ['match_id' => $match->id, 'game_uuid' => $game->uuid]], 200);
    }

    public function walkover(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        $request->validate([
            'winner_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        if ((int) $match->tournament_id !== (int) $tournament->id) {
            abort(404);
        }

        if ($match->status === TournamentMatchStatus::Finished) {
            return response()->json(['data' => ['message' => 'já terminado']], 200);
        }

        $winnerId = (int) $request->input('winner_id');
        if ($winnerId !== (int) $match->player1_id && $winnerId !== (int) $match->player2_id) {
            throw ValidationException::withMessages(['winner_id' => 'O vencedor tem de ser um dos jogadores da partida.']);
        }

        // Use bracket service logic: simulate a win by calling finishMatch indirectly
        // For simplicity, mark finished and advance
        $match->load('tournament');
        $this->bracket->recordResult(new Game([
            'tournament_match_id' => $match->id,
            'winner_id' => $winnerId,
        ]), $settlement = []);

        return response()->json(['data' => ['match_id' => $match->id, 'winner_id' => $winnerId]], 200);
    }
}
