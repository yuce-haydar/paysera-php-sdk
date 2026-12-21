<?php

declare(strict_types=1);

namespace Kikko\Paysera\Transfer;

/**
 * Transfer yaşam döngüsü.
 * new -> registered (PUT .../register) -> signed (PUT .../sign) -> done.
 * DELETE .../{id} durumu rejected yapar. failed işleme sırasında oluşur.
 */
enum TransferStatus: string
{
    case New = 'new';
    case Registered = 'registered';
    case Signed = 'signed';
    case Done = 'done';
    case Rejected = 'rejected';
    case Failed = 'failed';
}
