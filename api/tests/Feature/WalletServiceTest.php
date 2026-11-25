<?php

use App\Exceptions\InsufficientBalanceException;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use App\TransactionType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('records balance_after for every balance change and reverses debits atomically', function () {
    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();

    $service = app(WalletService::class);

    $credit = $service->credit($user, 90, TransactionType::Deposit, ['euro_value' => 10]);

    expect($credit->balance_after)->toBe(190)
        ->and($service->balanceFor($user))->toBe(190);

    $debit = $service->reserveDebit($user, 100);

    expect($debit->balance_after)->toBe(90)
        ->and($service->balanceFor($user))->toBe(90);

    $reversal = $service->reverseDebit($debit, 'Gateway rejected the withdrawal.');

    expect($reversal->balance_after)->toBe(190)
        ->and($reversal->fee)->toBe(0)
        ->and($service->balanceFor($user))->toBe(190);

    expect($credit->fresh()->status->value)->toBe('completed')
        ->and($debit->fresh()->status->value)->toBe('failed');
});

it('scopes idempotency keys by user', function () {
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();
    $service = app(WalletService::class);

    $transaction = $service->recordPending(
        $firstUser,
        90,
        TransactionType::Deposit,
        [],
        'deposit-key',
    );

    expect($service->findByIdempotencyKey($firstUser, 'deposit-key')?->id)->toBe($transaction->id)
        ->and($service->findByIdempotencyKey($secondUser, 'deposit-key'))->toBeNull();
});

it('refuses to debit below zero', function () {
    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(50)->create();

    expect(fn () => app(WalletService::class)->reserveDebit($user, 100))
        ->toThrow(InsufficientBalanceException::class);

    expect(app(WalletService::class)->balanceFor($user))->toBe(50);
});
