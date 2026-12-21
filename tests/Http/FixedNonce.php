<?php

declare(strict_types=1);

namespace PayseraSdk\Tests\Http;

use PayseraSdk\Http\NonceGenerator;

final class FixedNonce implements NonceGenerator
{
    public function __construct(private readonly string $nonce)
    {
    }

    public function generate(): string
    {
        return $this->nonce;
    }
}
