<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

use Kikko\Paysera\Exception\AuthenticationException;
use Psr\Http\Message\RequestInterface;

/**
 * MAC bilgisi verilmeden kurulan modüller ilk istekte açıklayıcı bir hata verir.
 */
final class MissingMacAuthenticator implements RequestAuthenticator
{
    public function __construct(private readonly string $message)
    {
    }

    public function authenticate(RequestInterface $request): RequestInterface
    {
        unset($request);
        throw new AuthenticationException($this->message);
    }
}
