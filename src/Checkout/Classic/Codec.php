<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

use Kikko\Paysera\Exception\SignatureVerificationException;

/**
 * Checkout Classic base64url ve proje parolasıyla AES-256-GCM.
 *
 * Şifreli callback biçimi lib-webtopay WebToPay_Util::decryptGCM ile aynıdır:
 * IV (12 bayt) + ciphertext + tag (16 bayt). Anahtar, proje parolasının kendisidir.
 */
final class Codec
{
    public static function encode(string $plain): string
    {
        return strtr(base64_encode($plain), '+/', '-_');
    }

    public static function decode(string $encoded): string
    {
        $normalized = strtr($encoded, '-_', '+/');
        $remainder = strlen($normalized) % 4;
        if ($remainder !== 0) {
            $normalized .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode($normalized, true);
        if ($decoded === false) {
            throw new SignatureVerificationException('data parametresi Base64 çözülemedi.');
        }

        return $decoded;
    }

    public static function signSs1(string $encodedData, string $password): string
    {
        return md5($encodedData . $password);
    }

    /**
     * @return array<string, string>
     */
    public static function parseQuery(string $query): array
    {
        $params = [];
        parse_str($query, $params);
        $result = [];
        foreach ($params as $key => $value) {
            if (is_scalar($value)) {
                $result[(string) $key] = (string) $value;
            }
        }

        return $result;
    }

    public static function decryptGcm(string $binary, string $password): string
    {
        $ivLength = openssl_cipher_iv_length('aes-256-gcm');
        if ($ivLength === false) {
            throw new SignatureVerificationException('aes-256-gcm bu OpenSSL derlemesinde yok.');
        }
        $tagLength = 16;
        if (strlen($binary) <= $ivLength + $tagLength) {
            throw new SignatureVerificationException('Şifreli callback verisi çok kısa.');
        }

        $iv = substr($binary, 0, $ivLength);
        $tag = substr($binary, -$tagLength);
        $ciphertext = substr($binary, $ivLength, -$tagLength);
        $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $password, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new SignatureVerificationException(
                'Şifreli callback çözülemedi. Proje parolası AES-256-GCM anahtarı olarak kullanılır (lib-webtopay ile aynı).'
            );
        }

        return $plain;
    }
}
