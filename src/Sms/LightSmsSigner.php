<?php

declare(strict_types=1);

namespace Kikko\Paysera\Sms;

/**
 * LightSMS imzası.
 *
 * 1. signature hariç parametreler ada göre sıralanır.
 * 2. Yalnızca değerler birleştirilir.
 * 3. Sona API anahtarı eklenir.
 * 4. MD5, küçük harf hex.
 *
 * API anahtarı istekte gönderilmez.
 */
final class LightSmsSigner
{
    /**
     * @param array<string, string> $params
     */
    public static function sign(array $params, string $apiKey): string
    {
        unset($params['signature']);
        ksort($params);

        return md5(implode('', $params) . $apiKey);
    }
}
