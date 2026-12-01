<?php

namespace App\Http\Resources;

use App\Models\Tournament;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Tournament */
class TournamentResource extends JsonResource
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
            'players_count' => $this->whenCounted('players', $this->players_count ?? $this->players()->count()),
            'prize_scheme' => $this->prize_scheme,
            'pool' => $this->pool,
            'starts_at' => $this->starts_at?->toISOString(),
            'winner_id' => $this->winner_id,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
