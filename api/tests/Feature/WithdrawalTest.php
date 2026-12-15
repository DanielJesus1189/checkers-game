<?php

use App\Models\User;
use App\Models\Wallet;
use App\PaymentType;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('debits one hundred currency units and records the fee for a nine euro withdrawal', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([], 201),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => 'MB',
        'reference' => '45634-123456789',
        'value' => 9,
    ])
        ->assertCreated()
        ->assertJsonPath('data.amount', -100)
        ->assertJsonPath('data.fee', 10)
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.balance_after', 0)
        ->assertJsonPath('balance', 0);

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'type' => 'withdrawal',
        'status' => 'completed',
        'amount' => -100,
        'fee' => 10,
        'euro_value' => 9,
        'balance_after' => 0,
    ]);

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0);

    Http::assertSent(function (HttpClientRequest $request): bool {
        return $request->method() === 'POST'
            && $request->url() === 'https://dad-payments-api.vercel.app/api/withdraws'
            && $request->data() === [
                'type' => 'MB',
                'reference' => '45634-123456789',
                'value' => 9,
            ];
    });
});

it('debits twelve currency units for a one euro withdrawal', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([], 201),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(12)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => 'MBWAY',
        'reference' => '915785345',
        'value' => 1,
    ])
        ->assertCreated()
        ->assertJsonPath('data.amount', -12)
        ->assertJsonPath('data.fee', 2)
        ->assertJsonPath('balance', 0);
});

it('returns 422 for insufficient balance without calling the gateway', function () {
    Http::preventStrayRequests();
    Http::fake([]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(50)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => 'MB',
        'reference' => '45634-123456789',
        'value' => 9,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.balance.0', 'A carteira não tem saldo suficiente.');

    Http::assertNothingSent();
    expect($user->transactions()->count())->toBe(0)
        ->and(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(50);
});

it('returns 422 and reverses the debit when the gateway rejects a withdrawal', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([
            'message' => 'Ocorreu um erro no pagamento. Tente novamente.',
            'errors' => ['reference' => ['Ocorreu um erro no pagamento. Tente novamente.']],
        ], 422),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => 'MB',
        'reference' => '91234-123456789',
        'value' => 9,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.reference.0', 'Ocorreu um erro no pagamento. Tente novamente.');

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'type' => 'withdrawal',
        'status' => 'failed',
        'amount' => -100,
        'balance_after' => 0,
    ]);

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'type' => 'reversal',
        'status' => 'completed',
        'amount' => 100,
        'fee' => 0,
        'balance_after' => 100,
    ]);

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(100);
});

it('returns 503 and leaves a gateway server error pending for manual reconciliation', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([], 500),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => 'MB',
        'reference' => '45634-123456789',
        'value' => 9,
    ])
        ->assertServiceUnavailable()
        ->assertJsonPath('error_code', 'payment_outcome_unknown')
        ->assertJsonPath('transaction_id', 1);

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'type' => 'withdrawal',
        'status' => 'pending',
        'amount' => -100,
        'balance_after' => 0,
    ]);
    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0)
        ->and($user->transactions()->where('type', 'reversal')->count())->toBe(0);
});

it('reverses a withdrawal when the gateway confirms the endpoint is unavailable', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([], 404),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => 'MB',
        'reference' => '45634-123456789',
        'value' => 9,
    ])->assertServiceUnavailable()
        ->assertJsonPath('error_code', 'gateway_unavailable');

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(100)
        ->and($user->transactions()->where('type', 'reversal')->count())->toBe(1);
});

it('returns 503 and keeps the debit reserved when the gateway times out', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::failedConnection(),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => 'MB',
        'reference' => '45634-123456789',
        'value' => 9,
    ])
        ->assertServiceUnavailable()
        ->assertJsonPath('message', 'A resposta do gateway é desconhecida; a transação de levantamento 1 permanece pendente e o débito não foi revertido.');

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'type' => 'withdrawal',
        'status' => 'pending',
        'amount' => -100,
        'balance_after' => 0,
    ]);

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0)
        ->and($user->transactions()->where('type', 'reversal')->count())->toBe(0);

    Http::assertSentCount(1);
});

it('replays an idempotent withdrawal without debiting twice', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([], 201),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Sanctum::actingAs($user);
    $payload = [
        'type' => 'MB',
        'reference' => '45634-123456789',
        'value' => 9,
    ];

    $first = $this->withHeader('Idempotency-Key', 'withdraw-abc')->postJson('/api/wallet/withdraw', $payload);
    $second = $this->withHeader('Idempotency-Key', 'withdraw-abc')->postJson('/api/wallet/withdraw', $payload);

    $first->assertCreated()->assertJsonPath('data.status', 'completed');
    $second->assertCreated()->assertJsonPath('data.id', $first->json('data.id'));

    expect($user->transactions()->count())->toBe(1)
        ->and(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0);

    Http::assertSentCount(1);
});

it('reuses an ambiguous pending withdrawal key without calling the gateway again', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::failedConnection(),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Sanctum::actingAs($user);
    $payload = ['type' => 'MB', 'reference' => '45634-123456789', 'value' => 9];

    $this->withHeader('Idempotency-Key', 'withdraw-pending')->postJson('/api/wallet/withdraw', $payload)
        ->assertServiceUnavailable()
        ->assertJsonPath('error_code', 'payment_outcome_unknown');
    $retry = $this->withHeader('Idempotency-Key', 'withdraw-pending')->postJson('/api/wallet/withdraw', $payload);

    $retry->assertOk()->assertJsonPath('data.status', 'pending');
    $this->withHeader('Idempotency-Key', 'withdraw-new-attempt')->postJson('/api/wallet/withdraw', $payload)
        ->assertServiceUnavailable()
        ->assertJsonPath('error_code', 'payment_outcome_unknown');
    Http::assertSentCount(1);
    expect($user->transactions()->where('type', 'withdrawal')->count())->toBe(1)
        ->and(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0);
});

