<?php

namespace App\Exceptions;

use App\Models\Transaction;
use RuntimeException;

class PaymentUnavailableException extends RuntimeException
{
    public function __construct(
        string $message = 'The payment gateway is unavailable.',
        public readonly ?Transaction $transaction = null,
    ) {
        parent::__construct($message);
    }
}
