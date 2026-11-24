<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $beganAt = fake()->dateTimeBetween('-1 month', 'now');
        $totalTime = fake()->numberBetween(120, 1800);
        $endedAt = (clone $beganAt)->modify("+{$totalTime} seconds");

        return [
            'uuid' => (string) Str::uuid(),
            'player1_id' => User::factory(),
            'player2_id' => User::factory(),
            'winner_id' => null,
            'type' => fake()->randomElement(['C', 'R', 'B', 'T']),
            'status' => 'E',
            'began_at' => $beganAt,
            'ended_at' => $endedAt,
            'total_time' => $totalTime,
            'player1_moves' => fake()->numberBetween(5, 60),
            'player2_moves' => fake()->numberBetween(5, 60),
            'end_reason' => fake()->randomElement([
                'captured',
                'blocked',
                'resigned',
                'timeout',
                'draw_agreed',
            ]),
            'entry_fee' => 0,
            'prize' => 0,
            'player1_rank_before' => null,
            'player1_rank_after' => null,
            'player2_rank_before' => null,
            'player2_rank_after' => null,
            'moves' => [],
            'is_public' => true,
            'tournament_match_id' => null,
        ];
    }
}
