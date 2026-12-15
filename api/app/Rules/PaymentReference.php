<?php

namespace App\Rules;

use App\PaymentType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class PaymentReference implements ValidationRule
{
    public function __construct(private readonly ?PaymentType $type) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string): void  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->type === null || ! is_string($value)) {
            return;
        }

        $valid = match ($this->type) {
            PaymentType::Mbway => (bool) preg_match('/^9\d{8}$/', $value),
            PaymentType::Paypal => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            PaymentType::Iban => (bool) preg_match('/^[A-Za-z]{2}\d{23}$/', $value),
            PaymentType::Mb => (bool) preg_match('/^\d{5}-\d{9}$/', $value),
            PaymentType::Visa => (bool) preg_match('/^4\d{15}$/', $value),
        };

        if (! $valid) {
            $fail('A referência indicada não é válida para o método de pagamento '.$this->type->value.'.');
        }
    }
}
