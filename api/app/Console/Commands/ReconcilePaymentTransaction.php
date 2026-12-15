<?php

namespace App\Console\Commands;

use App\Models\Transaction;
use App\Services\Payments\PaymentService;
use App\TransactionStatus;
use App\TransactionType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('payments:reconcile {transactionId : ID da transação pendente} {outcome : completed ou failed} {--reason= : Motivo obrigatório quando o resultado é failed} {--minimum-age=15 : Idade mínima da transação pendente em minutos}')]
#[Description('Reconcilia manualmente um depósito ou levantamento pendente após confirmar o resultado no gateway.')]
class ReconcilePaymentTransaction extends Command
{
    public function handle(PaymentService $payments): int
    {
        $transaction = Transaction::query()->find((int) $this->argument('transactionId'));
        if ($transaction === null) {
            $this->error('A transação indicada não existe.');

            return self::FAILURE;
        }

        if (! in_array($transaction->type, [TransactionType::Deposit, TransactionType::Withdrawal], true)) {
            $this->error('Só depósitos e levantamentos podem ser reconciliados por este comando.');

            return self::FAILURE;
        }

        if ($transaction->status !== TransactionStatus::Pending) {
            $this->error('A transação já não está pendente.');

            return self::FAILURE;
        }

        $minimumAge = (string) $this->option('minimum-age');
        if (! ctype_digit($minimumAge)) {
            $this->error('A idade mínima tem de ser um inteiro não negativo.');

            return self::FAILURE;
        }

        if ($transaction->created_at->gt(now()->subMinutes((int) $minimumAge))) {
            $this->error('A transação ainda não atingiu a idade mínima para reconciliação.');

            return self::FAILURE;
        }

        $outcome = (string) $this->argument('outcome');
        if (! in_array($outcome, ['completed', 'failed'], true)) {
            $this->error('O resultado tem de ser completed ou failed.');

            return self::FAILURE;
        }

        $reason = trim((string) $this->option('reason'));
        if ($outcome === 'failed' && $reason === '') {
            $this->error('Indica --reason depois de confirmares que o gateway rejeitou a operação.');

            return self::FAILURE;
        }

        try {
            $result = $payments->reconcilePending($transaction, $outcome, $reason);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Transação %d reconciliada como %s. Registo aplicado: %s (%d).',
            $transaction->id,
            $outcome,
            $result->type->value,
            $result->id,
        ));

        return self::SUCCESS;
    }
}
