<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

use Psr\Http\Message\RequestInterface;

final class OAuthAuthenticator implements InvalidatableAuthenticator
{
    public function __construct(private readonly OAuthTokenProvider $tokens)
    {
    }

    public function authenticate(RequestInterface $request): RequestInterface
    {
        return $request->withHeader('Authorization', 'Bearer ' . $this->tokens->getToken());
    }

    public function invalidate(): void
    {
        $this->tokens->invalidate();
    }
}
