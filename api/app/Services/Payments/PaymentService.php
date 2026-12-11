<?php

namespace App\Services\Payments;

use App\Exceptions\GatewayValidationException;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\PaymentUnavailableException;
use App\GatewayOutcome;
use App\Models\Transaction;
use App\Models\User;
use App\PaymentType;
use App\Services\SettingsService;
use App\Services\WalletService;
use App\TransactionType;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayService $gateway,
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
    ) {}

    public function deposit(
        User $user,
        PaymentType $type,
        string $reference,
        int $value,
        ?string $idempotencyKey = null,
    ): Transaction {
        $existing = $this->existingTransaction($user, $idempotencyKey, TransactionType::Deposit);

        if ($existing !== null) {
            return $existing;
        }

        [$credit, $fee] = $this->depositAmounts($value);

        $transaction = $this->createWithIdempotency(
            $user,
            $idempotencyKey,
            TransactionType::Deposit,
            fn (): Transaction => $this->wallets->recordPending(
                $user,
                $credit,
                TransactionType::Deposit,
                [
                    'fee' => $fee,
                    'euro_value' => $value,
                    'payment_type' => $type->value,
                    'payment_reference' => $reference,
                ],
                $idempotencyKey,
            ),
        );

        $result = $this->gateway->deposit($type, $reference, $value);

        if ($result->successful()) {
            return $this->wallets->completePendingCredit($transaction);
        }

        $reason = $result->failureReason ?? 'O serviço de pagamentos rejeitou o depósito.';

        if ($result->outcome === GatewayOutcome::Invalid) {
            $this->wallets->markFailed($transaction, $reason);

            throw new GatewayValidationException($result->errors, $reason);
        }

        if ($result->outcome === GatewayOutcome::Unavailable) {
            $this->wallets->markFailed($transaction, $reason);

            throw new PaymentUnavailableException(sprintf(
                'O serviço de pagamentos está indisponível; a transação de depósito %d não foi creditada.',
                $transaction->id,
            ));
        }

        $this->wallets->markPendingWithReason($transaction, $reason);

        throw new PaymentUnavailableException(sprintf(
            'A resposta do gateway é desconhecida; a transação de depósito %d permanece pendente e não foi creditada.',
            $transaction->id,
        ));
    }

    public function withdraw(
        User $user,
        PaymentType $type,
        string $reference,
        int $value,
        ?string $idempotencyKey = null,
    ): Transaction {
        $existing = $this->existingTransaction($user, $idempotencyKey, TransactionType::Withdrawal);

        if ($existing !== null) {
            return $existing;
        }

        [$debit, $fee] = $this->withdrawAmounts($value);

        try {
            $transaction = $this->createWithIdempotency(
                $user,
                $idempotencyKey,
                TransactionType::Withdrawal,
                fn (): Transaction => $this->wallets->reserveDebit(
                    $user,
                    $debit,
                    [
                        'fee' => $fee,
                        'euro_value' => $value,
                        'payment_type' => $type->value,
                        'payment_reference' => $reference,
                    ],
                    $idempotencyKey,
                ),
            );
        } catch (InsufficientBalanceException $exception) {
            throw ValidationException::withMessages([
                'balance' => [$exception->getMessage()],
            ]);
        }

        $result = $this->gateway->withdraw($type, $reference, $value);

        if ($result->successful()) {
            return $this->wallets->completePending($transaction);
        }

        $reason = $result->failureReason ?? 'O serviço de pagamentos rejeitou o levantamento.';

        if ($result->outcome === GatewayOutcome::Invalid) {
            $this->wallets->reverseDebit($transaction, $reason);

            throw new GatewayValidationException($result->errors, $reason);
        }

        if ($result->outcome === GatewayOutcome::Unavailable) {
            $this->wallets->reverseDebit($transaction, $reason);

            throw new PaymentUnavailableException(sprintf(
                'O serviço de pagamentos está indisponível; a transação de levantamento %d foi revertida.',
                $transaction->id,
            ));
        }

        $this->wallets->markPendingWithReason($transaction, $reason);

        throw new PaymentUnavailableException(sprintf(
            'A resposta do gateway é desconhecida; a transação de levantamento %d permanece pendente e o débito não foi revertido.',
            $transaction->id,
        ));
    }

    /**
     * @return array{int, int} credit and recorded fee, in DC
     */
    private function depositAmounts(int $value): array
    {
        $gross = $value * $this->settings->exchangeRate();
        $feePercent = $this->settings->feePercent();
        $credit = intdiv($gross * (100 - $feePercent), 100);

        if ($credit < 1) {
            throw new InvalidArgumentException('A comissão configurada não permite creditar este depósito.');
        }

        return [$credit, $gross - $credit];
    }

    /**
     * @return array{int, int} debit and recorded fee, in DC
     */
    private function withdrawAmounts(int $value): array
    {
        $gross = $value * $this->settings->exchangeRate();
        $divisor = 100 - $this->settings->feePercent();
        $debit = intdiv($gross * 100 + $divisor - 1, $divisor);

        return [$debit, $debit - $gross];
    }

    private function existingTransaction(
        User $user,
        ?string $idempotencyKey,
        TransactionType $expectedType,
    ): ?Transaction {
        if ($idempotencyKey === null || $idempotencyKey === '') {
            return null;
        }

        $transaction = $this->wallets->findByIdempotencyKey($user, $idempotencyKey);

        if ($transaction !== null && $transaction->type !== $expectedType) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Esta chave já foi usada numa operação diferente.'],
            ]);
        }

        return $transaction;
    }

    /**
     * @param  callable(): Transaction  $create
     */
    private function createWithIdempotency(
        User $user,
        ?string $idempotencyKey,
        TransactionType $expectedType,
        callable $create,
    ): Transaction {
        try {
            $transaction = $create();
        } catch (QueryException $exception) {
            if ($idempotencyKey === null || $idempotencyKey === '' || ! $this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            $transaction = $this->wallets->findByIdempotencyKey($user, $idempotencyKey);

            if ($transaction === null) {
                throw $exception;
            }
        }

        if ($transaction->type !== $expectedType) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Esta chave já foi usada numa operação diferente.'],
            ]);
        }

        return $transaction;
    }

    private function isDuplicateKeyException(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23000'
            || str_contains($exception->getMessage(), 'UNIQUE constraint failed: transactions.idempotency_key');
    }
}
