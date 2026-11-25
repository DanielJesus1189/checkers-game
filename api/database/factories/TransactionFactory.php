<?php

namespace Database\Factories;

use App\Models\Transaction;
use App\Models\User;
use App\PaymentType;
use App\TransactionStatus;
use App\TransactionType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => TransactionType::Deposit,
            'status' => TransactionStatus::Completed,
            'amount' => 90,
            'balance_after' => 90,
            'fee' => 10,
            'euro_value' => 10,
            'payment_type' => PaymentType::Mbway,
            'payment_reference' => '9'.fake()->numerify('########'),
            'failure_reason' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TransactionStatus::Pending,
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TransactionStatus::Failed,
            'failure_reason' => 'Rejected by gateway.',
        ]);
    }

    public function withdrawal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => TransactionType::Withdrawal,
            'amount' => -100,
            'balance_after' => 0,
            'euro_value' => 9,
        ]);
    }

    public function reversal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => TransactionType::Reversal,
            'amount' => 100,
            'balance_after' => 100,
            'euro_value' => 9,
        ]);
    }
}
