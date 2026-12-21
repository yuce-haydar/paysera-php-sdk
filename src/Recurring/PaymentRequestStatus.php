<?php

declare(strict_types=1);

namespace PayseraSdk\Recurring;

enum PaymentRequestStatus: string
{
    case New = 'new';
    case Processing = 'processing';
    case Authorized = 'authorized';
    case Captured = 'captured';
    case Canceled = 'canceled';
    case InstantlyRefunded = 'instantly_refunded';
}
