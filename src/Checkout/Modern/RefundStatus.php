<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Modern;

enum RefundStatus: string
{
    case Initiated = 'initiated';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
}
