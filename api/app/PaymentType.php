<?php

namespace App;

enum PaymentType: string
{
    case Mbway = 'MBWAY';
    case Paypal = 'PAYPAL';
    case Iban = 'IBAN';
    case Mb = 'MB';
    case Visa = 'VISA';
}
