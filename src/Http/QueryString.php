<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

/**
 * Sorgu dizisi. Dizi değerleri Checkout Modern'in beklediği tekrarlı anahtar biçiminde yazılır
 * (`status=paid&status=canceled`). `status[]=paid` Paysera tarafından yok sayılır.
 */
final class QueryString
{
    /**
     * @param array<string, mixed> $query
     */
    public static function build(array $query): string
    {
        $pairs = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_array($value)) {
                foreach ($value as $item) {
                    if ($item === null) {
                        continue;
                    }
                    $pairs[] = rawurlencode((string) $key) . '=' . rawurlencode(self::scalar($item));
                }
                continue;
            }
            $pairs[] = rawurlencode((string) $key) . '=' . rawurlencode(self::scalar($value));
        }

        return implode('&', $pairs);
    }

    private static function scalar(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value) || is_string($value)) {
            return (string) $value;
        }

        return '';
    }
}
