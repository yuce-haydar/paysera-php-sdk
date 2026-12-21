<?php

declare(strict_types=1);

namespace PayseraSdk\Http;

interface NonceGenerator
{
    public function generate(): string;
}
