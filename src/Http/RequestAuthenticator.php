<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

use Psr\Http\Message\RequestInterface;

interface RequestAuthenticator
{
    public function authenticate(RequestInterface $request): RequestInterface;
}
