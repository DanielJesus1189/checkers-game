<?php

namespace App\Http\Resources;

use App\GameStatus;
use App\GameType;
use App\Models\Game;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Game $game */
        $game = $this->resource;
        $viewer = $request->user();
        $participates = $game->involves($viewer);
        $viewerSide = $this->viewerSide($game, $viewer);

        return [
            'id' => $game->id,
            'uuid' => $game->uuid,
            'player1' => $this->whenLoaded('player1', fn () => $this->playerSummary($game->player1)),
            'player2' => $this->whenLoaded('player2', fn () => $this->playerSummary($game->player2)),
            'winner' => $this->whenLoaded('winner', fn () => $this->playerSummary($game->winner)),
            'winner_id' => $game->winner_id,
            'opponent' => $this->when(
                $participates && $viewerSide !== null,
                fn () => $this->playerSummary($viewerSide === 'player1' ? $game->player2 : $game->player1),
            ),
            'type' => $game->type?->value,
            'status' => $game->status?->value,
            'end_reason' => $game->end_reason?->value,
            'is_public' => $game->is_public,
            'bot_level' => $game->bot_level,
            'began_at' => $game->began_at,
            'ended_at' => $game->ended_at,
            'duration_seconds' => (int) $game->total_time,
            'player1_moves' => $game->player1_moves,
            'player2_moves' => $game->player2_moves,
            'moves' => $game->moves ?? [],
            'entry_fee' => $game->entry_fee,
            'prize' => $game->prize,
            'ranks' => [
                'player1_before' => $game->player1_rank_before,
                'player1_after' => $game->player1_rank_after,
                'player2_before' => $game->player2_rank_before,
                'player2_after' => $game->player2_rank_after,
            ],
            'your_result' => $this->when($participates && $game->status === GameStatus::Ended, function () use ($game, $viewer): string {
                if ($game->winner_id === null) {
                    if ($game->type === GameType::Bot) {
                        return $game->end_reason?->isDraw() ? 'draw' : 'lost';
                    }

                    return 'draw';
                }

                return $game->winner_id === $viewer?->id ? 'won' : 'lost';
            }),
            'your_rank_change' => $this->when($participates && $viewerSide !== null && $game->{$viewerSide.'_rank_before'} !== null, function () use ($game, $viewerSide): int {
                return (int) $game->{$viewerSide.'_rank_after'} - (int) $game->{$viewerSide.'_rank_before'};
            }),
            'your_prize' => $this->when($participates && $game->status === GameStatus::Ended && $game->type === GameType::Ranked, function () use ($game, $viewer): int {
                if ($game->winner_id === null) {
                    return $game->entry_fee;
                }

                return $game->winner_id === $viewer?->id ? $game->prize : 0;
            }),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function playerSummary(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id' => $user->id,
            'nickname' => $user->nickname,
            'photo_url' => $user->photo_url,
        ];
    }

    private function viewerSide(Game $game, ?User $viewer): ?string
    {
        if ($viewer === null) {
            return null;
        }

        return match (true) {
            $game->player1_id === $viewer->id => 'player1',
            $game->player2_id === $viewer->id => 'player2',
            default => null,
        };
    }
}
