<?php

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('requires authentication for wallet endpoints', function () {
    $this->getJson('/api/wallet')
        ->assertUnauthorized()
        ->assertJsonStructure(['message']);

    $this->getJson('/api/wallet/transactions')->assertUnauthorized();
    $this->postJson('/api/wallet/deposit', [])->assertUnauthorized();
    $this->postJson('/api/wallet/withdraw', [])->assertUnauthorized();
});

it('rejects blocked users on wallet endpoints', function () {
    $user = User::factory()->blocked()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/wallet')
        ->assertForbidden()
        ->assertJsonPath('message', 'Esta conta está bloqueada.')
        ->assertJsonStructure(['message', 'errors']);
});

it('shows the authenticated wallet with public currency settings', function () {
    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(1234)->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/wallet')
        ->assertOk()
        ->assertJsonPath('data.balance', 1234)
        ->assertJsonPath('data.currency.symbol', 'Coins')
        ->assertJsonPath('data.exchange_rate', 10)
        ->assertJsonPath('data.fee_percent', 10)
        ->assertJsonStructure([
            'data' => [
                'balance',
                'currency' => ['name', 'symbol'],
                'exchange_rate',
                'fee_percent',
            ],
        ]);
});

it('filters, orders, and paginates only the authenticated user transactions', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $olderDeposit = Transaction::factory()->for($user)->create([
        'created_at' => now()->subDays(3),
    ]);
    $newerDeposit = Transaction::factory()->for($user)->create([
        'created_at' => now()->subDays(2),
    ]);
    $withdrawal = Transaction::factory()->for($user)->withdrawal()->create([
        'created_at' => now()->subDay(),
    ]);
    Transaction::factory()->for($otherUser)->create([
        'created_at' => now(),
    ]);

    Sanctum::actingAs($user);

    $this->getJson('/api/wallet/transactions?type=withdrawal')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $withdrawal->id)
        ->assertJsonPath('data.0.type', 'withdrawal');

    $this->getJson('/api/wallet/transactions?status=failed')
        ->assertOk()
        ->assertJsonPath('meta.total', 0)
        ->assertJsonCount(0, 'data');

    $this->getJson('/api/wallet/transactions?from='.now()->subDay()->toDateString())
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $withdrawal->id);

    $this->getJson('/api/wallet/transactions?per_page=2')
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $withdrawal->id)
        ->assertJsonPath('data.1.id', $newerDeposit->id)
        ->assertJsonMissingPath('data.2.id')
        ->assertJsonMissing(['id' => $olderDeposit->id]);
});

it('validates transaction history filters', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/wallet/transactions?per_page=101')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');

    $this->getJson('/api/wallet/transactions?to=2026-01-01&from=2026-02-01')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');
});
