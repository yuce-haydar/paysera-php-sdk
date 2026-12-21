<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Http;

use Kikko\Paysera\Http\NonceGenerator;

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
