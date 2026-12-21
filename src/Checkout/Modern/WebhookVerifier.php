<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Modern;

use Kikko\Paysera\Exception\SignatureVerificationException;
use Kikko\Paysera\Support\Json;

/**
 * Checkout Modern webhook imzası.
 *
 * X-Paysera-Signature = hex(HMAC-SHA256(client_secret, ham gövde)).
 * Gövdeyi yeniden serileştirmeyin. Karşılaştırma sabit zamanlıdır.
 */
final class WebhookVerifier
{
    public function __construct(private readonly string $clientSecret)
    {
    }

    /**
     * Üst bilgi değeri düz dize veya Laravel `headers->all()` listesi olabilir.
     *
     * @param array<string, mixed> $headers
     */
    public function verify(string $rawBody, array $headers): WebhookEvent
    {
        if ($this->clientSecret === '') {
            throw new SignatureVerificationException('Webhook doğrulaması için client_secret gerekli.');
        }

        $signature = $this->header($headers, 'x-paysera-signature');
        if ($signature === null || $signature === '') {
            throw new SignatureVerificationException('X-Paysera-Signature başlığı yok.');
        }

        $algorithm = $this->header($headers, 'x-paysera-signature-alg');
        if ($algorithm !== null && strcasecmp($algorithm, 'HMAC-SHA256') !== 0) {
            throw new SignatureVerificationException('Desteklenmeyen webhook imza algoritması: ' . $algorithm);
        }

        $expected = hash_hmac('sha256', $rawBody, $this->clientSecret);
        $given = strtolower(trim($signature));
        if (strlen($given) !== strlen($expected) || !hash_equals($expected, $given)) {
            throw new SignatureVerificationException('Checkout Modern webhook imzası doğrulanamadı.');
        }

        $decoded = Json::decode($rawBody);
        /** @var array<string, mixed> $payload */
        $payload = $decoded;

        $normalized = [];
        foreach ($headers as $name => $value) {
            $string = $this->stringifyHeader($value);
            if ($string === null) {
                continue;
            }
            $normalized[(string) $name] = $string;
        }

        return new WebhookEvent($payload, $normalized);
    }

    /**
     * @param array<string, mixed> $headers
     */
    private function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return $this->stringifyHeader($value);
            }
        }

        return null;
    }

    private function stringifyHeader(mixed $value): ?string
    {
        if (is_array($value)) {
            $first = reset($value);

            return $this->stringifyHeader($first === false ? null : $first);
        }
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value)) {
            return (string) $value;
        }

        return null;
    }
}
