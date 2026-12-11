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

it('credits ninety DC for a ten euro deposit and records the fee', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/payments' => Http::response([], 201),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(0)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/deposit', [
        'type' => 'MBWAY',
        'reference' => '915785345',
        'value' => 10,
    ])
        ->assertCreated()
        ->assertJsonPath('data.amount', 90)
        ->assertJsonPath('data.fee', 10)
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.balance_after', 90)
        ->assertJsonPath('balance', 90);

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'type' => 'deposit',
        'status' => 'completed',
        'amount' => 90,
        'fee' => 10,
        'euro_value' => 10,
        'balance_after' => 90,
    ]);

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(90);

    Http::assertSent(function (HttpClientRequest $request): bool {
        return $request->method() === 'POST'
            && $request->url() === 'https://dad-payments-api.vercel.app/api/payments'
            && $request->data() === [
                'type' => 'MBWAY',
                'reference' => '915785345',
                'value' => 10,
            ];
    });
});

it('sends the expected payload for each payment type', function (PaymentType $type, string $reference) {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/payments' => Http::response([], 201),
    ]);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/deposit', [
        'type' => $type->value,
        'reference' => $reference,
        'value' => 3,
    ])->assertCreated()->assertJsonPath('data.amount', 27);

    Http::assertSent(function (HttpClientRequest $request) use ($type, $reference): bool {
        return $request->url() === 'https://dad-payments-api.vercel.app/api/payments'
            && $request->data() === [
                'type' => $type->value,
                'reference' => $reference,
                'value' => 3,
            ];
    });
})->with([
    'MBWAY' => [PaymentType::Mbway, '915785345'],
    'PAYPAL' => [PaymentType::Paypal, 'player@example.com'],
    'IBAN' => [PaymentType::Iban, 'PT50123456781234567812349'],
    'MB' => [PaymentType::Mb, '45634-123456789'],
    'VISA' => [PaymentType::Visa, '4111111111111111'],
]);

it('rejects invalid payment details without calling the gateway', function (array $invalidValues, string $field) {
    Http::preventStrayRequests();
    Http::fake([]);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $payload = array_merge([
        'type' => 'MBWAY',
        'reference' => '915785345',
        'value' => 3,
    ], $invalidValues);

    $this->postJson('/api/wallet/deposit', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    Http::assertNothingSent();
    expect($user->transactions()->count())->toBe(0);
})->with([
    'type is required' => [['type' => null], 'type'],
    'type must be a known gateway method' => [['type' => 'CRYPTO'], 'type'],
    'MBWAY reference is invalid' => [['reference' => '815785345'], 'reference'],
    'PAYPAL reference is invalid' => [['type' => 'PAYPAL', 'reference' => 'not-an-email'], 'reference'],
    'IBAN reference is invalid' => [['type' => 'IBAN', 'reference' => 'PT5012345678123456781234'], 'reference'],
    'MB reference is invalid' => [['type' => 'MB', 'reference' => '45634123456789'], 'reference'],
    'VISA reference is invalid' => [['type' => 'VISA', 'reference' => '5111111111111111'], 'reference'],
    'value must be positive' => [['value' => 0], 'value'],
    'value cannot exceed ninety nine' => [['value' => 100], 'value'],
    'value must be an integer' => [['value' => 3.5], 'value'],
]);

it('returns 422 with a generic message and does not credit the wallet when gateway error is unknown', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/payments' => Http::response([
            'message' => 'Conta inexistente.',
            'errors' => ['reference' => ['Conta inexistente.']],
        ], 422),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->for($user)->withBalance(0)->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/deposit', [
        'type' => 'MBWAY',
        'reference' => '901234567',
        'value' => 10,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Ocorreu um erro no pagamento. Tente novamente.');

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'status' => 'failed',
        'amount' => 90,
        'fee' => 10,
        'balance_after' => 0,
    ]);

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0);
});

it('returns 503 and marks the deposit failed when the gateway returns 500', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/payments' => Http::response([], 500),
    ]);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/deposit', [
        'type' => 'MBWAY',
        'reference' => '915785345',
        'value' => 10,
    ])
        ->assertServiceUnavailable()
        ->assertJsonPath('message', 'O serviço de pagamentos está indisponível; a transação de depósito 1 não foi creditada.');

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'status' => 'failed',
        'amount' => 90,
        'balance_after' => 0,
    ]);

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0);
});

it('returns 503 and keeps the deposit pending when the gateway times out', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/payments' => Http::failedConnection(),
    ]);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/deposit', [
        'type' => 'MBWAY',
        'reference' => '915785345',
        'value' => 10,
    ])
        ->assertServiceUnavailable()
        ->assertJsonPath('message', 'A resposta do gateway é desconhecida; a transação de depósito 1 permanece pendente e não foi creditada.');

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id,
        'status' => 'pending',
        'amount' => 90,
        'balance_after' => 0,
    ]);

    expect(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(0);
});

it('replays an idempotent deposit without calling the gateway twice', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/payments' => Http::response([], 201),
    ]);

    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $payload = [
        'type' => 'MBWAY',
        'reference' => '915785345',
        'value' => 10,
    ];

    $first = $this->withHeader('Idempotency-Key', 'deposit-abc')->postJson('/api/wallet/deposit', $payload);
    $second = $this->withHeader('Idempotency-Key', 'deposit-abc')->postJson('/api/wallet/deposit', $payload);

    $first->assertCreated()->assertJsonPath('data.status', 'completed');
    $second->assertCreated()->assertJsonPath('data.id', $first->json('data.id'));

    expect($user->transactions()->count())->toBe(1)
        ->and(Wallet::query()->where('user_id', $user->id)->value('balance'))->toBe(90);

    Http::assertSentCount(1);
});

it('uses the configured exchange rate for deposits', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://dad-payments-api.vercel.app/api/payments' => Http::response([], 201),
    ]);

    app(SettingsService::class)->put('exchange_rate', '20', 'integer');

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/wallet/deposit', [
        'type' => 'MBWAY',
        'reference' => '915785345',
        'value' => 10,
    ])
        ->assertCreated()
        ->assertJsonPath('data.amount', 180)
        ->assertJsonPath('data.fee', 20)
        ->assertJsonPath('balance', 180);
});

it('returns 429 after ten deposit attempts for the same user', function () {
    Http::preventStrayRequests();
    Http::fake([]);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson('/api/wallet/deposit', [])->assertUnprocessable();
    }

    $this->postJson('/api/wallet/deposit', [])
        ->assertTooManyRequests()
        ->assertJsonStructure(['message', 'errors']);

    Http::assertNothingSent();
});
