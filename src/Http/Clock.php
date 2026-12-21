<?php

declare(strict_types=1);

namespace PayseraSdk\Http;

/**
 * MAC zaman damgası için saat. Testlerde sabitlenir.
 */
interface Clock
{
    public function now(): int;
}
