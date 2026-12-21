<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Modern;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\ApiClient;
use Kikko\Paysera\Support\Assert;
use Kikko\Paysera\Support\Uuid;

/**
 * Checkout Modern. Taban: https://api.paysera.com
 * Kimlik: OAuth2 client_credentials, Authorization: Bearer.
 *
 * Sipariş oluşturmada idempotency key yoktur. purchase.reference benzersiz zorlanmaz;
 * aynı isteği tekrar göndermek ikinci bir sipariş açar. Tekrarları siz engelleyin.
 * Tutarlar minor birimdedir.
 *
 * Ayrı sandbox yoktur. Test, Merchant Portal'da projenin Test Mode'u ile açılır.
 */
final class CheckoutModernClient extends ApiClient
{
    public function __construct(
        \Kikko\Paysera\Http\Transport $transport,
        string $baseUrl,
        \Kikko\Paysera\Http\RequestAuthenticator $authenticator,
        private readonly string $clientSecret = '',
    ) {
        parent::__construct($transport, $baseUrl, $authenticator);
    }

    /**
     * POST /merchant-order/integration/v1/orders
     *
     * @param array<string, mixed> $order
     * @return array<mixed>
     */
    public function createOrder(array $order): array
    {
        $purchase = $order['purchase'] ?? null;
        if (!is_array($purchase)) {
            throw new ValidationException('purchase zorunlu.');
        }
        Assert::nonEmptyString($purchase['reference'] ?? null, 'purchase.reference');
        Assert::currency($purchase['currency'] ?? null, 'purchase.currency');
        $payerSetsAmount = ($purchase['payer_sets_amount'] ?? false) === true;
        if (!$payerSetsAmount) {
            Assert::positiveInt($purchase['amount'] ?? null, 'purchase.amount');
        }

        return $this->request('POST', '/merchant-order/integration/v1/orders', ['json' => $order]);
    }

    /**
     * GET /merchant-order/integration/v1/orders/{id}
     *
     * @return array<mixed>
     */
    public function getOrder(string $orderId): array
    {
        return $this->request('GET', '/merchant-order/integration/v1/orders/' . rawurlencode($orderId));
    }

    /**
     * GET /merchant-order/integration/v1/orders
     * Tekrarlı süzgeçleri dizi verin: ['status' => ['paid', 'canceled']].
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function listOrders(array $query = []): array
    {
        return $this->request('GET', '/merchant-order/integration/v1/orders', ['query' => $query]);
    }

    /**
     * PATCH /merchant-order/integration/v1/orders/{id}
     * Ödeme alınmadan önce kısmi güncelleme. En az reference, amount veya currency gerekir.
     * amount veya currency değişince aktif ödeme linki iptal olur.
     *
     * @param array<string, mixed> $patch
     * @return array<mixed>
     */
    public function updateOrder(string $orderId, array $patch): array
    {
        $allowed = array_intersect_key($patch, array_flip(['reference', 'amount', 'currency']));
        if ($allowed === []) {
            throw new ValidationException('updateOrder için reference, amount veya currency gerekli.');
        }
        if (isset($patch['amount'])) {
            Assert::positiveInt($patch['amount'], 'amount');
        }
        if (isset($patch['currency'])) {
            Assert::currency($patch['currency']);
        }

        return $this->request('PATCH', '/merchant-order/integration/v1/orders/' . rawurlencode($orderId), [
            'json' => $patch,
        ]);
    }

    /**
     * POST /checkout-payment-link/integration/v1/payment-links
     *
     * @param array<string, mixed> $link
     * @return array<mixed>
     */
    public function createPaymentLink(array $link): array
    {
        Assert::nonEmptyString($link['order_id'] ?? null, 'order_id');
        Assert::nonEmptyString($link['name'] ?? null, 'name');
        $experience = $link['experience'] ?? null;
        if (!is_array($experience)) {
            throw new ValidationException('experience.language zorunlu.');
        }
        Assert::nonEmptyString($experience['language'] ?? null, 'experience.language');

        return $this->request('POST', '/checkout-payment-link/integration/v1/payment-links', ['json' => $link]);
    }

