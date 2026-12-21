<?php

declare(strict_types=1);

namespace Kikko\Paysera\Exception;

/**
 * Eksik kimlik bilgisi, geçersiz MAC/OAuth veya HTTP 401.
 */
class AuthenticationException extends PayseraException
{
}
