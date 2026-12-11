<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const USER_NAMES = [
        ['admin@example.com', 'Checkers Admin', 'Administrador Checkers'],
        ['test@example.com', 'Test User', 'Utilizador de teste'],
        ['ines.carvalho@example.com', 'Ines Carvalho', 'Inês Carvalho'],
        ['joao.ribeiro@example.com', 'Joao Ribeiro', 'João Ribeiro'],
        ['katia.lopes@example.com', 'Katia Lopes', 'Kátia Lopes'],
        ['luis.gomes@example.com', 'Luis Gomes', 'Luís Gomes'],
        ['blocked@example.com', 'Blocked Player', 'Jogador bloqueado'],
        ['deleted@example.com', 'Deleted Player', 'Jogador eliminado'],
    ];

    private const TOURNAMENT_NAMES = [
        ['Dama Cup Open', 'Taça Aberta de Damas'],
        ['Masters of Checkers', 'Mestres das Damas'],
        ['Autumn Checkers Championship', 'Campeonato de Damas de Outono'],
    ];

    public function up(): void
    {
        $this->translateUserNames();
        $this->translateTournamentNames();
        $this->translateDemoNotes();
    }

    public function down(): void
    {
        $this->translateUserNames(reverse: true);
        $this->translateTournamentNames(reverse: true);
        $this->translateDemoNotes(reverse: true);
    }

    private function translateUserNames(bool $reverse = false): void
    {
        foreach (self::USER_NAMES as [$email, $englishName, $portugueseName]) {
            DB::table('users')
                ->where('email', $email)
                ->where('name', $reverse ? $portugueseName : $englishName)
                ->update(['name' => $reverse ? $englishName : $portugueseName]);
        }
    }

    private function translateTournamentNames(bool $reverse = false): void
    {
        foreach (self::TOURNAMENT_NAMES as [$englishName, $portugueseName]) {
            DB::table('tournaments')
                ->where('name', $reverse ? $portugueseName : $englishName)
                ->update(['name' => $reverse ? $englishName : $portugueseName]);
        }
    }

    private function translateDemoNotes(bool $reverse = false): void
    {
        $blockedReason = $reverse
            ? 'Demonstração: violação das regras de utilização'
            : 'Seeded: policy violation (demo)';
        $translatedBlockedReason = $reverse
            ? 'Seeded: policy violation (demo)'
            : 'Demonstração: violação das regras de utilização';
        $adminNote = $reverse
            ? 'Registo de demonstração removido para testes'
            : 'Seeded note: removed for testing';
        $translatedAdminNote = $reverse
            ? 'Seeded note: removed for testing'
            : 'Registo de demonstração removido para testes';

        DB::table('users')
            ->where('email', 'blocked@example.com')
            ->where('blocked_reason', $blockedReason)
            ->update(['blocked_reason' => $translatedBlockedReason]);

        DB::table('users')
            ->where('email', 'deleted@example.com')
            ->where('admin_note', $adminNote)
            ->update(['admin_note' => $translatedAdminNote]);

        $blockedUserId = DB::table('users')->where('email', 'blocked@example.com')->value('id');

        if ($blockedUserId !== null) {
            DB::table('admin_logs')
                ->where('action', 'user_blocked')
                ->where('target_type', 'user')
                ->where('target_id', $blockedUserId)
                ->whereJsonContains('details', ['reason' => $blockedReason])
                ->update([
                    'details' => json_encode(
                        ['reason' => $translatedBlockedReason],
                        JSON_THROW_ON_ERROR,
                    ),
                ]);
        }
    }
};