it('refuses a second withdrawal that would overdraw the wallet', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([], 201),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(100)->create();
    Sanctum::actingAs($user);
    $payload = [
        'type' => 'MB',
        'reference' => '45634-123456789',
        'value' => 9,
    ];

    $this->postJson('/api/wallet/withdraw', $payload)->assertCreated();
    $this->postJson('/api/wallet/withdraw', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('balance');

    expect($user->transactions()->where('type', 'withdrawal')->count())->toBe(1)
        ->and(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0);

    Http::assertSentCount(1);
});

it('uses the configured exchange rate for withdrawals', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([], 201),
    ]);

    app(SettingsService::class)->put('exchange_rate', '20', 'integer');

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(200)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => 'MB',
        'reference' => '45634-123456789',
        'value' => 9,
    ])
        ->assertCreated()
        ->assertJsonPath('data.amount', -200)
        ->assertJsonPath('data.fee', 20)
        ->assertJsonPath('balance', 0);
});

it('returns 429 after five withdrawal attempts for the same user', function () {
    Http::preventStrayRequests();
    Http::fake([]);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/wallet/withdraw', [])->assertUnprocessable();
    }

    $this->postJson('/api/wallet/withdraw', [])
        ->assertTooManyRequests()
        ->assertJsonStructure(['message', 'errors']);

    Http::assertNothingSent();
});

it('returns 422 and reverses the debit for simulated gateway rejections', function (PaymentType $type, string $reference, int $value) {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/withdraws' => Http::response([
            'message' => 'Ocorreu um erro no pagamento. Tente novamente.',
            'errors' => ['reference' => ['Ocorreu um erro no pagamento. Tente novamente.']],
        ], 422),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(1000)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/withdraw', [
        'type' => $type->value,
        'reference' => $reference,
        'value' => $value,
    ])->assertUnprocessable()->assertJsonPath('errors.reference.0', 'Ocorreu um erro no pagamento. Tente novamente.');

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(1000)
        ->and($user->transactions()->where('type', 'reversal')->count())->toBe(1);

    Http::assertSentCount(1);
})->with([
    'MBWAY account does not exist' => [PaymentType::Mbway, '901234567', 3],
    'PAYPAL account does not exist' => [PaymentType::Paypal, 'xxplayer@example.com', 3],
    'IBAN account does not exist' => [PaymentType::Iban, 'XX'.str_repeat('1', 23), 3],
    'MB account does not exist' => [PaymentType::Mb, '91234-123456789', 3],
    'VISA account does not exist' => [PaymentType::Visa, '4011111111111111', 3],
    'MBWAY over local limit' => [PaymentType::Mbway, '915785345', 6],
    'PAYPAL over local limit' => [PaymentType::Paypal, 'player@example.com', 11],
    'IBAN over local limit' => [PaymentType::Iban, 'PT'.str_repeat('1', 23), 51],
    'MB over local limit' => [PaymentType::Mb, '45634-123456789', 21],
    'VISA over local limit' => [PaymentType::Visa, '4111111111111111', 31],
]);

it('allows each exact gateway limit and rejects one euro above without leaving extra debits', function (PaymentType $type, string $reference, int $limit) {
    Http::preventStrayRequests();
    Http::fake(function (HttpClientRequest $request) use ($limit) {
        if ((int) $request->data()['value'] <= $limit) {
            return Http::response([], 201);
        }

        return Http::response([
            'message' => 'Funds insufficient.',
            'errors' => ['value' => ['Funds insufficient.']],
        ], 422);
    });

    $depositUser = User::factory()->create();
    Sanctum::actingAs($depositUser);
    $this->postJson('/api/wallet/deposit', [
        'type' => $type->value,
        'reference' => $reference,
        'value' => $limit,
    ])->assertCreated();
    $this->postJson('/api/wallet/deposit', [
        'type' => $type->value,
        'reference' => $reference,
        'value' => $limit + 1,
    ])->assertUnprocessable();

    $withdrawUser = User::factory()->create();
    Wallet::factory()->for($withdrawUser)->withBalance(100000)->create();
    Sanctum::actingAs($withdrawUser);
    $this->postJson('/api/wallet/withdraw', [
        'type' => $type->value,
        'reference' => $reference,
        'value' => $limit,
    ])->assertCreated();
    $afterExactWithdrawal = (int) Wallet::query()->where('user_id', $withdrawUser->id)->value('balance');
    $this->postJson('/api/wallet/withdraw', [
        'type' => $type->value,
        'reference' => $reference,
        'value' => $limit + 1,
    ])->assertUnprocessable();

    expect(Wallet::query()->where('user_id', $depositUser->id)->value('balance'))->toBe(
        intdiv($limit * 10 * 90, 100),
    )->and(Wallet::query()->where('user_id', $withdrawUser->id)->value('balance'))->toBe($afterExactWithdrawal)
        ->and($withdrawUser->transactions()->where('type', 'reversal')->count())->toBe(1);
    Http::assertSentCount(4);
})->with([
    'MBWAY' => [PaymentType::Mbway, '915785345', 5],
    'PAYPAL' => [PaymentType::Paypal, 'player@example.com', 10],
    'IBAN' => [PaymentType::Iban, 'PT50123456781234567812349', 50],
    'MB' => [PaymentType::Mb, '45634-123456789', 20],
    'VISA' => [PaymentType::Visa, '4111111111111111', 30],
]);
