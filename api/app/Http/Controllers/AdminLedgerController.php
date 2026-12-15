<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminLedgerRequest;
use App\Http\Resources\TransactionAdminResource;
use App\Models\Transaction;
use App\Models\Wallet;
use App\TransactionStatus;
use App\TransactionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use RuntimeException;

class AdminLedgerController extends Controller
{
    public function index(AdminLedgerRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = $this->filteredTransactions($filters)->with('user');
        $completed = (clone $query)->where('status', TransactionStatus::Completed->value);
        $credits = (int) (clone $completed)->where('amount', '>', 0)->sum('amount');
        $debits = (int) abs((int) (clone $completed)->where('amount', '<', 0)->sum('amount'));
        $fees = (int) (clone $completed)->sum('fee');
        $pendingCount = (int) (clone $query)->where('status', TransactionStatus::Pending->value)->count();
        $count = (int) (clone $query)->count();

        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';
        $paginator = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', $direction)
            ->paginate((int) ($filters['per_page'] ?? 15));

        return response()->json([
            'data' => TransactionAdminResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'totals' => [
                'credits' => $credits,
                'debits' => $debits,
                'fees' => $fees,
                'count' => $count,
                'pending_count' => $pendingCount,
            ],
        ]);
    }

    public function export(AdminLedgerRequest $request): Response
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new RuntimeException('Não foi possível preparar o ficheiro CSV.');
        }

        fputcsv($stream, [
            'id', 'user_id', 'type', 'status', 'amount', 'euro_value', 'fee',
            'balance_after', 'payment_type', 'payment_reference', 'game_id',
            'tournament_id', 'created_at',
        ], ',', '"', '\\');

        $this->filteredTransactions($request->validated())
            ->orderBy('id')
            ->chunkById(200, function ($transactions) use ($stream): void {
                foreach ($transactions as $transaction) {
                    fputcsv($stream, [
                        $transaction->id,
                        $transaction->user_id,
                        $transaction->type->value,
                        $transaction->status->value,
                        $transaction->amount,
                        $transaction->euro_value,
                        $transaction->fee,
                        $transaction->balance_after,
                        $transaction->payment_type?->value,
                        $this->maskReference($transaction->payment_reference),
                        $transaction->game_id,
                        $transaction->tournament_id,
                        $transaction->created_at?->toISOString(),
                    ], ',', '"', '\\');
                }
            });

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        if ($csv === false) {
            throw new RuntimeException('Não foi possível ler o ficheiro CSV preparado.');
        }

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="livro-razao.csv"',
        ]);
    }

    public function reconciliation(): JsonResponse
    {
        $inconsistencies = [];
        foreach (Wallet::query()->orderBy('user_id')->get() as $wallet) {
            $transactions = $this->balanceAffectingTransactions((int) $wallet->user_id)->get();
            $expectedBalance = (int) $transactions->sum('amount');

            if ((int) $wallet->balance !== $expectedBalance) {
                $inconsistencies[] = [
                    'user_id' => $wallet->user_id,
                    'type' => 'wallet_balance_mismatch',
                    'expected' => $expectedBalance,
                    'actual' => (int) $wallet->balance,
                ];
            }

            $runningBalance = 0;
            foreach ($transactions as $transaction) {
                $runningBalance += (int) $transaction->amount;
                if ((int) $transaction->balance_after !== $runningBalance) {
                    $inconsistencies[] = [
                        'user_id' => $wallet->user_id,
                        'type' => 'balance_after_chain_mismatch',
                        'transaction_id' => $transaction->id,
                        'expected' => $runningBalance,
                        'actual' => (int) $transaction->balance_after,
                    ];
                    break;
                }
            }
        }

        $pendingTransactions = Transaction::query()
            ->with('user:id,nickname')
            ->where('status', TransactionStatus::Pending->value)
            ->whereIn('type', [TransactionType::Deposit->value, TransactionType::Withdrawal->value])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'user_id', 'type', 'amount', 'created_at', 'failure_reason'])
            ->map(fn (Transaction $transaction): array => [
                'id' => $transaction->id,
                'user_id' => $transaction->user_id,
                'nickname' => $transaction->user?->nickname,
                'type' => $transaction->type->value,
                'amount' => $transaction->amount,
                'created_at' => $transaction->created_at?->toISOString(),
                'failure_reason' => $transaction->failure_reason,
            ])
            ->values();

        return response()->json([
            'ok' => $inconsistencies === [] && $pendingTransactions->isEmpty(),
            'inconsistencies' => $inconsistencies,
            'pending_transactions' => $pendingTransactions,
        ]);
    }

    public function show(int $transactionId): JsonResponse
    {
        $transaction = Transaction::query()->with('user')->findOrFail($transactionId);

        return response()->json(['data' => new TransactionAdminResource($transaction)]);
    }

    /** @param array<string, mixed> $filters */
    private function filteredTransactions(array $filters): Builder
    {
        $from = isset($filters['date_from']) ? Carbon::parse($filters['date_from'])->startOfDay() : null;
        $to = isset($filters['date_to']) ? Carbon::parse($filters['date_to'])->endOfDay() : null;

        return Transaction::query()
            ->when(isset($filters['type']), fn (Builder $query) => $query->where('type', $filters['type']))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['user_id']), fn (Builder $query) => $query->where('user_id', $filters['user_id']))
            ->when(isset($filters['game_id']), fn (Builder $query) => $query->where('game_id', $filters['game_id']))
            ->when(isset($filters['tournament_id']), fn (Builder $query) => $query->where('tournament_id', $filters['tournament_id']))
            ->when($from !== null, fn (Builder $query) => $query->where('created_at', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('created_at', '<=', $to))
            ->when(isset($filters['amount_min']), fn (Builder $query) => $query->where('amount', '>=', $filters['amount_min']))
            ->when(isset($filters['amount_max']), fn (Builder $query) => $query->where('amount', '<=', $filters['amount_max']));
    }

    private function balanceAffectingTransactions(int $userId): Builder
    {
        return Transaction::query()
            ->where('user_id', $userId)
            ->where(function (Builder $query): void {
                $query->where('status', TransactionStatus::Completed->value)
                    ->orWhere(function (Builder $withdrawals): void {
                        $withdrawals->where('type', TransactionType::Withdrawal->value)
                            ->whereIn('status', [TransactionStatus::Pending->value, TransactionStatus::Failed->value]);
                    });
            })
            ->orderByRaw(
                'CASE WHEN type = ? AND status = ? THEN updated_at ELSE created_at END',
                [TransactionType::Deposit->value, TransactionStatus::Completed->value],
            )
            ->orderBy('id');
    }

    private function maskReference(?string $reference): ?string
    {
        if ($reference === null || $reference === '') {
            return null;
        }

        $visibleCharacters = min(4, mb_strlen($reference));

        return str_repeat('•', mb_strlen($reference) - $visibleCharacters)
            .mb_substr($reference, -$visibleCharacters);
    }
}
