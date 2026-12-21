<?php

declare(strict_types=1);

namespace Kikko\Paysera\Support;

use Kikko\Paysera\Exception\ValidationException;

/**
 * @internal
 */
final class Assert
{
    public static function nonEmptyString(mixed $value, string $field): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new ValidationException($field . ' metin olmalı.');
        }
        $string = trim((string) $value);
        if ($string === '') {
            throw new ValidationException($field . ' boş olamaz.');
        }

        return $string;
    }

    public static function currency(mixed $value, string $field = 'currency'): string
    {
        $code = strtoupper(self::nonEmptyString($value, $field));
        if (!preg_match('/^[A-Z]{3}$/', $code)) {
            throw new ValidationException($field . ' 3 harfli ISO 4217 kodu olmalı.');
        }

        return $code;
    }

    public static function positiveInt(mixed $value, string $field): int
    {
        if (is_string($value) && preg_match('/^\d+$/', $value)) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value < 1) {
            throw new ValidationException($field . ' 1 veya daha büyük bir tam sayı olmalı.');
        }

        return $value;
    }

    public static function httpUrl(mixed $value, string $field): string
    {
        $url = self::nonEmptyString($value, $field);
        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';
        if (!in_array($scheme, ['https', 'http'], true) || $host === '') {
            throw new ValidationException($field . ' mutlak bir http(s) adresi olmalı.');
        }

        return $url;
    }
}
