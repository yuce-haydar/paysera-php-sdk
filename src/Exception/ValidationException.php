<?php

declare(strict_types=1);

namespace Kikko\Paysera\Exception;

/**
 * İstek Paysera'ya gönderilmeden önce yerel doğrulama başarısız oldu.
 */
class ValidationException extends PayseraException
{
}
