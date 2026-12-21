<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Modern;

/**
 * Ödeme denemesi durumları.
 * Webhook yalnızca pending_settlement, settled, failed, rejected, cancelled, expired, refunded, chargeback için gelir.
 */
enum PaymentAttemptStatus: string
{
    case Initiated = 'initiated';
    case AwaitingAuthorization = 'awaiting_authorization';
    case Authorized = 'authorized';
    case Processing = 'processing';
    case PendingSettlement = 'pending_settlement';
    case OnHold = 'on_hold';
    case Settled = 'settled';
    case Failed = 'failed';
    case Rejected = 'rejected';
    case Canceled = 'canceled';
    case Expired = 'expired';
    case Refunded = 'refunded';
    case Chargeback = 'chargeback';

    public static function fromPaysera(string $status): ?self
    {
        if ($status === 'cancelled') {
            $status = 'canceled';
        }

        return self::tryFrom($status);
    }

    public function isWebhookStatus(): bool
    {
        return in_array($this, [
            self::PendingSettlement,
            self::Settled,
            self::Failed,
            self::Rejected,
            self::Canceled,
            self::Expired,
            self::Refunded,
            self::Chargeback,
        ], true);
    }
}
