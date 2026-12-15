<?php

use App\Exceptions\InsufficientBalanceException;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use App\TransactionStatus;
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

it('does not apply a pending deposit credit more than once', function () {
    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(25)->create();
    $service = app(WalletService::class);
    $pending = $service->recordPending($user, 90, TransactionType::Deposit);

    $first = $service->completePendingCredit($pending);
    $second = $service->completePendingCredit($pending);

    expect($first->id)->toBe($second->id)
        ->and($second->status)->toBe(TransactionStatus::Completed)
        ->and($second->balance_after)->toBe(115)
        ->and($service->balanceFor($user))->toBe(115)
        ->and($user->transactions()->count())->toBe(1);
});

it('reverses a pending withdrawal at most once', function () {
    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    $service = app(WalletService::class);
    $pending = $service->reserveDebit($user, 100, ['euro_value' => 9, 'fee' => 10]);

    $first = $service->reverseDebit($pending, 'Gateway rejeitou o levantamento.');
    $second = $service->reverseDebit($pending, 'Gateway rejeitou o levantamento.');

    expect($first->id)->toBe($second->id)
        ->and($second->type)->toBe(TransactionType::Reversal)
        ->and($second->balance_after)->toBe(100)
        ->and($service->balanceFor($user))->toBe(100)
        ->and($user->transactions()->where('type', TransactionType::Reversal)->count())->toBe(1);
});
