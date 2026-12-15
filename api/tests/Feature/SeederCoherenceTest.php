<?php

use App\Models\User;
use App\Services\SettingsService;
use App\Services\WalletService;
use App\TransactionType;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\WalletSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds wallets that match the transaction ledger', function () {
    $this->seed(DatabaseSeeder::class);

    $users = User::query()->with(['wallet', 'transactions'])->get();

    expect($users)->not->toBeEmpty();

    foreach ($users as $user) {
        $ledgerBalance = (int) $user->transactions->sum('amount');

        expect($user->wallet)->not->toBeNull()
            ->and((int) $user->wallet->balance)->toBe($ledgerBalance)
            ->and((int) $user->wallet->balance)->toBeGreaterThanOrEqual(0);

        $runningBalance = 0;
        foreach ($user->transactions()->orderBy('created_at')->orderBy('id')->get() as $transaction) {
            $runningBalance += (int) $transaction->amount;
            expect((int) $transaction->balance_after)->toBe($runningBalance);
        }
    }
});

it('does not reset wallet balances when demo wallets are seeded again', function () {
    $this->seed(DatabaseSeeder::class);
    $user = User::query()->where('email', 'test@example.com')->firstOrFail();
    $wallets = app(WalletService::class);
    $wallets->credit($user, 7, TransactionType::Deposit);
    $balanceBeforeReseed = $wallets->balanceFor($user);
    app(SettingsService::class)->put('exchange_rate', '20', 'integer');
    app(SettingsService::class)->put('fee_percent', '25', 'integer');

    $this->seed(WalletSeeder::class);

    expect($wallets->balanceFor($user))->toBe($balanceBeforeReseed);
});
