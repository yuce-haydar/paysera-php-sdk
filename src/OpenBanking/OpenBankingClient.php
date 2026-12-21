<?php

declare(strict_types=1);

namespace Kikko\Paysera\OpenBanking;

use Kikko\Paysera\Exception\AuthenticationException;
use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\ApiClient;
use Kikko\Paysera\Support\Uuid;

/**
 * Open Banking, Berlin Group NextGenPSD2 v1.3.
 *
 * Taban: https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1
 * Bu API lisanslı TPP'ler içindir. Her istek kayıtlı bir QWAC sertifikasıyla mTLS ister.
 * QSealC imzası okunmaz.
 *
 * Onay ve ödeme uçları yalnızca sertifika ister.
 * Hesap verisi ek olarak PSU SCA sonrası alınmış Bearer token ve Consent-ID ister.
 * Ödeme iptali desteklenmez; cancelPayment() istek göndermez.
 *
 * Gürcistan standardı ayrı bir dokümandır. Bu istemcinin taban adresi yapılandırmadan değiştirilebilir;
 * Gürcistan host'u burada sabitlenmemiştir.
 */
final class OpenBankingClient extends ApiClient
{
    public function __construct(
        \Kikko\Paysera\Http\Transport $transport,
        string $baseUrl,
        private readonly bool $certificateConfigured,
        private readonly ?string $accessToken = null,
    ) {
        parent::__construct($transport, $baseUrl, null);
    }

    /**
     * POST /payments/{payment-product}
     * Gövde Berlin Group ödeme başlatma JSON'udur. Alanlar çağırandan gelir.
     *
     * @param array<string, mixed> $payment
     * @param array<string, string> $headers TPP-Redirect-URI, PSU-IP-Address gibi
     * @return array<mixed>
     */
    public function initiatePayment(PaymentProduct|string $product, array $payment, array $headers = []): array
    {
        $product = $this->product($product);

        return $this->certificateRequest('POST', '/payments/' . $product, [
            'json' => $payment,
            'headers' => $headers,
        ]);
    }

    /**
     * GET /payments/{payment-product}/{paymentId}
     *
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function getPayment(PaymentProduct|string $product, string $paymentId, array $headers = []): array
    {
        return $this->certificateRequest(
            'GET',
            '/payments/' . $this->product($product) . '/' . rawurlencode($paymentId),
            ['headers' => $headers]
        );
    }

    /**
     * GET /payments/{payment-product}/{paymentId}/status
     *
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function getPaymentStatus(PaymentProduct|string $product, string $paymentId, array $headers = []): array
    {
        return $this->certificateRequest(
            'GET',
            '/payments/' . $this->product($product) . '/' . rawurlencode($paymentId) . '/status',
            ['headers' => $headers]
        );
    }

    /**
     * GET /payments/{payment-product}/{paymentId}/authorisations
     * Yönlendirmeli OAuth'ta yetki ödeme ile birlikte oluşur.
     * POST .../authorisations (start authorisation) Paysera tarafından desteklenmez ve bu istemcide yoktur.
     *
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function listPaymentAuthorisations(PaymentProduct|string $product, string $paymentId, array $headers = []): array
    {
        return $this->certificateRequest(
            'GET',
            '/payments/' . $this->product($product) . '/' . rawurlencode($paymentId) . '/authorisations',
            ['headers' => $headers]
        );
    }

    /**
     * Ödeme iptali Berlin Group Paysera API'sinde desteklenmez.
     */
    public function cancelPayment(string $paymentId): never
    {
        unset($paymentId);
        throw new ValidationException(
            'Paysera Open Banking ödeme iptalini desteklemez. İstek gönderilmedi.'
        );
    }

