<?php

namespace App\Http\Controllers;

use App\Exceptions\GatewayValidationException;
use App\Http\Requests\DepositRequest;
use App\Http\Requests\TransactionIndexRequest;
use App\Http\Requests\WithdrawRequest;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\WalletResource;
use App\Models\Transaction;
use App\Models\User;
use App\PaymentType;
use App\Services\Payments\PaymentService;
use App\Services\SettingsService;
use App\Services\WalletService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly PaymentService $payments,
        private readonly SettingsService $settings,
    ) {}

    public function show(Request $request): WalletResource
    {
        return new WalletResource(
            $this->wallets->walletFor($this->authenticatedUser($request)),
            $this->settings,
        );
    }

    public function transactions(TransactionIndexRequest $request): AnonymousResourceCollection
    {
        $user = $this->authenticatedUser($request);

        $transactions = $this->wallets->transactionsFor(
            $user,
            $request->safe()->only(['type', 'status', 'from', 'to']),
            (int) ($request->validated('per_page') ?? 15),
        );

        return TransactionResource::collection($transactions);
    }

    public function deposit(DepositRequest $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $data = $request->safe()->only(['type', 'reference', 'value', 'idempotency_key']);

        try {
            $transaction = $this->payments->deposit(
                $user,
                PaymentType::from($data['type']),
                $data['reference'],
                (int) $data['value'],
                $data['idempotency_key'] ?? null,
            );
        } catch (GatewayValidationException $exception) {
            throw ValidationException::withMessages($exception->errors);
        }

        return $this->paymentResponse($transaction, $user);
    }

    public function withdraw(WithdrawRequest $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $data = $request->safe()->only(['type', 'reference', 'value', 'idempotency_key']);

        try {
            $transaction = $this->payments->withdraw(
                $user,
                PaymentType::from($data['type']),
                $data['reference'],
                (int) $data['value'],
                $data['idempotency_key'] ?? null,
            );
        } catch (GatewayValidationException $exception) {
            throw ValidationException::withMessages($exception->errors);
        }

        return $this->paymentResponse($transaction, $user);
    }

    private function paymentResponse(Transaction $transaction, User $user): JsonResponse
    {
        return response()->json([
            'data' => new TransactionResource($transaction),
            'balance' => $this->wallets->balanceFor($user),
        ], 201);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }
}
