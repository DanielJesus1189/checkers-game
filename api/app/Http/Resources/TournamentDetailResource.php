<?php

namespace App\Http\Resources;

use App\GameStatus;
use App\Models\Tournament;
use App\TournamentMatchStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Tournament */
class TournamentDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status->value,
            'entry_fee' => $this->entry_fee,
            'max_players' => $this->max_players,
            'players_count' => $this->players->count(),
            'prize_scheme' => $this->prize_scheme,
            'pool' => $this->pool,
            'starts_at' => $this->starts_at?->toISOString(),
            'winner_id' => $this->winner_id,
            'players' => $this->players->map(fn ($tp) => [
                'user_id' => $tp->user_id,
                'nickname' => $tp->user?->nickname,
                'rank' => $tp->user?->rank,
                'seed' => $tp->seed,
                'eliminated_round' => $tp->eliminated_round,
            ])->values(),
            'bracket' => $this->matches->groupBy('round')->map(function ($matches, $round) {
                return [
                    'round' => (int) $round,
                    'matches' => $matches->map(fn ($m) => [
                        'id' => $m->id,
                        'position' => $m->position,
                        'player1' => $m->player1_id ? [
                            'id' => $m->player1_id,
                            'nickname' => $m->player1?->nickname,
                        ] : null,
                        'player2' => $m->player2_id ? [
                            'id' => $m->player2_id,
                            'nickname' => $m->player2?->nickname,
                        ] : null,
                        'winner_id' => $m->winner_id,
                        'status' => $m->status->value,
                        'rematch_count' => $m->rematch_count,
                        'game_uuid' => match ($m->status) {
                            TournamentMatchStatus::InProgress => $m->games
                                ->first(fn ($game): bool => $game->status === GameStatus::Playing)?->uuid,
                            TournamentMatchStatus::Finished => $m->games->first()?->uuid,
                            default => null,
                        },
                    ])->values(),
                ];
            })->values(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
