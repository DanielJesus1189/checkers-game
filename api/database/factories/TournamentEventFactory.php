<?php

namespace Database\Factories;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TournamentEvent>
 */
class TournamentEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tournament_id' => Tournament::factory(),
            'type' => 'started',
            'payload' => [],
            'created_at' => now(),
        ];
    }
}
