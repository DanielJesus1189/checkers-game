<?php

namespace Database\Factories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->snakeCase(),
            'value' => (string) fake()->numberBetween(1, 100),
            'type' => 'integer',
        ];
    }

    public function string(): static
    {
        return $this->state(fn (array $attributes): array => [
            'value' => fake()->word(),
            'type' => 'string',
        ]);
    }
}
