<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlayerProfileResource extends JsonResource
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
            'nickname' => $this->nickname,
            'photo_url' => $this->photo_url,
            'rank' => (int) $this->rank,
            'position' => (int) $this->leaderboard_position,
            'games_played' => (int) $this->games_played,
            'wins' => (int) $this->wins,
            'draws' => (int) $this->draws,
            'losses' => (int) $this->losses,
            'win_rate' => (float) $this->win_rate,
        ];
    }
}
