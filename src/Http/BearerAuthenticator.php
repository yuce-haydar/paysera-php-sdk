<?php

declare(strict_types=1);

namespace PayseraSdk\Http;

use PayseraSdk\Exception\AuthenticationException;
use Psr\Http\Message\RequestInterface;

/**
 * Sabit Bearer token (POS kişisel erişim anahtarı veya hazır bir OAuth token).
 */
final class BearerAuthenticator implements RequestAuthenticator
{
    public function __construct(private readonly string $token)
    {
    }

    public function authenticate(RequestInterface $request): RequestInterface
    {
        if ($this->token === '') {
            throw new AuthenticationException('Bearer token boş.');
        }

        return $request->withHeader('Authorization', 'Bearer ' . $this->token);
    }
}
