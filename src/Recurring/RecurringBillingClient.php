<?php

declare(strict_types=1);

namespace Kikko\Paysera\Recurring;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\ApiClient;
use Kikko\Paysera\Http\RequestAuthenticator;
use Kikko\Paysera\Http\Transport;
use Kikko\Paysera\Support\Assert;

/**
 * Recurring Billing API.
 *
 * Checkout: https://checkout-eu-a.paysera.com/checkout/rest/v1
 * Bildirim kutusu: https://checkout-eu-a.paysera.com/notification/rest/v1
 * Kimlik: MAC. Bazı uçlar (public-info, methods, set-missing-email) kimlik istemez.
 *
 * Yalnızca üretim vardır. Yalnızca Visa/Mastercard kart formu token üretir.
 * Apple Pay, Google Pay ve banka ödemesi token vermez.
 *
 * price.amount ana birimde ondalık stringdir. "9.99" dokuz euro doksan dokuz senttir.
 * "999" dokuz yüz doksan dokuz eurodur. JSON sayı reddedilir. Money::fromDecimal kullanmayın.
 *
 * Yayımlanmış uç listesinde iptal yolu yoktur. Durum `canceled` bildirimle gelir.
 */
final class RecurringBillingClient extends ApiClient
{
    public function __construct(
        Transport $transport,
        string $baseUrl,
        ?RequestAuthenticator $authenticator,
        private readonly string $notificationBaseUrl,
        private readonly ?string $businessId = null,
    ) {
        parent::__construct($transport, $baseUrl, $authenticator);
    }

    /**
     * POST /payment-requests
     * İlk ödemede token_strategy=required kullanın. Müşteri kart formunda öder.
     * Sonraki tahsilat yeni bir payment request + authorize ile yapılır.
     *
     * @param array<string, mixed> $request
     * @return array<mixed>
     */
    public function createPaymentRequest(array $request): array
    {
        if (!isset($request['business_id']) && $this->businessId !== null) {
            $request['business_id'] = $this->businessId;
        }
        Assert::nonEmptyString($request['business_id'] ?? null, 'business_id');
        Assert::nonEmptyString($request['order_id'] ?? null, 'order_id');
        Assert::httpUrl($request['accept_url'] ?? null, 'accept_url');
        Assert::httpUrl($request['cancel_url'] ?? null, 'cancel_url');
        Assert::httpUrl($request['callback_url'] ?? null, 'callback_url');
        if (!isset($request['payer']) || !is_array($request['payer'])) {
            throw new ValidationException('payer zorunlu.');
        }
        $price = $request['price'] ?? null;
        if (!is_array($price)) {
            throw new ValidationException('price zorunlu.');
        }
        if (!isset($price['amount']) || !is_string($price['amount']) || !preg_match('/^\d+(\.\d+)?$/', $price['amount'])) {
            throw new ValidationException(
                'price.amount ana birimde ondalık string olmalı. "999" 999.00 demektir, 9.99 değil. Sayı göndermeyin.'
            );
        }
        Assert::currency($price['currency'] ?? null, 'price.currency');

        return $this->request('POST', '/payment-requests', ['json' => $request]);
    }

    /**
     * GET /payment-requests/{id}
     *
     * @return array<mixed>
     */
    public function getPaymentRequest(string $id): array
    {
        return $this->request('GET', '/payment-requests/' . rawurlencode($id));
    }

    /**
     * GET /payment-requests/{id}/public-info
     * Kimlik doğrulaması gerekmez.
     *
     * @return array<mixed>
     */
    public function getPublicInfo(string $id): array
    {
        return $this->transport->send('GET', $this->url('/payment-requests/' . rawurlencode($id) . '/public-info'));
    }

    /**
     * PUT /payment-requests/{id}/set-email
     *
     * @return array<mixed>
     */
    public function setEmail(string $id, string $email): array
    {
        return $this->request('PUT', '/payment-requests/' . rawurlencode($id) . '/set-email', [
            'json' => ['email' => Assert::nonEmptyString($email, 'email')],
        ]);
    }

    /**
     * PUT /payment-requests/{id}/set-missing-email
     * Herkese açık uç.
     *
     * @return array<mixed>
     */
    public function setMissingEmail(string $id, string $email): array
    {
        return $this->transport->send('PUT', $this->url('/payment-requests/' . rawurlencode($id) . '/set-missing-email'), [
            'json' => ['email' => Assert::nonEmptyString($email, 'email')],
        ]);
    }

    /**
     * GET /payment-requests/{id}/methods
     * Herkese açık uç.
     *
     * @return array<mixed>
     */
    public function getMethods(string $id): array
    {
        return $this->transport->send('GET', $this->url('/payment-requests/' . rawurlencode($id) . '/methods'));
    }

    /**
     * PUT /payment-requests/{id}/authorize
     * Saklanan token ile tahsilat. Başarılı yanıt status=authorized olabilir; para capture edilmiştir.
     * Reddedilen tahsilat bildirim göndermez. Zaman aşımında aynı payment request tekrar denenir, yenisi açılmaz.
     *
     * @return array<mixed>
     */
    public function authorize(string $id, string $token): array
    {
        return $this->request('PUT', '/payment-requests/' . rawurlencode($id) . '/authorize', [
            'json' => ['token' => Assert::nonEmptyString($token, 'token')],
        ]);
    }

    /**
     * Yayımlanmış Recurring Billing referansında iptal ucu yoktur.
     * Ağ isteği gönderilmez. Partner yolu için request() kullanın.
     */
    public function cancelPaymentRequest(string $id): never
    {
        unset($id);
        throw new ValidationException(
            'Recurring Billing API referansı payment request iptali için bir uç nokta yayımlamıyor. '
            . 'Durum "canceled" callback ile gelir. Partner yolu için request() kullanın. İstek gönderilmedi.'
        );
    }

    public function parseCallback(string $rawBody): RecurringNotification
    {
        return RecurringNotification::fromBody($rawBody);
    }

    /**
     * GET /notifications
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function listNotifications(array $query = []): array
    {
        return $this->notification('GET', '/notifications', ['query' => $query]);
    }

    /**
     * GET /notifications/{id}
     *
     * @return array<mixed>
     */
    public function getNotification(string $id): array
    {
        return $this->notification('GET', '/notifications/' . rawurlencode($id));
    }

    /**
     * PUT /notifications/{id}/read
     *
     * @return array<mixed>
     */
    public function markNotificationRead(string $id): array
    {
        return $this->notification('PUT', '/notifications/' . rawurlencode($id) . '/read');
    }

    /**
     * @param array<string, mixed> $options
     * @return array<mixed>
     */
    private function notification(string $method, string $path, array $options = []): array
    {
        $url = rtrim($this->notificationBaseUrl, '/') . '/' . ltrim($path, '/');

        return $this->transport->send($method, $url, $options, $this->authenticator);
    }
}
