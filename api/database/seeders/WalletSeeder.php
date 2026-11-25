<?php

namespace Database\Seeders;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\PaymentType;
use App\Services\SettingsService;
use App\TransactionStatus;
use App\TransactionType;
use Illuminate\Database\Seeder;

final class WalletSeeder extends Seeder
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rate = $this->settings->exchangeRate();
        $divisor = 100 - $this->settings->feePercent();

        $plans = [
            ['deposit' => 10, 'withdraw' => 0],
            ['deposit' => 20, 'withdraw' => 9],
            ['deposit' => 30, 'withdraw' => 9],
            ['deposit' => 40, 'withdraw' => 18],
            ['deposit' => 50, 'withdraw' => 27],
            ['deposit' => 30, 'withdraw' => 0],
        ];

        foreach (User::query()->orderBy('id')->get() as $index => $user) {
            $plan = $plans[$index % count($plans)];
            $grossDeposit = $plan['deposit'] * $rate;
            $credit = intdiv($grossDeposit * $divisor, 100);
            $depositFee = $grossDeposit - $credit;

            $grossWithdrawal = $plan['withdraw'] * $rate;
            $debit = intdiv($grossWithdrawal * 100 + $divisor - 1, $divisor);
            $withdrawalFee = $debit - $grossWithdrawal;
            $balance = $credit - $debit;

            Wallet::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['balance' => $balance],
            );

            Transaction::query()->firstOrCreate(
                ['idempotency_key' => sprintf('seed:deposit:%d', $user->id)],
                [
                    'user_id' => $user->id,
                    'type' => TransactionType::Deposit,
                    'status' => TransactionStatus::Completed,
                    'amount' => $credit,
                    'balance_after' => $credit,
                    'fee' => $depositFee,
                    'euro_value' => $plan['deposit'],
                    'payment_type' => PaymentType::Mbway,
                    'payment_reference' => sprintf('9%08d', $user->id),
                    'created_at' => now()->subDay(),
                    'updated_at' => now()->subDay(),
                ],
            );

            if ($plan['withdraw'] > 0) {
                Transaction::query()->firstOrCreate(
                    ['idempotency_key' => sprintf('seed:withdraw:%d', $user->id)],
                    [
                        'user_id' => $user->id,
                        'type' => TransactionType::Withdrawal,
                        'status' => TransactionStatus::Completed,
                        'amount' => -$debit,
                        'balance_after' => $balance,
                        'fee' => $withdrawalFee,
                        'euro_value' => $plan['withdraw'],
                        'payment_type' => PaymentType::Mb,
                        'payment_reference' => sprintf('45634-%09d', $user->id),
                        'created_at' => now()->subHours(6),
                        'updated_at' => now()->subHours(6),
                    ],
                );
            }
        }
    }
}
