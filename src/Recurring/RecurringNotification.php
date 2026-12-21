<?php

declare(strict_types=1);

namespace Kikko\Paysera\Recurring;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Support\Json;

/**
 * Recurring Billing callback_url bildirimi.
 *
 * Yayımlanmış referans, callback gövdesini JSON olarak ve token'ı
 * data.payment_request.issued_token altında tarif eder.
 * Ayrı bir imza algoritması yayımlanmamıştır; bu sınıf imza iddiasında bulunmaz.
 * callback_url HTTPS ve herkese açık olmalıdır. Bildirimi idempotent işleyin.
 */
final class RecurringNotification
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(public readonly array $payload)
    {
    }

    public static function fromBody(string $rawBody): self
    {
        $trimmed = ltrim($rawBody);
        if ($trimmed === '' || $trimmed[0] !== '{') {
            throw new ValidationException('Recurring callback JSON nesnesi olmalı.');
        }
        $decoded = Json::decode($rawBody);
        /** @var array<string, mixed> $decoded */

        return new self($decoded);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function paymentRequest(): ?array
    {
        $data = $this->payload['data'] ?? null;
        if (!is_array($data)) {
            return isset($this->payload['payment_request']) && is_array($this->payload['payment_request'])
                ? $this->payload['payment_request']
                : null;
        }
        $request = $data['payment_request'] ?? null;

        return is_array($request) ? $request : null;
    }

    public function issuedToken(): ?string
    {
        $request = $this->paymentRequest();
        if ($request === null) {
            return null;
        }
        $token = $request['issued_token'] ?? null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function status(): ?PaymentRequestStatus
    {
        $request = $this->paymentRequest();
        if ($request === null || !is_string($request['status'] ?? null)) {
            return null;
        }

        return PaymentRequestStatus::tryFrom($request['status']);
    }

    public function orderId(): ?string
    {
        $request = $this->paymentRequest();
        if ($request === null) {
            return null;
        }
        $orderId = $request['order_id'] ?? null;

        return is_string($orderId) ? $orderId : null;
    }
}
