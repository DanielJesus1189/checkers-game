<?php

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use App\TransactionStatus;
use App\TransactionType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('uses current transaction columns for ledger filters, export and reconciliation', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(78)->create();
    $deposit = Transaction::factory()->for($user)->create([
        'type' => TransactionType::Deposit,
        'amount' => 90,
        'fee' => 10,
        'euro_value' => 10,
        'balance_after' => 90,
        'created_at' => now()->subDay(),
    ]);
    $withdrawal = Transaction::factory()->for($user)->withdrawal()->create([
        'amount' => -12,
        'fee' => 2,
        'euro_value' => 1,
        'balance_after' => 78,
        'created_at' => now(),
    ]);
    Sanctum::actingAs($admin);

    $this->getJson('/api/admin/ledger?type=withdrawal&amount_min=-20&amount_max=0')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $withdrawal->id)
        ->assertJsonPath('data.0.amount', -12)
        ->assertJsonPath('data.0.euro_value', 1)
        ->assertJsonPath('data.0.fee', 2)
        ->assertJsonPath('totals.credits', 0)
        ->assertJsonPath('totals.debits', 12)
        ->assertJsonPath('totals.fees', 2);

    $csv = $this->get('/api/admin/ledger/export?type=withdrawal')->assertOk()->getContent();
    expect($csv)->toContain("\n{$withdrawal->id},");
    expect($csv)->not->toContain("\n{$deposit->id},");

    $this->getJson('/api/admin/ledger/reconciliation')
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonCount(0, 'inconsistencies')
        ->assertJsonCount(0, 'pending_transactions');
});

it('reports pending gateway transactions without counting pending deposits as credits', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Transaction::factory()->for($user)->create([
        'type' => TransactionType::Deposit,
        'status' => TransactionStatus::Completed,
        'amount' => 100,
        'fee' => 0,
        'euro_value' => 10,
        'balance_after' => 100,
        'created_at' => now()->subMinutes(3),
    ]);
    $pendingWithdrawal = app(WalletService::class)->reserveDebit($user, 100, [
        'fee' => 0,
        'euro_value' => 9,
    ]);
    $pendingDeposit = Transaction::factory()->for($user)->pending()->create([
        'type' => TransactionType::Deposit,
        'amount' => 90,
        'balance_after' => 0,
    ]);
    Sanctum::actingAs($admin);

    $this->getJson('/api/admin/ledger/reconciliation')
        ->assertOk()
        ->assertJsonPath('ok', false)
        ->assertJsonCount(0, 'inconsistencies')
        ->assertJsonCount(2, 'pending_transactions')
        ->assertJsonFragment(['id' => $pendingWithdrawal->id, 'type' => 'withdrawal'])
        ->assertJsonFragment(['id' => $pendingDeposit->id, 'type' => 'deposit']);
});

