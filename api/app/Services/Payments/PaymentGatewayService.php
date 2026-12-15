<?php

namespace App\Services\Payments;

use App\PaymentType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class PaymentGatewayService
{
    private const DEPOSIT_PATH = '/api/payments';

    private const WITHDRAW_PATH = '/api/withdraws';

    public function deposit(PaymentType $type, string $reference, int $value): GatewayResult
    {
        return $this->post(self::DEPOSIT_PATH, $type, $reference, $value);
    }

    public function withdraw(PaymentType $type, string $reference, int $value): GatewayResult
    {
        return $this->post(self::WITHDRAW_PATH, $type, $reference, $value);
    }

    private function post(string $path, PaymentType $type, string $reference, int $value): GatewayResult
    {
        try {
            $response = Http::baseUrl((string) config('checkers.gateway.url'))
                ->connectTimeout((int) config('checkers.gateway.connect_timeout', 3))
                ->timeout((int) config('checkers.gateway.timeout', 10))
                ->post($path, [
                    'type' => $type->value,
                    'reference' => $reference,
                    'value' => $value,
                ]);
        } catch (ConnectionException) {
            return GatewayResult::ambiguous(null, 'O gateway não respondeu; a transação permanece pendente.');
        }

        if ($response->status() === 201) {
            return GatewayResult::success();
        }

        if ($response->status() === 422) {
            /** @var mixed $payload */
            $payload = $response->json();

            return GatewayResult::invalid(
                $this->normalizeErrors($payload),
                $this->failureMessage($payload, 'Os dados de pagamento foram rejeitados.'),
            );
        }

        if ($response->serverError() || $response->status() === 408 || $response->successful()) {
            return GatewayResult::ambiguous(
                $response->status(),
                'O gateway devolveu uma resposta ambígua; a transação permanece pendente para reconciliação.',
            );
        }

        return GatewayResult::unavailable(
            $response->status(),
            'O serviço de pagamentos está indisponível.',
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private function normalizeErrors(mixed $payload): array
    {
        $errors = [];
        $rawErrors = is_array($payload) && is_array($payload['errors'] ?? null)
            ? $payload['errors']
            : [];

        foreach ($rawErrors as $field => $messages) {
            $messages = is_array($messages) ? $messages : [$messages];

            $errors[(string) $field] = array_values(array_map(
                fn (mixed $message): string => $this->translateGatewayMessage(
                    is_scalar($message) || $message instanceof \Stringable ? (string) $message : '',
                ),
                $messages,
            ));
        }

        if ($errors === []) {
            $message = $this->failureMessage($payload, 'O serviço de pagamentos rejeitou o pedido.');
            $errors['payment'] = [$message];
        }

        return $errors;
    }

    private function failureMessage(mixed $payload, string $fallback): string
    {
        if (is_array($payload) && is_string($payload['message'] ?? null) && $payload['message'] !== '') {
            return $this->translateGatewayMessage($payload['message']);
        }

        return $fallback;
    }

    private function translateGatewayMessage(string $message): string
    {
        $normalized = mb_strtolower(trim($message));

        return match (true) {
            $normalized === '' => 'Os dados de pagamento foram rejeitados.',
            str_contains($normalized, 'invalid reference') => 'A referência indicada é inválida.',
            str_contains($normalized, 'insufficient funds') => 'Fundos insuficientes.',
            str_contains($normalized, 'invalid value') => 'O valor indicado é inválido.',
            str_contains($normalized, 'service unavailable') => 'O serviço de pagamentos está indisponível.',
            str_contains($normalized, 'not found') => 'O serviço de pagamentos está indisponível.',
            default => 'Ocorreu um erro no pagamento. Tente novamente.',
        };
    }
}
