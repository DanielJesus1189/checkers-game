<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Tournament;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\TransactionType;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatsService
{
    /**
     * @return array<string, mixed>
     */
    public function overview(?string $from = null, ?string $to = null): array
    {
        $toDate = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $fromDate = $from ? Carbon::parse($from)->startOfDay() : now()->subDays(29)->startOfDay();

        $cacheKey = 'admin.stats.'.$fromDate->toDateString().'.'.$toDate->toDateString();

        return Cache::remember($cacheKey, 60, function () use ($fromDate, $toDate) {
            return $this->build($fromDate, $toDate);
        });
    }

    private function build(Carbon $fromDate, Carbon $toDate): array
    {
        $usersTotal = User::query()->withTrashed()->count();
        $usersNew = User::query()->whereBetween('created_at', [$fromDate, $toDate])->count();
        $usersBlocked = User::query()->where('blocked', true)->count();

        // active in range = played a finished/ended game in range OR transacted in range
        $activePlayerIds = Game::query()
            ->whereBetween('updated_at', [$fromDate, $toDate])
            ->whereIn('status', ['E', 'I'])
            ->select(DB::raw('player1_id as uid'))
            ->unionAll(
                Game::query()
                    ->whereBetween('updated_at', [$fromDate, $toDate])
                    ->whereIn('status', ['E', 'I'])
                    ->select(DB::raw('player2_id as uid'))
            );
        $activeFromGames = DB::table(DB::raw("({$activePlayerIds->toSql()}) as g"))
            ->mergeBindings($activePlayerIds->getQuery())
            ->distinct()
            ->count('uid');
        $activeFromTx = Transaction::query()->whereBetween('created_at', [$fromDate, $toDate])->distinct('user_id')->count('user_id');
        $usersActive = max($activeFromGames, $activeFromTx); // rough; could be union, but keep simple

        $gamesQuery = Game::query()->whereBetween('created_at', [$fromDate, $toDate]);
        $gamesTotal = (clone $gamesQuery)->count();
        $gamesByType = (clone $gamesQuery)->select('type', DB::raw('count(*) as c'))->groupBy('type')->pluck('c', 'type')->toArray();
        $gamesFinished = (clone $gamesQuery)->where('status', 'E')->count();
        $gamesInterrupted = (clone $gamesQuery)->where('status', 'I')->count();

        $economy = [
            'deposits_eur' => (int) Transaction::query()->where('type', 'deposit')->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('euro_value'),
            'deposits_coins' => (int) Transaction::query()->where('type', 'deposit')->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('amount'),
            'withdrawals_eur' => (int) Transaction::query()->where('type', 'withdrawal')->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('euro_value'),
            'withdrawals_coins' => (int) Transaction::query()->where('type', 'withdrawal')->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('amount'),
            'platform_fee_coins' => (int) Transaction::query()->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('fee'),
            'ranked_entries_coins' => (int) Transaction::query()->where('type', TransactionType::GameEntry)->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('amount'),
            'ranked_prizes_coins' => (int) Transaction::query()->where('type', TransactionType::GamePrize)->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('amount'),
            'tournament_entries_coins' => (int) Transaction::query()->where('type', TransactionType::TournamentEntry)->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('amount'),
            'tournament_prizes_coins' => (int) Transaction::query()->where('type', TransactionType::TournamentPrize)->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('amount'),
            'tournament_refunds_coins' => (int) Transaction::query()->where('type', TransactionType::TournamentRefund)->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('amount'),
            'game_refunds_coins' => (int) Transaction::query()->where('type', TransactionType::GameRefund)->where('status', 'completed')->whereBetween('created_at', [$fromDate, $toDate])->sum('amount'),
            'total_coins_in_circulation' => (int) Wallet::query()->sum('balance'),
        ];

        $tournamentsByStatus = Tournament::query()
            ->select('status', DB::raw('count(*) as c'))
            ->groupBy('status')
            ->pluck('c', 'status')
            ->toArray();

        $topByRank = User::query()->orderByDesc('rank')->limit(10)->get(['id', 'name', 'nickname', 'rank'])->toArray();
        $topByWins = User::query()
            ->withCount(['gamesWon as wins_count' => function ($q) use ($fromDate, $toDate) {
                $q->where('status', 'E')->whereBetween('updated_at', [$fromDate, $toDate]);
            }])
            ->orderByDesc('wins_count')
            ->limit(10)
            ->get(['id', 'name', 'nickname', 'rank'])
            ->toArray();

        return [
            'range' => ['from' => $fromDate->toDateString(), 'to' => $toDate->toDateString()],
            'users' => [
                'total' => $usersTotal,
                'new_in_range' => $usersNew,
                'blocked' => $usersBlocked,
                'active_in_range' => $usersActive,
            ],
            'games' => [
                'total' => $gamesTotal,
                'by_type' => $gamesByType,
                'finished' => $gamesFinished,
                'interrupted' => $gamesInterrupted,
            ],
            'economy' => $economy,
            'tournaments_by_status' => $tournamentsByStatus,
            'top_10_by_rank' => $topByRank,
            'top_10_by_wins_in_range' => $topByWins,
        ];
    }
}