    /**
     * POST /consents
     * access, recurringIndicator, validUntil, frequencyPerDay, combinedServiceIndicator zorunludur.
     *
     * @param array<string, mixed> $consent
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function createConsent(array $consent, array $headers = []): array
    {
        foreach (['access', 'recurringIndicator', 'validUntil', 'frequencyPerDay', 'combinedServiceIndicator'] as $field) {
            if (!array_key_exists($field, $consent)) {
                throw new ValidationException($field . ' zorunlu.');
            }
        }
        if (!is_array($consent['access'])) {
            throw new ValidationException('access nesne olmalı.');
        }

        return $this->certificateRequest('POST', '/consents', ['json' => $consent, 'headers' => $headers]);
    }

    /**
     * GET /consents/{consentId}
     *
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function getConsent(string $consentId, array $headers = []): array
    {
        return $this->certificateRequest('GET', '/consents/' . rawurlencode($consentId), ['headers' => $headers]);
    }

    /**
     * GET /accounts
     * QWAC + Bearer + Consent-ID.
     *
     * @param array<string, mixed> $query withBalance
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function listAccounts(string $consentId, array $query = [], array $headers = []): array
    {
        return $this->accountRequest('GET', '/accounts', $consentId, $query, $headers);
    }

    /**
     * GET /accounts/{accountId}
     * Hesap ayrıntısı. accountId, hesap listesindeki resourceId değeridir.
     *
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function getAccount(string $accountId, string $consentId, array $headers = []): array
    {
        return $this->accountRequest('GET', '/accounts/' . rawurlencode($accountId), $consentId, [], $headers);
    }

    /**
     * GET /accounts/{accountId}/balances
     *
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function getBalances(string $accountId, string $consentId, array $headers = []): array
    {
        return $this->accountRequest(
            'GET',
            '/accounts/' . rawurlencode($accountId) . '/balances',
            $consentId,
            [],
            $headers
        );
    }

    /**
     * GET /accounts/{accountId}/transactions
     * bookingStatus zorunludur: booked, pending veya both.
     * information ve all desteklenmez. entryReferenceFrom, deltaList ve withBalance desteklenmez.
     * Kart hesabı işlemleri de bu kaynak üzerinden okunur; ayrı bir card-accounts yolu burada sabitlenmemiştir.
     *
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function listTransactions(string $accountId, string $consentId, array $query, array $headers = []): array
    {
        $status = $query['bookingStatus'] ?? null;
        if (!is_string($status) || !in_array($status, ['booked', 'pending', 'both'], true)) {
            throw new ValidationException('bookingStatus booked, pending veya both olmalı.');
        }

        return $this->accountRequest(
            'GET',
            '/accounts/' . rawurlencode($accountId) . '/transactions',
            $consentId,
            $query,
            $headers
        );
    }

    /**
     * GET /accounts/{accountId}/transactions/{transactionId}
     * İşlem ayrıntısı. Berlin Group kaynak yolu, Paysera'nın "transaction details" tarifiyle aynı öneki kullanır.
     *
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function getTransaction(string $accountId, string $transactionId, string $consentId, array $headers = []): array
    {
        return $this->accountRequest(
            'GET',
            '/accounts/' . rawurlencode($accountId) . '/transactions/' . rawurlencode($transactionId),
            $consentId,
            [],
            $headers
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array<mixed>
     */
    private function certificateRequest(string $method, string $path, array $options): array
    {
        if (!$this->certificateConfigured) {
            throw new AuthenticationException(
                'Open Banking QWAC sertifikası yapılandırılmamış. Bu API lisanslı TPP kaydı ister.'
            );
        }
        $options['headers'] = $this->withRequestId($this->stringHeaders($options['headers'] ?? []));

        return $this->request($method, $path, $options);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    private function accountRequest(string $method, string $path, string $consentId, array $query, array $headers): array
    {
        if ($this->accessToken === null || $this->accessToken === '') {
            throw new AuthenticationException('Hesap verisi için PSU onayından gelen Bearer token gerekli.');
        }
        if ($consentId === '') {
            throw new ValidationException('Consent-ID zorunlu. Olmadan istek 400 FORMAT_INVALID döner.');
        }
        $headers['Authorization'] = 'Bearer ' . $this->accessToken;
        $headers['Consent-ID'] = $consentId;

        return $this->certificateRequest($method, $path, [
            'query' => $query,
            'headers' => $headers,
        ]);
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    private function withRequestId(array $headers): array
    {
        foreach ($headers as $name => $value) {
            if (strcasecmp($name, 'X-Request-ID') === 0 && $value !== '') {
                return $headers;
            }
        }
        $headers['X-Request-ID'] = Uuid::v4();

        return $headers;
    }

    /**
     * @return array<string, string>
     */
    private function stringHeaders(mixed $headers): array
    {
        if (!is_array($headers)) {
            return [];
        }
        $result = [];
        foreach ($headers as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $result[$name] = $value;
            }
        }

        return $result;
    }

    private function product(PaymentProduct|string $product): string
    {
        if ($product instanceof PaymentProduct) {
            return $product->value;
        }
        $allowed = array_map(static fn (PaymentProduct $item): string => $item->value, PaymentProduct::cases());
        if (!in_array($product, $allowed, true)) {
            throw new ValidationException(
                'payment-product şunlardan biri olmalı: ' . implode(', ', $allowed)
            );
        }

        return $product;
    }
}
