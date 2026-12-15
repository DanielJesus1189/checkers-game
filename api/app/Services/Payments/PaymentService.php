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
use App\TransactionStatus;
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
        $existing = $this->existingTransaction(
            $user,
            $idempotencyKey,
            TransactionType::Deposit,
            $type,
            $reference,
            $value,
        );

        if ($existing !== null) {
            return $existing;
        }

        $this->assertNoPendingPayment($user, TransactionType::Deposit);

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
        $this->assertIdempotencyMatches($transaction, TransactionType::Deposit, $type, $reference, $value);

        if (! $transaction->wasRecentlyCreated) {
            return $transaction;
        }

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

            throw new PaymentUnavailableException(
                sprintf('O serviço de pagamentos está indisponível; a transação de depósito %d não foi creditada.', $transaction->id),
                'gateway_unavailable',
                $transaction,
            );
        }

        $this->wallets->markPendingWithReason($transaction, $reason);

        throw new PaymentUnavailableException(
            sprintf('A resposta do gateway é desconhecida; a transação de depósito %d permanece pendente e não foi creditada.', $transaction->id),
            'payment_outcome_unknown',
            $transaction,
        );
    }

    public function withdraw(
        User $user,
        PaymentType $type,
        string $reference,
        int $value,
        ?string $idempotencyKey = null,
    ): Transaction {
        $existing = $this->existingTransaction(
            $user,
            $idempotencyKey,
            TransactionType::Withdrawal,
            $type,
            $reference,
            $value,
        );

        if ($existing !== null) {
            return $existing;
        }

        $this->assertNoPendingPayment($user, TransactionType::Withdrawal);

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
        $this->assertIdempotencyMatches($transaction, TransactionType::Withdrawal, $type, $reference, $value);

        if (! $transaction->wasRecentlyCreated) {
            return $transaction;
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

            throw new PaymentUnavailableException(
                sprintf('O serviço de pagamentos está indisponível; a transação de levantamento %d foi revertida.', $transaction->id),
                'gateway_unavailable',
                $transaction,
            );
        }

        $this->wallets->markPendingWithReason($transaction, $reason);

        throw new PaymentUnavailableException(
            sprintf('A resposta do gateway é desconhecida; a transação de levantamento %d permanece pendente e o débito não foi revertido.', $transaction->id),
            'payment_outcome_unknown',
            $transaction,
        );
    }

    public function reconcilePending(Transaction $transaction, string $outcome, string $reason = ''): Transaction
    {
        if (! in_array($outcome, ['completed', 'failed'], true)) {
            throw new InvalidArgumentException('O resultado de reconciliação tem de ser completed ou failed.');
        }
        if ($outcome === 'failed' && trim($reason) === '') {
            throw new InvalidArgumentException('A reconciliação de uma operação falhada exige um motivo.');
        }

        return match ([$transaction->type, $outcome]) {
            [TransactionType::Deposit, 'completed'] => $this->wallets->completePendingCredit($transaction),
            [TransactionType::Deposit, 'failed'] => $this->wallets->markFailed($transaction, $reason),
            [TransactionType::Withdrawal, 'completed'] => $this->wallets->completePending($transaction),
            [TransactionType::Withdrawal, 'failed'] => $this->wallets->reverseDebit($transaction, $reason),
            default => throw new InvalidArgumentException('Só depósitos e levantamentos podem ser reconciliados.'),
        };
    }

    private function assertIdempotencyMatches(
        Transaction $transaction,
        TransactionType $expectedType,
        PaymentType $paymentType,
        string $reference,
        int $value,
    ): void {
        if ($transaction->type !== $expectedType
            || $transaction->payment_type !== $paymentType
            || $transaction->payment_reference !== $reference
            || $transaction->euro_value !== $value) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Esta chave já foi usada com dados de pagamento diferentes.'],
            ]);
        }
    }

    private function assertNoPendingPayment(User $user, TransactionType $type): void
    {
        $pending = Transaction::query()
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->where('status', TransactionStatus::Pending)
            ->orderByDesc('id')
            ->first();

        if ($pending !== null) {
            throw new PaymentUnavailableException(
                sprintf('A transação %d continua pendente e tem de ser reconciliada antes de iniciares outra operação deste tipo.', $pending->id),
                'payment_outcome_unknown',
                $pending,
            );
        }
    }

    /**
     * @return array{int, int} credit and recorded fee in configured currency units
     */
    private function depositAmounts(int $value): array
    {
        $exchangeRate = $this->settings->exchangeRate();
        if ($exchangeRate > intdiv(PHP_INT_MAX, $value)) {
            throw ValidationException::withMessages([
                'value' => ['O valor excede o limite suportado pelas definições da carteira.'],
            ]);
        }

        $gross = $value * $exchangeRate;
        $feePercent = $this->settings->feePercent();
        $retainedPercent = 100 - $feePercent;
        $credit = intdiv($gross, 100) * $retainedPercent
            + intdiv(($gross % 100) * $retainedPercent, 100);

        if ($credit < 1) {
            throw ValidationException::withMessages([
                'value' => ['As definições atuais não permitem creditar um valor positivo para este depósito.'],
            ]);
        }

        return [$credit, $gross - $credit];
    }

    /**
     * @return array{int, int} debit and recorded fee in configured currency units
     */
    private function withdrawAmounts(int $value): array
    {
        $exchangeRate = $this->settings->exchangeRate();
        if ($exchangeRate > intdiv(PHP_INT_MAX, $value)) {
            throw ValidationException::withMessages([
                'value' => ['O valor excede o limite suportado pelas definições da carteira.'],
            ]);
        }

        $gross = $value * $exchangeRate;
        $divisor = 100 - $this->settings->feePercent();
        $maxGross = intdiv(PHP_INT_MAX, 100) * $divisor
            + intdiv((PHP_INT_MAX % 100) * $divisor, 100);
        if ($gross > $maxGross) {
            throw ValidationException::withMessages([
                'value' => ['O valor excede o limite suportado pelas definições da carteira.'],
            ]);
        }

        $whole = intdiv($gross, $divisor);
        $remainder = $gross % $divisor;
        $debit = $whole * 100 + intdiv($remainder * 100 + $divisor - 1, $divisor);

        return [$debit, $debit - $gross];
    }

    private function existingTransaction(
        User $user,
        ?string $idempotencyKey,
        TransactionType $expectedType,
        PaymentType $paymentType,
        string $reference,
        int $value,
    ): ?Transaction {
        if ($idempotencyKey === null || $idempotencyKey === '') {
            return null;
        }

        $transaction = $this->wallets->findByIdempotencyKey($user, $idempotencyKey);

        if ($transaction !== null) {
            $this->assertIdempotencyMatches($transaction, $expectedType, $paymentType, $reference, $value);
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