it('calculates dashboard financial totals from the actual transaction schema', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(78)->create();
    Transaction::factory()->for($user)->create([
        'type' => TransactionType::Deposit,
        'amount' => 90,
        'fee' => 10,
        'euro_value' => 10,
        'balance_after' => 90,
    ]);
    Transaction::factory()->for($user)->withdrawal()->create([
        'amount' => -12,
        'fee' => 2,
        'euro_value' => 1,
        'balance_after' => 78,
        'created_at' => now()->addSecond(),
    ]);
    Transaction::factory()->for($user)->create([
        'type' => TransactionType::GameEntry,
        'amount' => -5,
        'balance_after' => 73,
        'fee' => 0,
        'euro_value' => null,
        'payment_type' => null,
        'payment_reference' => null,
        'created_at' => now()->addSeconds(2),
    ]);
    Transaction::factory()->for($user)->create([
        'type' => TransactionType::GamePrize,
        'amount' => 5,
        'balance_after' => 78,
        'fee' => 0,
        'euro_value' => null,
        'payment_type' => null,
        'payment_reference' => null,
        'created_at' => now()->addSeconds(3),
    ]);
    Transaction::factory()->for($user)->create([
        'type' => TransactionType::TournamentEntry,
        'amount' => -10,
        'balance_after' => 68,
        'fee' => 0,
        'euro_value' => null,
        'payment_type' => null,
        'payment_reference' => null,
        'created_at' => now()->addSeconds(4),
    ]);
    Transaction::factory()->for($user)->create([
        'type' => TransactionType::TournamentPrize,
        'amount' => 20,
        'balance_after' => 88,
        'fee' => 0,
        'euro_value' => null,
        'payment_type' => null,
        'payment_reference' => null,
        'created_at' => now()->addSeconds(5),
    ]);
    Transaction::factory()->for($user)->create([
        'type' => TransactionType::TournamentRefund,
        'amount' => 10,
        'balance_after' => 98,
        'fee' => 0,
        'euro_value' => null,
        'payment_type' => null,
        'payment_reference' => null,
        'created_at' => now()->addSeconds(6),
    ]);
    Transaction::factory()->for($user)->create([
        'type' => TransactionType::GameRefund,
        'amount' => 5,
        'balance_after' => 103,
        'fee' => 0,
        'euro_value' => null,
        'payment_type' => null,
        'payment_reference' => null,
        'created_at' => now()->addSeconds(7),
    ]);
    Wallet::query()->where('user_id', $user->id)->update(['balance' => 103]);
    Sanctum::actingAs($admin);

    $this->getJson('/api/admin/stats?from='.now()->toDateString().'&to='.now()->toDateString())
        ->assertOk()
        ->assertJsonPath('data.economy.deposits_eur', 10)
        ->assertJsonPath('data.economy.deposits_coins', 90)
        ->assertJsonPath('data.economy.withdrawals_eur', 1)
        ->assertJsonPath('data.economy.withdrawals_coins', -12)
        ->assertJsonPath('data.economy.platform_fee_coins', 12)
        ->assertJsonPath('data.economy.ranked_entries_coins', -5)
        ->assertJsonPath('data.economy.ranked_prizes_coins', 5)
        ->assertJsonPath('data.economy.tournament_entries_coins', -10)
        ->assertJsonPath('data.economy.tournament_prizes_coins', 20)
        ->assertJsonPath('data.economy.tournament_refunds_coins', 10)
        ->assertJsonPath('data.economy.game_refunds_coins', 5)
        ->assertJsonPath('data.economy.total_coins_in_circulation', 103);
});

it('manually reconciles pending deposits and reverses failed pending withdrawals', function () {
    $depositUser = User::factory()->create();
    $depositWallet = Wallet::factory()->for($depositUser)->withBalance(0)->create();
    $pendingDeposit = Transaction::factory()->for($depositUser)->pending()->create([
        'type' => TransactionType::Deposit,
        'amount' => 90,
        'balance_after' => 0,
    ]);
    $withdrawalUser = User::factory()->create();
    Wallet::factory()->for($withdrawalUser)->withBalance(100)->create();
    $pendingWithdrawal = app(WalletService::class)->reserveDebit($withdrawalUser, 100, [
        'fee' => 10,
        'euro_value' => 9,
    ]);

    $this->artisan('payments:reconcile', [
        'transactionId' => $pendingDeposit->id,
        'outcome' => 'completed',
    ])->assertExitCode(1);

    expect($pendingDeposit->fresh()->status)->toBe(TransactionStatus::Pending);

    $this->artisan('payments:reconcile', [
        'transactionId' => $pendingDeposit->id,
        'outcome' => 'completed',
        '--minimum-age' => 0,
    ])->assertExitCode(0);
    $this->artisan('payments:reconcile', [
        'transactionId' => $pendingWithdrawal->id,
        'outcome' => 'failed',
        '--reason' => 'O gateway confirmou a rejeição.',
        '--minimum-age' => 0,
    ])->assertExitCode(0);

    expect($pendingDeposit->fresh()->status)->toBe(TransactionStatus::Completed)
        ->and($depositWallet->fresh()->balance)->toBe(90)
        ->and($pendingWithdrawal->fresh()->status)->toBe(TransactionStatus::Failed)
        ->and($withdrawalUser->wallet()->firstOrFail()->balance)->toBe(100)
        ->and($withdrawalUser->transactions()->where('type', TransactionType::Reversal)->count())->toBe(1);
});
