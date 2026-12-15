<?php

namespace App\Exceptions;

use App\Models\Transaction;
use RuntimeException;

class PaymentUnavailableException extends RuntimeException
{
    public function __construct(
        string $message = 'O serviço de pagamentos está indisponível.',
        public readonly string $errorCode = 'gateway_unavailable',
        public readonly ?Transaction $transaction = null,
    ) {
        parent::__construct($message);
    }
}
