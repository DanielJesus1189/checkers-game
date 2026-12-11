<?php

namespace Database\Seeders;

use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\User;
use App\TournamentStatus;
use Illuminate\Database\Seeder;

class TournamentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::query()->where('role', 'A')->first();
        $players = User::query()
            ->where('role', 'U')
            ->where('blocked', false)
            ->orderBy('id')
            ->limit(16)
            ->get()
            ->values();

        if ($players->count() < 8) {
            return;
        }

        $open = Tournament::query()->firstOrCreate(
            ['name' => 'Taça Aberta de Damas'],
            [
                'status' => TournamentStatus::Open,
                'entry_fee' => 10,
                'max_players' => 8,
                'prize_scheme' => ['quarterfinal' => 5, 'semifinal' => 10, 'champion' => 60],
                'pool' => 0,
                'starts_at' => now()->addDays(2),
                'created_by' => $admin?->id,
                'winner_id' => null,
            ],
        );

        foreach ($players->take(6) as $index => $player) {
            TournamentPlayer::query()->firstOrCreate([
                'tournament_id' => $open->id,
                'user_id' => $player->id,
            ], [
                'seed' => $index + 1,
            ]);
        }

        $open->update(['pool' => $open->players()->count() * $open->entry_fee]);

        $inProgress = Tournament::query()->firstOrCreate(
            ['name' => 'Mestres das Damas'],
            [
                'status' => TournamentStatus::InProgress,
                'entry_fee' => 10,
                'max_players' => 4,
                'prize_scheme' => ['semifinal' => 30, 'champion' => 70],
                'pool' => 40,
                'starts_at' => now()->subHour(),
                'created_by' => $admin?->id,
                'winner_id' => null,
            ],
        );

        foreach ($players->slice(4, 4) as $index => $player) {
            TournamentPlayer::query()->firstOrCreate([
                'tournament_id' => $inProgress->id,
                'user_id' => $player->id,
            ], [
                'seed' => $index + 1,
            ]);
        }

        Tournament::query()->firstOrCreate(
            ['name' => 'Campeonato de Damas de Outono'],
            [
                'status' => TournamentStatus::Finished,
                'entry_fee' => 10,
                'max_players' => 4,
                'prize_scheme' => ['semifinal' => 30, 'champion' => 70],
                'pool' => 40,
                'starts_at' => now()->subDays(5),
                'created_by' => $admin?->id,
                'winner_id' => $players->get(8)?->id,
            ],
        );
    }
}
