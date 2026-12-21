<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Modern;

/**
 * Checkout Modern sipariş durumu.
 * Webhook'ta "cancelled" yazımı da gelebilir; fromPaysera() onu canceled'a çevirir.
 */
enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Canceled = 'canceled';
    case Closed = 'closed';

    public static function fromPaysera(string $status): ?self
    {
        if ($status === 'cancelled') {
            $status = 'canceled';
        }

        return self::tryFrom($status);
    }
}
