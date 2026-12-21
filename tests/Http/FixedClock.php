<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Http;

use Kikko\Paysera\Http\Clock;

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
