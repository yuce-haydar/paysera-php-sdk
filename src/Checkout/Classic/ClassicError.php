<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

/**
 * Doğrulanmış Checkout Classic hata kodları.
 * Tam liste: https://developers.paysera.com/guides/checkout-classic/error-codes
 */
final class ClassicError
{
    /** @var array<string, string> */
    public const MAP = [
        '0x6' => 'projectid eksik veya proje bulunamadı',
        '0x7' => 'İstekte test=1 var ama projede test ödemesine izin kapalı',
        '0x11x0' => 'Proje henüz kontrol edilmemiş',
        '0x13' => 'URL uyuşmazlığı',
        '0x14' => 'Geçersiz imza',
    ];

    public static function describe(string $code): ?string
    {
        return self::MAP[$code] ?? self::MAP[strtolower($code)] ?? null;
    }
}
