<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

use Kikko\Paysera\Exception\SignatureVerificationException;

/**
 * Paysera açık anahtarıyla RSA doğrulama. ss2 SHA-1, ss3 ve bazı bildirimler SHA-256 kullanır.
 * Açık anahtar sertifika PEM'i de kabul edilir.
 */
final class Rsa
{
    public static function verify(string $data, string $signatureBase64Url, string $publicKeyPem, int $algorithm): void
    {
        $signature = base64_decode(strtr($signatureBase64Url, '-_', '+/'), true);
        if ($signature === false) {
            $padded = strtr($signatureBase64Url, '-_', '+/');
            $remainder = strlen($padded) % 4;
            if ($remainder !== 0) {
                $padded .= str_repeat('=', 4 - $remainder);
            }
            $signature = base64_decode($padded, true);
        }
        if ($signature === false) {
            throw new SignatureVerificationException('RSA imzası Base64 çözülemedi.');
        }

        $key = openssl_pkey_get_public($publicKeyPem);
        if ($key === false) {
            throw new SignatureVerificationException('Paysera açık anahtarı okunamadı.');
        }

        $result = openssl_verify($data, $signature, $key, $algorithm);
        if ($result !== 1) {
            throw new SignatureVerificationException('RSA imzası doğrulanamadı.');
        }
    }
}
