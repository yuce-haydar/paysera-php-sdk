<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

/**
 * Checkout Classic callback status alanı.
 *
 * Yalnızca Paid (1) siparişi ödenmiş yapar.
 * Accepted (2) henüz gerçekleşmemiş bir ödeme emridir.
 * PaidWithoutBankConfirmation (4) beneficiary/PIS akışıdır; parayı ayrıca kontrol edin.
 * Refunded (5) yalnızca spesifikasyon 1.9'da gelir.
 */
enum PaymentStatus: int
{
    case NotPaid = 0;
    case Paid = 1;
    case Accepted = 2;
    case AdditionalInfo = 3;
    case PaidWithoutBankConfirmation = 4;
    case Refunded = 5;

    public function label(): string
    {
        return match ($this) {
            self::NotPaid => 'Ödeme yapılmadı',
            self::Paid => 'Ödeme başarılı',
            self::Accepted => 'Ödeme emri kabul edildi, henüz gerçekleşmedi',
            self::AdditionalInfo => 'Ek bilgi var, ödeme onaylanmaz',
            self::PaidWithoutBankConfirmation => 'Ödeme yapıldı ama banka onayı gönderilmeyecek',
            self::Refunded => 'Ödeme iade edildi',
        };
    }

    public function confirmsOrder(): bool
    {
        return $this === self::Paid;
    }
}
