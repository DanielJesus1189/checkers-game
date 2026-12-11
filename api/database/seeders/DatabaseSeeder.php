<?php

namespace Database\Seeders;

use App\AdminAction;
use App\Models\AdminLog;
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
            'name' => 'Administrador Checkers',
            'nickname' => 'admin',
            'email' => 'admin@example.com',
            'rank' => 1200,
        ]);

        User::factory()->create([
            'name' => 'Utilizador de teste',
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
            ['name' => 'Inês Carvalho', 'nickname' => 'ines-carvalho', 'email' => 'ines.carvalho@example.com', 'rank' => 1285],
            ['name' => 'João Ribeiro', 'nickname' => 'joao-ribeiro', 'email' => 'joao.ribeiro@example.com', 'rank' => 1100],
            ['name' => 'Kátia Lopes', 'nickname' => 'katia-lopes', 'email' => 'katia.lopes@example.com', 'rank' => 950],
            ['name' => 'Luís Gomes', 'nickname' => 'luis-gomes', 'email' => 'luis.gomes@example.com', 'rank' => 1375],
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

        $admin = User::query()->where('email', 'admin@example.com')->first();
        $blocked = User::factory()->blocked()->create([
            'name' => 'Jogador bloqueado',
            'nickname' => 'blocked-player',
            'email' => 'blocked@example.com',
            'rank' => 1000,
            'blocked_reason' => 'Demonstração: violação das regras de utilização',
            'blocked_by' => $admin?->id,
            'blocked_at' => now(),
        ]);

        $deletedUser = User::factory()->create([
            'name' => 'Jogador eliminado',
            'nickname' => 'deleted-player',
            'email' => 'deleted@example.com',
            'rank' => 1000,
            'admin_note' => 'Registo de demonstração removido para testes',
        ]);
        $deletedUser->delete();

        // Seed a few admin logs
        if ($admin) {
            AdminLog::query()->create([
                'admin_id' => $admin->id,
                'action' => AdminAction::UserBlocked->value,
                'target_type' => 'user',
                'target_id' => $blocked->id,
                'details' => ['reason' => $blocked->blocked_reason],
                'ip' => '127.0.0.1',
                'created_at' => now(),
            ]);
            AdminLog::query()->create([
                'admin_id' => $admin->id,
                'action' => AdminAction::UserDeleted->value,
                'target_type' => 'user',
                'target_id' => $deletedUser->id,
                'details' => null,
                'ip' => '127.0.0.1',
                'created_at' => now(),
            ]);
        }

        $this->call([
            SettingsSeeder::class,
            WalletSeeder::class,
            GameSeeder::class,
            TournamentSeeder::class,
        ]);
    }
}
