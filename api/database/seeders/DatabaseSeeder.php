<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\User;
use App\UserRole;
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

        $players = [
            ['name' => 'Ana Silva', 'nickname' => 'ana-silva', 'email' => 'ana.silva@example.com', 'rank' => 1240],
            ['name' => 'Bruno Costa', 'nickname' => 'bruno-costa', 'email' => 'bruno.costa@example.com', 'rank' => 1050],
            ['name' => 'Carla Sousa', 'nickname' => 'carla-sousa', 'email' => 'carla.sousa@example.com', 'rank' => 1330],
            ['name' => 'Diogo Martins', 'nickname' => 'diogo-martins', 'email' => 'diogo.martins@example.com', 'rank' => 980],
            ['name' => 'Elisa Ferreira', 'nickname' => 'elisa-ferreira', 'email' => 'elisa.ferreira@example.com', 'rank' => 1175],
            ['name' => 'Filipe Almeida', 'nickname' => 'filipe-almeida', 'email' => 'filipe.almeida@example.com', 'rank' => 890],
            ['name' => 'Gabriela Pinto', 'nickname' => 'gabriela-pinto', 'email' => 'gabriela.pinto@example.com', 'rank' => 1420],
            ['name' => 'Hugo Rodrigues', 'nickname' => 'hugo-rodrigues', 'email' => 'hugo.rodrigues@example.com', 'rank' => 1000],
            ['name' => 'Ines Carvalho', 'nickname' => 'ines-carvalho', 'email' => 'ines.carvalho@example.com', 'rank' => 1285],
            ['name' => 'Joao Ribeiro', 'nickname' => 'joao-ribeiro', 'email' => 'joao.ribeiro@example.com', 'rank' => 1100],
            ['name' => 'Katia Lopes', 'nickname' => 'katia-lopes', 'email' => 'katia.lopes@example.com', 'rank' => 950],
            ['name' => 'Luis Gomes', 'nickname' => 'luis-gomes', 'email' => 'luis.gomes@example.com', 'rank' => 1375],
            ['name' => 'Maria Teixeira', 'nickname' => 'maria-teixeira', 'email' => 'maria.teixeira@example.com', 'rank' => 1010],
            ['name' => 'Nuno Moreira', 'nickname' => 'nuno-moreira', 'email' => 'nuno.moreira@example.com', 'rank' => 1190],
            ['name' => 'Olga Fernandes', 'nickname' => 'olga-fernandes', 'email' => 'olga.fernandes@example.com', 'rank' => 860],
            ['name' => 'Pedro Santos', 'nickname' => 'pedro-santos', 'email' => 'pedro.santos@example.com', 'rank' => 1260],
            ['name' => 'Rita Nunes', 'nickname' => 'rita-nunes', 'email' => 'rita.nunes@example.com', 'rank' => 1075],
            ['name' => 'Tiago Oliveira', 'nickname' => 'tiago-oliveira', 'email' => 'tiago.oliveira@example.com', 'rank' => 930],
            ['name' => 'Vera Correia', 'nickname' => 'vera-correia', 'email' => 'vera.correia@example.com', 'rank' => 1310],
        ];

        foreach ($players as $player) {
            User::factory()->create($player);
        }

        User::factory()->blocked()->create([
            'name' => 'Blocked Player',
            'nickname' => 'blocked-player',
            'email' => 'blocked@example.com',
            'rank' => 1000,
        ]);

        $this->call([
            SettingsSeeder::class,
            WalletSeeder::class,
        ]);

        $activePlayers = User::query()
            ->where('role', UserRole::Player->value)
            ->where('blocked', false)
            ->get();

        for ($i = 0; $i < 15; $i++) {
            $player1 = $activePlayers->random();
            $player2 = $activePlayers->where('id', '!=', $player1->id)->random();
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
