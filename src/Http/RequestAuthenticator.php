<?php

declare(strict_types=1);

namespace PayseraSdk\Http;

use Psr\Http\Message\RequestInterface;

interface RequestAuthenticator
{
    public function authenticate(RequestInterface $request): RequestInterface;
}
