<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

final class SystemClock implements Clock
{
    public function now(): int
    {
        return time();
    }
}
