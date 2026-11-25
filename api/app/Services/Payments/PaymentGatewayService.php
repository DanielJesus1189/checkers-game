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
            return GatewayResult::ambiguous('The gateway did not respond; the transaction stays pending.');
        }

        if ($response->status() === 201) {
            return GatewayResult::success();
        }

        if ($response->status() === 422) {
            /** @var mixed $payload */
            $payload = $response->json();

            return GatewayResult::invalid(
                $this->normalizeErrors($payload),
                $this->failureMessage($payload, 'The payment details were rejected.'),
            );
        }

        return GatewayResult::unavailable(
            $response->status(),
            sprintf('The payment gateway returned HTTP %d.', $response->status()),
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
                static fn (mixed $message): string => is_scalar($message) || $message instanceof \Stringable
                    ? (string) $message
                    : 'Invalid value.',
                $messages,
            ));
        }

        if ($errors === []) {
            $message = $this->failureMessage($payload, 'The payment gateway rejected the request.');
            $errors['payment'] = [$message];
        }

        return $errors;
    }

    private function failureMessage(mixed $payload, string $fallback): string
    {
        if (is_array($payload) && is_string($payload['message'] ?? null) && $payload['message'] !== '') {
            return $payload['message'];
        }

        return $fallback;
    }
}
