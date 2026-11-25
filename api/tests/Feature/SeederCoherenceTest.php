<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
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
    }
});
