<?php

declare(strict_types=1);

namespace Kikko\Paysera\Support;

use Kikko\Paysera\Exception\PayseraException;

/**
 * JSON kodlama yardımcıları. Unicode ve eğik çizgi kaçışlarını kapatır ki MAC body_hash gönderilen baytlarla aynı olsun.
 */
final class Json
{
    /**
     * @param array<mixed>|object $value
     */
    public static function encode(array|object $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException $exception) {
            throw new PayseraException('JSON kodlanamadı: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @return array<mixed>
     */
    public static function decode(string $json): array
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new PayseraException('JSON çözülemedi: ' . $exception->getMessage(), 0, $exception);
        }

        if (!is_array($decoded)) {
            return ['value' => $decoded];
        }

        return $decoded;
    }
}
