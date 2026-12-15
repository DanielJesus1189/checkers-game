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
    public static function invalid(array $errors, string $message = 'Os dados de pagamento foram rejeitados.'): self
    {
        return new self(GatewayOutcome::Invalid, 422, $errors, $message);
    }

    public static function unavailable(int $status, string $message = 'O serviço de pagamentos está indisponível.'): self
    {
        return new self(GatewayOutcome::Unavailable, $status, [], $message);
    }

    public static function ambiguous(
        ?int $status = null,
        string $message = 'A resposta do gateway é desconhecida; a transação permanece pendente.',
    ): self {
        return new self(GatewayOutcome::Ambiguous, $status, [], $message);
    }

    public function successful(): bool
    {
        return $this->outcome === GatewayOutcome::Success;
    }
}
