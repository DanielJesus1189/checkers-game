<?php

namespace App\Http\Controllers;

use App\GameStatus;
use App\GameType;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentMatch;
use App\Models\TournamentPlayer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TournamentBracketService;
use App\Services\WalletService;
use App\TournamentMatchStatus;
use App\TournamentStatus;
use App\TransactionType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InternalTournamentController extends Controller
{
    public function __construct(
        private readonly TournamentBracketService $bracket,
        private readonly WalletService $wallets,
    ) {}

    public function nextMatches(Tournament $tournament): JsonResponse
    {
        $players = TournamentPlayer::query()
            ->where('tournament_id', $tournament->id)
            ->with('user')
            ->get()
            ->keyBy('user_id');

        $matches = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->whereIn('status', [TournamentMatchStatus::Ready, TournamentMatchStatus::InProgress])
            ->with(['player1', 'player2', 'games'])
            ->orderBy('round')
            ->orderBy('position')
            ->get()
            ->map(fn (TournamentMatch $match): array => [
                'id' => $match->id,
                'round' => $match->round,
                'position' => $match->position,
                'status' => $match->status->value,
                'winner_id' => $match->winner_id,
                'rematch_count' => $match->rematch_count,
                'game_uuid' => $match->status === TournamentMatchStatus::InProgress
                    ? $match->games->first(fn (Game $game): bool => $game->status === GameStatus::Playing)?->uuid
                    : null,
                'checkin_deadline_at' => null,
                'player1' => $this->playerData($match->player1, $players->get($match->player1_id)),
                'player2' => $this->playerData($match->player2, $players->get($match->player2_id)),
            ]);

        return response()->json(['data' => [
            'tournament' => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'status' => $tournament->status->value,
                'max_players' => $tournament->max_players,
                'entry_fee' => $tournament->entry_fee,
                'pool' => $tournament->pool,
                'winner_id' => $tournament->winner_id,
                'prize_scheme' => $tournament->prize_scheme,
            ],
            'players' => $players->map(fn (TournamentPlayer $player): array => [
                'user_id' => $player->user_id,
                'nickname' => $player->user?->nickname,
                'rank' => $player->user?->rank,
                'seed' => $player->seed,
                'eliminated_round' => $player->eliminated_round,
            ])->values(),
            'matches' => $matches,
        ]]);
    }

    public function tournamentEvents(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'after_id' => ['sometimes', 'integer', 'min:0'],
        ]);

        $events = TournamentEvent::query()
            ->where('id', '>', (int) ($validated['after_id'] ?? 0))
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'tournament_id', 'type', 'payload', 'created_at']);

        return response()->json(['data' => $events]);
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

        return DB::transaction(function () use ($game, $match): JsonResponse {
            $lockedMatch = TournamentMatch::query()->lockForUpdate()->findOrFail($match->id);
            $lockedGame = Game::query()->lockForUpdate()->findOrFail($game->id);

            if ((int) $lockedGame->tournament_match_id === (int) $lockedMatch->id
                && $lockedMatch->status === TournamentMatchStatus::InProgress
                && $lockedGame->status === GameStatus::Playing) {
                return response()->json(['data' => [
                    'match_id' => $lockedMatch->id,
                    'game_uuid' => $lockedGame->uuid,
                    'status' => $lockedMatch->status->value,
                ]]);
            }

            if ($lockedGame->type !== GameType::Tournament
                || $lockedGame->status !== GameStatus::Playing
                || (int) $lockedGame->player1_id !== (int) $lockedMatch->player1_id
                || (int) $lockedGame->player2_id !== (int) $lockedMatch->player2_id
                || ! $lockedGame->is_public
                || $lockedMatch->status !== TournamentMatchStatus::Ready
                || $lockedGame->tournament_match_id !== null) {
                abort(409, 'A partida já não está disponível para associar a este jogo.');
            }

            $lockedMatch->update(['status' => TournamentMatchStatus::InProgress]);
            $lockedGame->update(['tournament_match_id' => $lockedMatch->id]);

            return response()->json(['data' => [
                'match_id' => $lockedMatch->id,
                'game_uuid' => $lockedGame->uuid,
                'status' => TournamentMatchStatus::InProgress->value,
            ]]);
        }, 3);
    }

    public function walkover(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        $validated = $request->validate([
            'winner_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        if ((int) $match->tournament_id !== (int) $tournament->id) {
            abort(404);
        }

        return DB::transaction(function () use ($tournament, $match, $validated): JsonResponse {
            $lockedTournament = Tournament::query()->lockForUpdate()->findOrFail($tournament->id);
            $lockedMatch = TournamentMatch::query()->lockForUpdate()->findOrFail($match->id);

            if ((int) $lockedMatch->tournament_id !== (int) $lockedTournament->id) {
                abort(404);
            }

            if ($lockedMatch->status === TournamentMatchStatus::Finished) {
                return response()->json(['data' => $this->walkoverResult($lockedTournament, $lockedMatch)]);
            }

            if ($lockedTournament->status !== TournamentStatus::InProgress
                || $lockedMatch->status !== TournamentMatchStatus::Ready) {
                abort(409, 'A partida não está pronta para uma vitória por falta de comparência.');
            }

            $winnerId = (int) $validated['winner_id'];
            if (! in_array($winnerId, [(int) $lockedMatch->player1_id, (int) $lockedMatch->player2_id], true)) {
                throw ValidationException::withMessages([
                    'winner_id' => 'O vencedor tem de ser um dos jogadores da partida.',
                ]);
            }

            $settlement = [];
            $this->bracket->recordWalkover($lockedMatch, $lockedTournament, $winnerId, $settlement);

            $lockedMatch->refresh();
            $lockedTournament->refresh();

            $result = $this->walkoverResult($lockedTournament, $lockedMatch);
            $result['settlement'] = array_merge(
                $result['settlement'],
                $settlement,
                ['tournament' => $result['settlement']['tournament']],
            );

            return response()->json(['data' => $result]);
        }, 3);
    }

    /**
     * @return array<string, mixed>
     */
    private function playerData(?User $user, ?TournamentPlayer $entry): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id' => $user->id,
            'nickname' => $user->nickname,
            'rank' => $user->rank,
            'seed' => $entry?->seed,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function walkoverResult(Tournament $tournament, TournamentMatch $match): array
    {
        $prizes = Transaction::query()
            ->where('tournament_id', $tournament->id)
            ->where('type', TransactionType::TournamentPrize)
            ->where('idempotency_key', 'like', '%:tournament-prize-'.$match->id.':'.$tournament->id)
            ->get(['user_id', 'amount'])
            ->map(fn (Transaction $transaction): array => [
                'user_id' => $transaction->user_id,
                'amount' => $transaction->amount,
            ])
            ->all();

        $player1Won = (int) $match->player1_id === (int) $match->winner_id;
        $result = $match->status !== TournamentMatchStatus::Finished
            ? 'unknown'
            : ($player1Won
                ? ($tournament->status === TournamentStatus::Finished ? 'champion' : 'advanced')
                : 'eliminated');

        return [
            'match_id' => $match->id,
            'winner_id' => $match->winner_id,
            'status' => $match->status->value,
            'tournament' => [
                'id' => $tournament->id,
                'status' => $tournament->status->value,
                'winner_id' => $tournament->winner_id,
            ],
            'settlement' => [
                'winner_id' => $match->winner_id,
                'tournament_prizes' => $prizes,
                'tournament' => [
                    'tournament_id' => $tournament->id,
                    'match_id' => $match->id,
                    'status' => $tournament->status->value,
                    'champion_id' => $tournament->winner_id,
                    'match_winner_id' => $match->winner_id,
                    'round' => $match->round,
                    'rematch_count' => $match->rematch_count,
                    'tournament_prizes' => $prizes,
                    'result' => $result,
                ],
                'balances' => TournamentPlayer::query()
                    ->where('tournament_id', $tournament->id)
                    ->whereIn('user_id', array_filter([$match->player1_id, $match->player2_id]))
                    ->with('user')
                    ->get()
                    ->map(fn (TournamentPlayer $entry): array => [
                        'user_id' => $entry->user_id,
                        'balance' => $entry->user ? $this->wallets->balanceFor($entry->user) : null,
                    ])->values()->all(),
            ],
        ];
    }
}
