<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

/**
 * Classic callback ve hesap bildirimi başarı gövdesi. Düz metin "OK" olmalı veya "OK" ile başlamalıdır.
 */
final class CallbackResponse
{
    public const OK = 'OK';

    public static function ok(): string
    {
        return self::OK;
    }

    public static function startsWithOk(string $body): bool
    {
        return str_starts_with(ltrim($body), self::OK);
    }
}
