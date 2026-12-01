<?php

namespace Database\Factories;

use App\AdminAction;
use App\Models\AdminLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminLog>
 */
class AdminLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'admin_id' => User::factory()->admin(),
            'action' => AdminAction::UserNoteUpdated->value,
            'target_type' => 'user',
            'target_id' => 1,
            'details' => null,
            'ip' => fake()->ipv4(),
            'created_at' => now(),
        ];
    }
}
