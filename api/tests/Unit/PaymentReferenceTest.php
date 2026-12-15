<?php

use App\PaymentType;
use App\Rules\PaymentReference;

it('accepts and rejects references per payment type', function (PaymentType $type, string $reference, bool $valid) {
    $failed = false;

    (new PaymentReference($type))->validate('reference', $reference, function () use (&$failed): void {
        $failed = true;
    });

    expect($failed)->toBe(! $valid);
})->with([
    'valid MBWAY' => [PaymentType::Mbway, '915785345', true],
    'invalid MBWAY prefix' => [PaymentType::Mbway, '815785345', false],
    'valid PAYPAL' => [PaymentType::Paypal, 'player@example.com', true],
    'invalid PAYPAL' => [PaymentType::Paypal, 'not-an-email', false],
    'valid IBAN' => [PaymentType::Iban, 'PT50123456781234567812349', true],
    'valid lowercase IBAN letters' => [PaymentType::Iban, 'pt50123456781234567812349', true],
    'invalid IBAN' => [PaymentType::Iban, 'PT50-123456781234567812349', false],
    'valid MB' => [PaymentType::Mb, '45634-123456789', true],
    'invalid MB' => [PaymentType::Mb, '45634123456789', false],
    'valid VISA' => [PaymentType::Visa, '4111111111111111', true],
    'invalid VISA' => [PaymentType::Visa, '5111111111111111', false],
]);
