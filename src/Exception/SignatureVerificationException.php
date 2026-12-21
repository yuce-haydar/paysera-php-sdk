<?php

declare(strict_types=1);

namespace Kikko\Paysera\Exception;

/**
 * ss1, ss2, ss3, Checkout Modern webhook veya hesap bildirimi imzası doğrulanamadı.
 */
class SignatureVerificationException extends PayseraException
{
}
