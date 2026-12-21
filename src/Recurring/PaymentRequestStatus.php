<?php

declare(strict_types=1);

namespace Kikko\Paysera\Recurring;

enum PaymentRequestStatus: string
{
    case New = 'new';
    case Processing = 'processing';
    case Authorized = 'authorized';
    case Captured = 'captured';
    case Canceled = 'canceled';
    case InstantlyRefunded = 'instantly_refunded';
}
