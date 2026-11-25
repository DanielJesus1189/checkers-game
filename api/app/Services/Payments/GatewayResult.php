<?php

namespace App\Services\Payments;

use App\GatewayOutcome;

final readonly class GatewayResult
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public GatewayOutcome $outcome,
        public ?int $status = null,
        public array $errors = [],
        public ?string $failureReason = null,
    ) {}

    public static function success(int $status = 201): self
    {
        return new self(GatewayOutcome::Success, $status);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function invalid(array $errors, string $message = 'The payment details were rejected.'): self
    {
        return new self(GatewayOutcome::Invalid, 422, $errors, $message);
    }

    public static function unavailable(int $status, string $message = 'The payment gateway is unavailable.'): self
    {
        return new self(GatewayOutcome::Unavailable, $status, [], $message);
    }

    public static function ambiguous(string $message = 'The gateway response is unknown; the transaction stays pending.'): self
    {
        return new self(GatewayOutcome::Ambiguous, null, [], $message);
    }

    public function successful(): bool
    {
        return $this->outcome === GatewayOutcome::Success;
    }
}
