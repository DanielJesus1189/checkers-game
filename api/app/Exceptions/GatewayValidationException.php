<?php

namespace App\Exceptions;

use RuntimeException;

class GatewayValidationException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public readonly array $errors,
        string $message = 'Os dados de pagamento foram rejeitados.',
    ) {
        parent::__construct($message);
    }
}
