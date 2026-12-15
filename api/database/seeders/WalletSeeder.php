<?php

namespace Database\Seeders;

use App\Models\Transaction;
use App\Models\User;
use App\PaymentType;
use App\Services\SettingsService;
use App\Services\WalletService;
use App\TransactionType;
use Illuminate\Database\Seeder;

final class WalletSeeder extends Seeder
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly WalletService $wallets,
    ) {}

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

            $this->wallets->walletFor($user);
            $depositKey = sprintf('seed:deposit:%d', $user->id);
            $depositExists = Transaction::query()
                ->where('idempotency_key', $depositKey)
                ->exists()
                || $this->wallets->findByIdempotencyKey($user, $depositKey) !== null;

            if (! $depositExists) {
                if ($credit < 1) {
                    continue;
                }

                $this->wallets->credit(
                    $user,
                    $credit,
                    TransactionType::Deposit,
                    [
                        'fee' => $depositFee,
                        'euro_value' => $plan['deposit'],
                        'payment_type' => PaymentType::Mbway->value,
                        'payment_reference' => sprintf('9%08d', $user->id),
                    ],
                    $depositKey,
                );
            }

            if ($plan['withdraw'] > 0) {
                $withdrawalKey = sprintf('seed:withdraw:%d', $user->id);
                $withdrawalExists = Transaction::query()
                    ->where('idempotency_key', $withdrawalKey)
                    ->exists()
                    || $this->wallets->findByIdempotencyKey($user, $withdrawalKey) !== null;

                if (! $withdrawalExists && $debit <= $this->wallets->balanceFor($user)) {
                    $withdrawal = $this->wallets->reserveDebit(
                        $user,
                        $debit,
                        [
                            'fee' => $withdrawalFee,
                            'euro_value' => $plan['withdraw'],
                            'payment_type' => PaymentType::Mb->value,
                            'payment_reference' => sprintf('45634-%09d', $user->id),
                        ],
                        $withdrawalKey,
                    );
                    $this->wallets->completePending($withdrawal);
                }
            }
        }
    }
}
