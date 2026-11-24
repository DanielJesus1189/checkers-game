<?php

namespace App\Http\Resources;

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
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            // Player 1 plays with the white pieces
            'player1' => $this->whenLoaded('player1', fn () => $this->player1 ? new UserResource($this->player1) : null),
            // Player 2 plays with the black pieces
            'player2' => $this->whenLoaded('player2', fn () => $this->player2 ? new UserResource($this->player2) : null),
            'winner' => $this->whenLoaded('winner', fn () => $this->winner ? new UserResource($this->winner) : null),
            'type' => $this->type,
            'status' => $this->status,
            'began_at' => $this->began_at,
            'ended_at' => $this->ended_at,
            'total_time' => $this->total_time,
            'player1_moves' => $this->player1_moves,
            'player2_moves' => $this->player2_moves,
            'end_reason' => $this->end_reason,
            'entry_fee' => $this->entry_fee,
            'prize' => $this->prize,
            'player1_rank_before' => $this->player1_rank_before,
            'player1_rank_after' => $this->player1_rank_after,
            'player2_rank_before' => $this->player2_rank_before,
            'player2_rank_after' => $this->player2_rank_after,
            'moves' => $this->moves,
            'is_public' => $this->is_public,
            'tournament_match_id' => $this->tournament_match_id,
        ];
    }
}
