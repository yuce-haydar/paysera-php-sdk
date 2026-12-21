<?php

declare(strict_types=1);

namespace Kikko\Paysera\Exception;

/**
 * Paysera HTTP yanıtı 4xx/5xx döndüğünde fırlatılır (401 hariç).
 */
class ApiException extends PayseraException
{
    /**
     * @param array<string, mixed> $errorProperties
     */
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly ?string $errorCode = null,
        public readonly string $responseBody = '',
        public readonly array $errorProperties = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function fromHttp(int $status, string $body, array $headers = []): self
    {
        unset($headers);
        $decoded = json_decode($body, true);
        $code = null;
        $description = null;
        $properties = [];

        if (is_array($decoded)) {
            $error = $decoded['error'] ?? null;
            if (is_string($error)) {
                $code = $error;
            } elseif (is_array($error) && isset($error['code']) && is_string($error['code'])) {
                $code = $error['code'];
            }
            if (isset($decoded['error_description']) && is_string($decoded['error_description'])) {
                $description = $decoded['error_description'];
            } elseif (isset($decoded['message']) && is_string($decoded['message'])) {
                $description = $decoded['message'];
            }
            if (isset($decoded['error_properties']) && is_array($decoded['error_properties'])) {
                /** @var array<string, mixed> $properties */
                $properties = $decoded['error_properties'];
            }
        }

        $snippet = trim($body);
        if (strlen($snippet) > 500) {
            $snippet = substr($snippet, 0, 500) . '…';
        }

        $message = 'Paysera API hatası (HTTP ' . $status . ')';
        if ($code !== null) {
            $message .= ': ' . $code;
        }
        if ($description !== null && $description !== '') {
            $message .= ' — ' . $description;
        } elseif ($snippet !== '' && $code === null) {
            $message .= ': ' . $snippet;
        }

        return new self($message, $status, $code, $body, $properties);
    }
}
