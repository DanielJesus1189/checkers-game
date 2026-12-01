<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaderboardEntryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'position' => (int) $this->leaderboard_position,
            'id' => $this->id,
            'nickname' => $this->nickname,
            'photo_url' => $this->photo_url,
            'rank' => (int) $this->rank,
            'games' => (int) ($this->games_count ?? 0),
            'wins' => (int) ($this->wins_count ?? 0),
        ];
    }
}
