<?php

namespace App\Http\Controllers;

use App\Http\Resources\TransactionAdminResource;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AdminLedgerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Transaction::query()->with('user');

        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }
        if ($request->filled('game_id')) {
            $query->where('game_id', (int) $request->input('game_id'));
        }
        if ($request->filled('tournament_id')) {
            $query->where('tournament_id', (int) $request->input('tournament_id'));
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }
        if ($request->filled('amount_min')) {
            $query->where('amount_dc', '>=', (int) $request->input('amount_min'));
        }
        if ($request->filled('amount_max')) {
            $query->where('amount_dc', '<=', (int) $request->input('amount_max'));
        }

        $totalsQuery = (clone $query)->where('status', 'completed');
        $credits = (int) (clone $totalsQuery)->where('amount_dc', '>', 0)->sum('amount_dc');
        $debits = (int) abs((int) (clone $totalsQuery)->where('amount_dc', '<', 0)->sum('amount_dc'));
        $fees = (int) (clone $totalsQuery)->sum('fee_dc');
        $totals = [
            'credits' => $credits,
            'debits' => $debits,
            'fees' => $fees,
            'count' => (clone $query)->count(),
        ];

        $sort = $request->string('sort')->toString() ?: 'created_at';
        $dir = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';
        if (in_array($sort, ['created_at', 'amount_dc', 'amount_eur'], true)) {
            $query->orderBy($sort, $dir);
        } else {
            $query->orderByDesc('created_at');
        }

        $paginator = $query->paginate((int) $request->integer('per_page', 15));

        return response()->json([
            'data' => TransactionAdminResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'totals' => $totals,
        ]);
    }

    public function export(Request $request): Response
    {
        $csv = "id,user_id,type,status,amount_eur,amount_dc,fee_dc,created_at\n";
        Transaction::query()->orderBy('id')->chunk(200, function ($rows) use (&$csv) {
            foreach ($rows as $tx) {
                $csv .= implode(',', [
                    $tx->id,
                    $tx->user_id,
                    $tx->type,
                    $tx->status,
                    $tx->amount_eur ?? '',
                    $tx->amount_dc,
                    $tx->fee_dc,
                    $tx->created_at,
                ])."\n";
            }
        });

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="ledger.csv"',
        ]);
    }

    public function reconciliation(Request $request): JsonResponse
    {
        $inconsistencies = [];
        $wallets = Wallet::query()->get();
        foreach ($wallets as $wallet) {
            $sum = (int) Transaction::query()->where('user_id', $wallet->user_id)->where('status', 'completed')->sum('amount_dc');
            if ((int) $wallet->balance !== $sum) {
                $inconsistencies[] = [
                    'user_id' => $wallet->user_id,
                    'type' => 'wallet_balance_mismatch',
                    'expected' => $sum,
                    'actual' => (int) $wallet->balance,
                ];
            }
            // (b) balance_after chain coherence for completed txs
            $txs = Transaction::query()->where('user_id', $wallet->user_id)->where('status', 'completed')->orderBy('created_at')->orderBy('id')->get();
            $running = 0;
            foreach ($txs as $tx) {
                $running += (int) $tx->amount_dc;
                if ((int) $tx->balance_after !== $running) {
                    $inconsistencies[] = [
                        'user_id' => $wallet->user_id,
                        'type' => 'balance_after_chain_mismatch',
                        'transaction_id' => $tx->id,
                        'expected' => $running,
                        'actual' => (int) $tx->balance_after,
                    ];
                    break; // report first break per user to avoid spam
                }
            }
        }

        return response()->json(['ok' => count($inconsistencies) === 0, 'inconsistencies' => $inconsistencies]);
    }

    public function show(Request $request, int $transactionId): JsonResponse
    {
        $tx = Transaction::query()->with('user')->findOrFail($transactionId);

        return response()->json(['data' => new TransactionAdminResource($tx)]);
    }
}
