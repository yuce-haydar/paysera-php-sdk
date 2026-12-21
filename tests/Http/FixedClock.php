<?php

declare(strict_types=1);

namespace PayseraSdk\Tests\Http;

use PayseraSdk\Http\Clock;

final class FixedClock implements Clock
{
    public function __construct(private readonly int $timestamp)
    {
    }

    public function now(): int
    {
        return $this->timestamp;
    }
}
