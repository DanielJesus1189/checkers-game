<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->admin()->create([
            'name' => 'Checkers Admin',
            'nickname' => 'admin',
            'email' => 'admin@example.com',
            'rank' => 1200,
        ]);

        User::factory()->create([
            'name' => 'Test User',
            'nickname' => 'test',
            'email' => 'test@example.com',
            'rank' => 1000,
        ]);

        User::factory(10)->create();

        $players = User::query()->where('role', 'player')->get();

        for ($i = 0; $i < 15; $i++) {
            $player1 = $players->random();
            $player2 = $players->where('id', '!=', $player1->id)->random();
            $isDraw = fake()->boolean(20);

            Game::factory()->create([
                'player1_id' => $player1->id,
                'player2_id' => $player2->id,
                'winner_id' => $isDraw ? null : fake()->randomElement([$player1->id, $player2->id]),
                'end_reason' => $isDraw ? 'draw_agreed' : fake()->randomElement(['captured', 'blocked', 'resigned', 'timeout']),
            ]);
        }
    }
}
