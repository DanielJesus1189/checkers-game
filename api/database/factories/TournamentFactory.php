<?php

namespace Database\Factories;

use App\Models\Tournament;
use App\Models\User;
use App\TournamentStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tournament>
 */
class TournamentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $maxPlayers = fake()->randomElement([4, 8, 16]);

        return [
            'name' => fake()->words(3, true).' Tournament',
            'status' => TournamentStatus::Open,
            'entry_fee' => 10,
            'max_players' => $maxPlayers,
            'prize_scheme' => $this->defaultPrizeScheme($maxPlayers),
            'pool' => 0,
            'starts_at' => now()->addDay(),
            'created_by' => User::factory()->admin(),
            'winner_id' => null,
        ];
    }

    public function open(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TournamentStatus::Open,
            'winner_id' => null,
        ]);
    }

    public function inProgress(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TournamentStatus::InProgress,
            'winner_id' => null,
        ]);
    }

    public function finished(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TournamentStatus::Finished,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TournamentStatus::Cancelled,
        ]);
    }

    /**
     * @return array<string, float>
     */
    private function defaultPrizeScheme(int $maxPlayers): array
    {
        if ($maxPlayers === 4) {
            return [
                'semifinal' => 15,
                'champion' => 70,
            ];
        }

        if ($maxPlayers === 16) {
            return [
                'round1' => 2.5,
                'quarterfinal' => 2.5,
                'semifinal' => 5,
                'champion' => 60,
            ];
        }

        // default 8
        return [
            'quarterfinal' => 5,
            'semifinal' => 10,
            'champion' => 60,
        ];
    }
}