    /**
     * Sipariş oluşturup ardından ödeme linki üretir. Yeni bir Paysera yolu değildir.
     * Tekrar çağrı ikinci sipariş açar.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $link
     * @return array{order: array<mixed>, payment_link: array<mixed>}
     */
    public function startCheckout(array $order, array $link): array
    {
        $created = $this->createOrder($order);
        $orderId = $created['order_id'] ?? $created['id'] ?? null;
        if (!is_string($orderId) || $orderId === '') {
            throw new ValidationException('Sipariş yanıtında order_id yok.');
        }
        $link['order_id'] = $orderId;
        if (!isset($link['purchase']) || !is_array($link['purchase'])) {
            $link['purchase'] = [];
        }
        if (!isset($link['purchase']['amount']) && isset($order['purchase']) && is_array($order['purchase']) && isset($order['purchase']['amount'])) {
            $link['purchase']['amount'] = $order['purchase']['amount'];
        }

        return [
            'order' => $created,
            'payment_link' => $this->createPaymentLink($link),
        ];
    }

    /**
     * GET /checkout-project/integration/v1/methods
     * amount ve currency birlikte verilirse limit süzgeci uygulanır. amount minor birimdir.
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function getPaymentMethods(array $query = []): array
    {
        return $this->request('GET', '/checkout-project/integration/v1/methods', ['query' => $query]);
    }

    /**
     * GET /payment-executor/integration/v1/payments/{paymentId}/refunds/eligibility
     *
     * @return array<mixed>
     */
    public function getRefundEligibility(string $paymentId): array
    {
        return $this->request(
            'GET',
            '/payment-executor/integration/v1/payments/' . rawurlencode($paymentId) . '/refunds/eligibility'
        );
    }

    /**
     * POST /payment-executor/integration/v1/payments/{paymentId}/refunds
     * Idempotency-Key zorunludur. Aynı anahtar + aynı gövde 200, farklı gövde 409 döner.
     * amount minor birimdir.
     *
     * @return array<mixed>
     */
    public function createRefund(
        string $paymentId,
        int $amount,
        string $currency,
        string $idempotencyKey,
        ?string $reference = null,
        ?string $payerIban = null,
        ?string $payerName = null,
    ): array {
        Assert::positiveInt($amount, 'amount');
        $currency = Assert::currency($currency);
        $idempotencyKey = Assert::nonEmptyString($idempotencyKey, 'Idempotency-Key');
        $body = [
            'amount' => $amount,
            'currency' => $currency,
        ];
        if ($reference !== null && $reference !== '') {
            $body['reference'] = $reference;
        }
        if (($payerIban === null) !== ($payerName === null) || ($payerIban === '') !== ($payerName === '')) {
            throw new ValidationException('payer_iban ve payer_name birlikte gönderilmeli.');
        }
        if ($payerIban !== null && $payerIban !== '' && $payerName !== null && $payerName !== '') {
            $body['payer_iban'] = $payerIban;
            $body['payer_name'] = $payerName;
        }

        return $this->request(
            'POST',
            '/payment-executor/integration/v1/payments/' . rawurlencode($paymentId) . '/refunds',
            [
                'json' => $body,
                'headers' => ['Idempotency-Key' => $idempotencyKey],
            ]
        );
    }

    public static function refundIdempotencyKey(): string
    {
        return Uuid::v4();
    }

    /**
     * GET /payment-executor/integration/v1/payments/{paymentId}/refunds/{refundId}
     *
     * @return array<mixed>
     */
    public function getRefund(string $paymentId, string $refundId): array
    {
        return $this->request(
            'GET',
            '/payment-executor/integration/v1/payments/' . rawurlencode($paymentId) . '/refunds/' . rawurlencode($refundId)
        );
    }

    /**
     * GET /payment-executor/integration/v1/payments/{paymentId}/refunds
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function listRefunds(string $paymentId, array $query = []): array
    {
        return $this->request(
            'GET',
            '/payment-executor/integration/v1/payments/' . rawurlencode($paymentId) . '/refunds',
            ['query' => $query]
        );
    }

    /**
     * Ham gövde ve başlıklardan webhook doğrular. 2xx yanıtı siz dönersiniz.
     * 401 tekrar denemelerini hemen keser; iş kuralları hatasında 2xx dönmeyin ki Paysera yeniden denesin.
     *
     * @param array<string, string> $headers
     */
    public function parseWebhook(string $rawBody, array $headers): WebhookEvent
    {
        return (new WebhookVerifier($this->clientSecret))->verify($rawBody, $headers);
    }
}
