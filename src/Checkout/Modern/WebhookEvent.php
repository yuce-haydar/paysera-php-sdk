<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Modern;

/**
 * İmzası doğrulanmış Checkout Modern webhook'u.
 *
 * Bilinen olaylar: order/amount_paid_updated, payment/status_updated,
 * payment/payer.details_updated, refund/status_updated, order/status_updated.
 * Bilinmeyen olay doğrulandıktan sonra yok sayılmalıdır; parser onu düşürmez.
 */
final class WebhookEvent
{
    /** @var list<string> */
    public const KNOWN = [
        'order/amount_paid_updated',
        'payment/status_updated',
        'payment/payer.details_updated',
        'refund/status_updated',
        'order/status_updated',
    ];

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly array $payload,
        public readonly array $headers,
    ) {
    }

    public function type(): string
    {
        $event = $this->payload['event'] ?? null;
        if (!is_array($event)) {
            return '';
        }

        return is_string($event['type'] ?? null) ? $event['type'] : '';
    }

    public function name(): string
    {
        $event = $this->payload['event'] ?? null;
        if (!is_array($event)) {
            return '';
        }

        return is_string($event['name'] ?? null) ? $event['name'] : '';
    }

    public function qualifiedName(): string
    {
        $type = $this->type();
        $name = $this->name();
        if ($type === '' && $name === '') {
            return '';
        }

        return $type . '/' . $name;
    }

    public function isKnown(): bool
    {
        return in_array($this->qualifiedName(), self::KNOWN, true);
    }

    public function callbackId(): ?string
    {
        return $this->header('x-paysera-callback-id');
    }

    public function requestId(): ?string
    {
        return $this->header('x-paysera-request-id');
    }

    public function createdAt(): ?string
    {
        return $this->header('x-paysera-created-at');
    }

    public function isTest(): bool
    {
        $value = $this->payload['is_test'] ?? null;

        return $value === true || $value === 1 || $value === '1';
    }

    private function header(string $name): ?string
    {
        $needle = strtolower($name);
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $needle) {
                return $value;
            }
        }

        return null;
    }
}
