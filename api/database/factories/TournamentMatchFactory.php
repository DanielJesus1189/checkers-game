<?php

namespace Database\Factories;

use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\TournamentMatchStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TournamentMatch>
 */
class TournamentMatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tournament_id' => Tournament::factory(),
            'round' => 1,
            'position' => 1,
            'player1_id' => null,
            'player2_id' => null,
            'winner_id' => null,
            'status' => TournamentMatchStatus::Pending,
            'next_match_id' => null,
            'next_match_slot' => null,
            'rematch_count' => 0,
        ];
    }
}
