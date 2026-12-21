<?php

declare(strict_types=1);

namespace PayseraSdk\Http;

/**
 * Önbellekteki Bearer token'ı düşürmek için. HTTP 401 sonrası bir kez yeniden denenir.
 */
interface InvalidatableAuthenticator extends RequestAuthenticator
{
    public function invalidate(): void;
}
