<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

interface NonceGenerator
{
    public function generate(): string;
}
