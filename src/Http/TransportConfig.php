<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

/**
 * HTTP zaman aşımı ve yeniden deneme.
 *
 * `retries` ilk denemeden sonraki ek deneme sayısıdır.
 * POST ve PATCH, 429 dışında 5xx için yeniden denenmez; `retryUnsafe` bunu açar.
 * 429 her metotta yeniden denenir.
 */
final class TransportConfig
{
    public function __construct(
        public readonly float $timeout = 30.0,
        public readonly float $connectTimeout = 10.0,
        public readonly int $retries = 2,
        public readonly int $retryDelayMs = 200,
        public readonly bool $retryUnsafe = false,
        public readonly string $userAgent = 'kikko-paysera-php/1.0.0',
        public readonly ?string $certPath = null,
        public readonly ?string $certPassphrase = null,
        public readonly ?string $sslKeyPath = null,
        public readonly ?string $sslKeyPassphrase = null,
    ) {
    }

    /**
     * @param array<string, mixed> $http
     */
    public static function fromArray(array $http): self
    {
        return new self(
            timeout: self::float($http['timeout'] ?? 30, 30.0),
            connectTimeout: self::float($http['connect_timeout'] ?? 10, 10.0),
            retries: self::int($http['retries'] ?? 2, 2),
            retryDelayMs: self::int($http['retry_delay_ms'] ?? 200, 200),
            retryUnsafe: self::bool($http['retry_unsafe'] ?? false),
            userAgent: is_string($http['user_agent'] ?? null) && $http['user_agent'] !== ''
                ? $http['user_agent']
                : 'kikko-paysera-php/1.0.0',
            certPath: self::nullableString($http['cert_path'] ?? null),
            certPassphrase: self::nullableString($http['cert_passphrase'] ?? null),
            sslKeyPath: self::nullableString($http['ssl_key_path'] ?? null),
            sslKeyPassphrase: self::nullableString($http['ssl_key_passphrase'] ?? null),
        );
    }

    private static function float(mixed $value, float $default): float
    {
        return is_numeric($value) ? (float) $value : $default;
    }

    private static function int(mixed $value, int $default): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }

    private static function bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
        }

        return (bool) $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        return $value;
    }
}
