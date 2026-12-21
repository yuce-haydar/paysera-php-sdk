<?php

declare(strict_types=1);

namespace Kikko\Paysera\OpenBanking;

/**
 * Berlin Group v1.3 ödeme ürünleri. Paysera'nın yayımladığı küme.
 */
enum PaymentProduct: string
{
    case SepaCreditTransfers = 'sepa-credit-transfers';
    case InstantSepaCreditTransfers = 'instant-sepa-credit-transfers';
    case Target2Payments = 'target-2-payments';
    case DomesticRonTransfers = 'domestic-ron-transfers';
}
