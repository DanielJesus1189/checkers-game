<?php

namespace Database\Factories;

use App\GameEndReason;
use App\GameStatus;
use App\GameType;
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
            'type' => GameType::Casual,
            'status' => GameStatus::Ended,
            'bot_level' => null,
            'began_at' => $beganAt,
            'ended_at' => $endedAt,
            'total_time' => $totalTime,
            'player1_moves' => fake()->numberBetween(5, 60),
            'player2_moves' => fake()->numberBetween(5, 60),
            'end_reason' => GameEndReason::DrawAgreed,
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

    public function casual(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => GameType::Casual,
            'entry_fee' => 0,
            'prize' => 0,
        ]);
    }

    public function ranked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => GameType::Ranked,
            'entry_fee' => 5,
            'is_public' => true,
        ]);
    }

    public function bot(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => GameType::Bot,
            'bot_level' => fake()->randomElement(['easy', 'medium', 'hard']),
            'player2_id' => null,
            'entry_fee' => 0,
            'prize' => 0,
        ]);
    }

    public function tournament(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => GameType::Tournament,
            'entry_fee' => 0,
            'prize' => 0,
            'is_public' => true,
        ]);
    }

    public function finished(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Ended,
        ]);
    }

    public function playing(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Playing,
            'ended_at' => null,
            'winner_id' => null,
            'end_reason' => null,
        ]);
    }

    public function interrupted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Interrupted,
            'winner_id' => null,
            'end_reason' => GameEndReason::Abandoned,
        ]);
    }

    public function draw(): static
    {
        return $this->state(fn (array $attributes): array => [
            'winner_id' => null,
            'end_reason' => GameEndReason::DrawAgreed,
        ]);
    }

    public function wonBy(User $winner): static
    {
        return $this->state(fn (array $attributes): array => [
            'winner_id' => $winner->id,
            'end_reason' => GameEndReason::Captured,
        ]);
    }

    public function withGuests(): static
    {
        return $this->state(fn (array $attributes): array => [
            'player1_id' => null,
            'player2_id' => null,
            'winner_id' => null,
        ]);
    }
}
