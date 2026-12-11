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
    ): Transaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O montante a creditar tem de ser positivo.');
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
        if ($transaction->amount <= 0) {
            throw new InvalidArgumentException('A transação a creditar tem de ter um montante positivo.');
        }

        return DB::transaction(function () use ($transaction): Transaction {
            $wallet = $this->walletFor($transaction->user);
            $wallet->increment('balance', $transaction->amount);

            $transaction->update([
                'status' => TransactionStatus::Completed,
                'balance_after' => (int) $wallet->balance,
                'failure_reason' => null,
            ]);

            return $transaction->refresh();
        }, 3);
    }

    public function completePending(Transaction $transaction): Transaction
    {
        $transaction->update([
            'status' => TransactionStatus::Completed,
            'failure_reason' => null,
        ]);

        return $transaction->refresh();
    }

    public function markFailed(Transaction $transaction, string $reason): Transaction
    {
        $transaction->update([
            'status' => TransactionStatus::Failed,
            'failure_reason' => $reason,
        ]);

        return $transaction->refresh();
    }

    public function markPendingWithReason(Transaction $transaction, string $reason): Transaction
    {
        $transaction->update([
            'status' => TransactionStatus::Pending,
            'failure_reason' => $reason,
        ]);

        return $transaction->refresh();
    }

    public function reverseDebit(Transaction $original, string $reason): Transaction
    {
        if ($original->amount >= 0) {
            throw new InvalidArgumentException('Só é possível reverter um débito.');
        }

        return DB::transaction(function () use ($original, $reason): Transaction {
            $original->update([
                'status' => TransactionStatus::Failed,
                'failure_reason' => $reason,
            ]);

            $wallet = $this->walletFor($original->user);
            $reversalAmount = abs($original->amount);
            $wallet->increment('balance', $reversalAmount);

            return $this->createTransaction(
                $wallet,
                TransactionType::Reversal,
                TransactionStatus::Completed,
                $reversalAmount,
                (int) $wallet->balance,
                [
                    'fee' => 0,
                    'euro_value' => $original->euro_value,
                    'payment_type' => $original->payment_type?->value,
                    'payment_reference' => $original->payment_reference,
                    'failure_reason' => sprintf(
                        'Reversal of transaction %d (intended fee %d): %s',
                        $original->id,
                        $original->fee,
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

    public function debitForTournament(User $user, int $amount, Tournament $tournament): Transaction
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O valor de entrada do torneio tem de ser positivo.');
        }

        $rawKey = sprintf('tournament-entry:%d', $tournament->id);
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
