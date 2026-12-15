<?php

namespace App\Services;

use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\InsufficientGameBalanceException;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\TransactionStatus;
use App\TransactionType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class WalletService
{
    public function __construct(private readonly SettingsService $settings) {}

    public function walletFor(User $user): Wallet
    {
        return Wallet::firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => 0],
        );
    }

    public function balanceFor(User $user): int
    {
        return (int) $this->walletFor($user)->balance;
    }

    public function findByIdempotencyKey(User $user, string $key): ?Transaction
    {
        return Transaction::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $this->idempotencyKey($user, $key))
            ->first();
    }

    public function idempotencyKey(User $user, string $key): string
    {
        return $user->id.':'.$key;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordPending(
        User $user,
        int $amount,
        TransactionType $type,
        array $metadata = [],
        ?string $idempotencyKey = null,
    ): Transaction {
        return DB::transaction(function () use ($user, $amount, $type, $metadata, $idempotencyKey): Transaction {
            $wallet = $this->walletFor($user);
            $metadata['idempotency_key'] = $idempotencyKey !== null
                ? $this->idempotencyKey($user, $idempotencyKey)
                : null;

            return $this->createTransaction(
                $wallet,
                $type,
                TransactionStatus::Pending,
                $amount,
                (int) $wallet->balance,
                $metadata,
            );
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function credit(
        User $user,
        int $amount,
        TransactionType $type,
        array $metadata = [],
        ?string $idempotencyKey = null,
    ): Transaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O montante a creditar tem de ser positivo.');
        }

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = $this->findByIdempotencyKey($user, $idempotencyKey);
            if ($existing !== null) {
                if ($existing->type !== $type || $existing->amount !== $amount) {
                    throw new InvalidArgumentException('A chave de idempotência já foi usada para outro crédito.');
                }
                if ($existing->status === TransactionStatus::Completed) {
                    return $existing;
                }

                throw new InvalidArgumentException('A chave de idempotência pertence a um crédito que não está concluído.');
            }

            $metadata['idempotency_key'] = $this->idempotencyKey($user, $idempotencyKey);
        }

        return DB::transaction(function () use ($user, $amount, $type, $metadata): Transaction {
            $wallet = $this->walletFor($user);
            $wallet->increment('balance', $amount);

            return $this->createTransaction(
                $wallet,
                $type,
                TransactionStatus::Completed,
                $amount,
                (int) $wallet->balance,
                $metadata,
            );
        }, 3);
    }

    /**
     * Atomically reserve the debit before the gateway call.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function reserveDebit(
        User $user,
        int $amount,
        array $metadata = [],
        ?string $idempotencyKey = null,
    ): Transaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O montante a debitar tem de ser positivo.');
        }

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = $this->findByIdempotencyKey($user, $idempotencyKey);
            if ($existing !== null) {
                if ($existing->type !== TransactionType::Withdrawal || $existing->amount !== -$amount) {
                    throw new InvalidArgumentException('A chave de idempotência já foi usada para outro débito.');
                }

                return $existing;
            }
        }

        return DB::transaction(function () use ($user, $amount, $metadata, $idempotencyKey): Transaction {
            $wallet = $this->walletFor($user);

            $affected = DB::table('wallets')
                ->where('id', $wallet->id)
                ->where('balance', '>=', $amount)
                ->increment('balance', -$amount);

            if ($affected !== 1) {
                throw new InsufficientBalanceException('A carteira não tem saldo suficiente.');
            }

            $balanceAfter = (int) DB::table('wallets')
                ->where('id', $wallet->id)
                ->value('balance');

            $metadata['idempotency_key'] = $idempotencyKey !== null
                ? $this->idempotencyKey($user, $idempotencyKey)
                : null;

            return $this->createTransaction(
                $wallet,
                TransactionType::Withdrawal,
                TransactionStatus::Pending,
                -$amount,
                $balanceAfter,
                $metadata,
            );
        }, 3);
    }

    public function completePendingCredit(Transaction $transaction): Transaction
    {
        if ($transaction->type !== TransactionType::Deposit) {
            throw new InvalidArgumentException('Só um depósito pendente pode ser creditado.');
        }

        if ($transaction->amount <= 0) {
            throw new InvalidArgumentException('A transação a creditar tem de ter um montante positivo.');
        }

        return DB::transaction(function () use ($transaction): Transaction {
            $current = Transaction::query()->findOrFail($transaction->id);

            if ($current->status === TransactionStatus::Completed) {
                return $current;
            }

            if ($current->status !== TransactionStatus::Pending) {
                throw new InvalidArgumentException('Só um depósito pendente pode ser creditado.');
            }

            $claimed = DB::table('transactions')
                ->where('id', $current->id)
                ->where('status', TransactionStatus::Pending->value)
                ->update([
                    'status' => TransactionStatus::Completed->value,
                    'failure_reason' => null,
                    'updated_at' => now(),
                ]);

            if ($claimed !== 1) {
                $current = Transaction::query()->findOrFail($current->id);
                if ($current->status === TransactionStatus::Completed) {
                    return $current;
                }

                throw new InvalidArgumentException('O depósito já não está pendente.');
            }

            $wallet = $this->walletFor($current->user);
            DB::table('wallets')->where('id', $wallet->id)->increment('balance', $current->amount);
            $balanceAfter = (int) DB::table('wallets')->where('id', $wallet->id)->value('balance');

            DB::table('transactions')->where('id', $current->id)->update([
                'balance_after' => $balanceAfter,
                'updated_at' => now(),
            ]);

            return Transaction::query()->findOrFail($current->id);
        }, 3);
    }

    public function completePending(Transaction $transaction): Transaction
    {
        if ($transaction->type !== TransactionType::Withdrawal) {
            throw new InvalidArgumentException('Só um levantamento pendente pode ser concluído.');
        }

        return DB::transaction(function () use ($transaction): Transaction {
            $current = Transaction::query()->findOrFail($transaction->id);
            if ($current->status === TransactionStatus::Completed) {
                return $current;
            }
            if ($current->status !== TransactionStatus::Pending) {
                throw new InvalidArgumentException('Só um levantamento pendente pode ser concluído.');
            }

            $claimed = DB::table('transactions')
                ->where('id', $current->id)
                ->where('status', TransactionStatus::Pending->value)
                ->update([
                    'status' => TransactionStatus::Completed->value,
                    'failure_reason' => null,
                    'updated_at' => now(),
                ]);

            if ($claimed !== 1) {
                $current = Transaction::query()->findOrFail($current->id);
                if ($current->status === TransactionStatus::Completed) {
                    return $current;
                }

                throw new InvalidArgumentException('O levantamento já não está pendente.');
            }

            return Transaction::query()->findOrFail($current->id);
        }, 3);
    }

    public function markFailed(Transaction $transaction, string $reason): Transaction
    {
        return DB::transaction(function () use ($transaction, $reason): Transaction {
            $current = Transaction::query()->findOrFail($transaction->id);
            if ($current->status === TransactionStatus::Failed) {
                return $current;
            }
            if ($current->status !== TransactionStatus::Pending) {
                throw new InvalidArgumentException('Só uma transação pendente pode ser marcada como falhada.');
            }

            DB::table('transactions')
                ->where('id', $current->id)
                ->where('status', TransactionStatus::Pending->value)
                ->update([
                    'status' => TransactionStatus::Failed->value,
                    'failure_reason' => $reason,
                    'updated_at' => now(),
                ]);

            return Transaction::query()->findOrFail($current->id);
        }, 3);
    }

    public function markPendingWithReason(Transaction $transaction, string $reason): Transaction
    {
        return DB::transaction(function () use ($transaction, $reason): Transaction {
            $current = Transaction::query()->findOrFail($transaction->id);
            if ($current->status !== TransactionStatus::Pending) {
                throw new InvalidArgumentException('Só uma transação pendente pode aguardar reconciliação.');
            }

            DB::table('transactions')
                ->where('id', $current->id)
                ->where('status', TransactionStatus::Pending->value)
                ->update([
                    'failure_reason' => $reason,
                    'updated_at' => now(),
                ]);

            return Transaction::query()->findOrFail($current->id);
        }, 3);
    }

    public function reverseDebit(Transaction $original, string $reason): Transaction
    {
        if ($original->type !== TransactionType::Withdrawal) {
            throw new InvalidArgumentException('Só é possível reverter um levantamento.');
        }

        if ($original->amount >= 0) {
            throw new InvalidArgumentException('Só é possível reverter um débito.');
        }

        return DB::transaction(function () use ($original, $reason): Transaction {
            $transaction = Transaction::query()->findOrFail($original->id);
            $rawKey = sprintf('withdrawal-reversal:%d', $transaction->id);
            $idempotencyKey = $this->idempotencyKey($transaction->user, $rawKey);
            $existing = Transaction::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($transaction->status !== TransactionStatus::Pending) {
                throw new InvalidArgumentException('Só um levantamento pendente pode ser revertido.');
            }

            $claimed = DB::table('transactions')
                ->where('id', $transaction->id)
                ->where('status', TransactionStatus::Pending->value)
                ->update([
                    'status' => TransactionStatus::Failed->value,
                    'failure_reason' => $reason,
                    'updated_at' => now(),
                ]);

            if ($claimed !== 1) {
                $existing = Transaction::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing !== null) {
                    return $existing;
                }

                throw new InvalidArgumentException('O levantamento já não está pendente.');
            }

            $wallet = $this->walletFor($transaction->user);
            $reversalAmount = abs($transaction->amount);
            DB::table('wallets')->where('id', $wallet->id)->increment('balance', $reversalAmount);
            $balanceAfter = (int) DB::table('wallets')->where('id', $wallet->id)->value('balance');

            return $this->createTransaction(
                $wallet,
                TransactionType::Reversal,
                TransactionStatus::Completed,
                $reversalAmount,
                $balanceAfter,
                [
                    'fee' => 0,
                    'euro_value' => $transaction->euro_value,
                    'payment_type' => $transaction->payment_type?->value,
                    'payment_reference' => $transaction->payment_reference,
                    'idempotency_key' => $idempotencyKey,
                    'failure_reason' => sprintf(
                        'Anulação da transação %d (comissão prevista %d): %s',
                        $transaction->id,
                        $transaction->fee,
                        $reason,
                    ),
                ],
            );
        }, 3);
    }

    /**
     * @param  array<string, string>  $filters
     */
    public function transactionsFor(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $from = isset($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : null;
        $to = isset($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : null;

        return Transaction::query()
            ->whereBelongsTo($user)
            ->when(
                isset($filters['type']),
                fn ($query) => $query->where('type', $filters['type']),
            )
            ->when(
                isset($filters['status']),
                fn ($query) => $query->where('status', $filters['status']),
            )
            ->when(
                $from !== null,
                fn ($query) => $query->where('created_at', '>=', $from),
            )
            ->when(
                $to !== null,
                fn ($query) => $query->where('created_at', '<=', $to),
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function debitForGame(User $user, int $amount, Game $game): Transaction
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O valor de entrada do jogo tem de ser positivo.');
        }

        $rawKey = sprintf('game-entry:%s', $game->uuid);
        $existing = $this->findByIdempotencyKey($user, $rawKey);

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($user, $amount, $game, $rawKey): Transaction {
            $wallet = $this->walletFor($user);

            $affected = DB::table('wallets')
                ->where('id', $wallet->id)
                ->where('balance', '>=', $amount)
                ->decrement('balance', $amount);

            if ($affected !== 1) {
                throw new InsufficientGameBalanceException($user);
            }

            $balanceAfter = (int) DB::table('wallets')
                ->where('id', $wallet->id)
                ->value('balance');

            return $this->createTransaction(
                $wallet,
                TransactionType::GameEntry,
                TransactionStatus::Completed,
                -$amount,
                $balanceAfter,
                [
                    'game_id' => $game->id,
                    'fee' => 0,
                    'idempotency_key' => $this->idempotencyKey($user, $rawKey),
                ],
            );
        }, 3);
    }

    public function debitForTournament(
        User $user,
        int $amount,
        Tournament $tournament,
        ?string $registrationKey = null,
    ): Transaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O valor de entrada do torneio tem de ser positivo.');
        }

        $rawKey = $registrationKey === null
            ? sprintf('tournament-entry:%d', $tournament->id)
            : sprintf('tournament-entry:%d:%s', $tournament->id, $registrationKey);
        $existing = $this->findByIdempotencyKey($user, $rawKey);

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($user, $amount, $tournament, $rawKey): Transaction {
            $wallet = $this->walletFor($user);

            $affected = DB::table('wallets')
                ->where('id', $wallet->id)
                ->where('balance', '>=', $amount)
                ->decrement('balance', $amount);

            if ($affected !== 1) {
                throw new InsufficientGameBalanceException($user);
            }

            $balanceAfter = (int) DB::table('wallets')
                ->where('id', $wallet->id)
                ->value('balance');

            return $this->createTransaction(
                $wallet,
                TransactionType::TournamentEntry,
                TransactionStatus::Completed,
                -$amount,
                $balanceAfter,
                [
                    'tournament_id' => $tournament->id,
                    'fee' => 0,
                    'idempotency_key' => $this->idempotencyKey($user, $rawKey),
                ],
            );
        }, 3);
    }

    public function creditForGame(
        User $user,
        int $amount,
        TransactionType $type,
        Game $game,
        string $purpose,
    ): Transaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O montante a creditar por um jogo tem de ser positivo.');
        }

        if (! in_array($type, [TransactionType::GamePrize, TransactionType::GameRefund], true)) {
            throw new InvalidArgumentException('Só é possível creditar prémios e reembolsos de um jogo.');
        }

        $rawKey = sprintf('%s:%s', $purpose, $game->uuid);
        $existing = $this->findByIdempotencyKey($user, $rawKey);

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($user, $amount, $type, $game, $rawKey): Transaction {
            $wallet = $this->walletFor($user);
            $wallet->increment('balance', $amount);

            return $this->createTransaction(
                $wallet,
                $type,
                TransactionStatus::Completed,
                $amount,
                (int) $wallet->balance,
                [
                    'game_id' => $game->id,
                    'fee' => 0,
                    'idempotency_key' => $this->idempotencyKey($user, $rawKey),
                ],
            );
        }, 3);
    }

    public function creditForTournament(
        User $user,
        int $amount,
        TransactionType $type,
        Tournament $tournament,
        string $purpose,
    ): Transaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O montante a creditar por um torneio tem de ser positivo.');
        }

        if (! in_array($type, [TransactionType::TournamentRefund, TransactionType::TournamentPrize], true)) {
            throw new InvalidArgumentException('Só é possível creditar reembolsos e prémios de um torneio.');
        }

        $rawKey = sprintf('%s:%d', $purpose, $tournament->id);
        $existing = $this->findByIdempotencyKey($user, $rawKey);

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($user, $amount, $type, $tournament, $rawKey): Transaction {
            $wallet = $this->walletFor($user);
            $wallet->increment('balance', $amount);

            return $this->createTransaction(
                $wallet,
                $type,
                TransactionStatus::Completed,
                $amount,
                (int) $wallet->balance,
                [
                    'tournament_id' => $tournament->id,
                    'fee' => 0,
                    'idempotency_key' => $this->idempotencyKey($user, $rawKey),
                ],
            );
        }, 3);
    }

    public function hasGameEntry(Game $game, User $user): bool
    {
        return Transaction::query()
            ->where('user_id', $user->id)
            ->where('game_id', $game->id)
            ->where('type', TransactionType::GameEntry)
            ->exists();
    }

    public function hasTournamentEntry(Tournament $tournament, User $user): bool
    {
        return Transaction::query()
            ->where('user_id', $user->id)
            ->where('tournament_id', $tournament->id)
            ->where('type', TransactionType::TournamentEntry)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function createTransaction(
        Wallet $wallet,
        TransactionType $type,
        TransactionStatus $status,
        int $amount,
        int $balanceAfter,
        array $metadata = [],
    ): Transaction {
        return Transaction::create(array_merge($metadata, [
            'user_id' => $wallet->user_id,
            'type' => $type,
            'status' => $status,
            'amount' => $amount,
            'balance_after' => $balanceAfter,
        ]));
    }
}
