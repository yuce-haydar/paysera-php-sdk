<?php

declare(strict_types=1);

namespace Kikko\Paysera\Sms;

use Kikko\Paysera\Exception\ApiException;
use Kikko\Paysera\Exception\AuthenticationException;
use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\ApiClient;

/**
 * LightSMS.
 *
 * Taban: https://www.lightsms.com/external/get/
 * Her istek login, timestamp ve signature ister. Timestamp 10 saniye geçerlidir.
 * Ayrı sandbox yoktur; deneme mesajları gerçek ücretlendirilir.
 *
 * Doğrulanmış betikler: timestamp.php, send.php, status.php, senders.php.
 * Diğer betikler (bakiye, kara liste, şablon) için call() kullanın; betik adını resmi referanstan alın.
 */
final class LightSmsClient extends ApiClient
{
    public function __construct(
        \Kikko\Paysera\Http\Transport $transport,
        string $baseUrl,
        private readonly string $login,
        private readonly string $apiKey,
    ) {
        parent::__construct($transport, $baseUrl, null);
    }

    public function getTimestamp(): string
    {
        $raw = trim($this->requestRaw('GET', 'timestamp.php', [
            'accept' => 'text/plain, */*',
        ]));
        if ($raw === '' || !preg_match('/^\d+$/', $raw)) {
            throw new ApiException('LightSMS timestamp sayı değil.', 0, null, $raw);
        }

        return $raw;
    }

    /**
     * GET send.php
     * phone virgülle en fazla 100 numara. sendingTime "YYYY-MM-DD HH:MM:SS".
     *
     * @return array<mixed>
     */
    public function send(string $phone, string $text, string $sender, ?string $sendingTime = null): array
    {
        $params = [
            'phone' => $phone,
            'text' => $text,
            'sender' => $sender,
        ];
        if ($sendingTime !== null && $sendingTime !== '') {
            $params['sendingTime'] = $sendingTime;
        }

        return $this->call('send.php', $params);
    }

    /**
     * GET status.php
     *
     * @return array<mixed>
     */
    public function getStatus(string $smsId): array
    {
        return $this->call('status.php', ['sms_id' => $smsId]);
    }

    /**
     * GET senders.php
     *
     * @return array<mixed>
     */
    public function getSenders(): array
    {
        return $this->call('senders.php', []);
    }

    /**
     * Belgelenmiş bir betiği imzalar. $script "balance.php" gibi dosya adıdır.
     * Betik adını uydurmayın; resmi LightSMS referansındaki adı kullanın.
     *
     * @param array<string, scalar> $params
     * @return array<mixed>
     */
    public function call(string $script, array $params = []): array
    {
        if ($this->login === '' || $this->apiKey === '') {
            throw new AuthenticationException('LightSMS login ve API anahtarı gerekli. Anahtar istekte gönderilmez.');
        }
        if (!preg_match('/^[a-z0-9_-]+\.php$/', $script)) {
            throw new ValidationException('LightSMS betik adı resmi referanstaki *.php dosyası olmalı.');
        }

        $timestamp = $this->getTimestamp();
        $query = ['login' => $this->login, 'timestamp' => $timestamp, 'return' => 'json'];
        foreach ($params as $key => $value) {
            if ($key === 'signature' || $key === 'login' || $key === 'timestamp') {
                continue;
            }
            $query[$key] = (string) $value;
        }
        $query['signature'] = LightSmsSigner::sign($query, $this->apiKey);

        $response = $this->request('GET', $script, [
            'query' => $query,
            'accept' => 'application/json, text/plain, */*',
        ]);
        $this->assertAccepted($response);

        return $response;
    }

    /**
     * @param array<mixed> $response
     */
    private function assertAccepted(array $response): void
    {
        if (isset($response['error']) && is_scalar($response['error']) && (string) $response['error'] !== '0') {
            throw new ApiException(
                'LightSMS hata kodu ' . (string) $response['error'],
                0,
                (string) $response['error'],
                isset($response['raw']) && is_string($response['raw']) ? $response['raw'] : ''
            );
        }
        foreach ($response as $value) {
            if (!is_array($value) || !isset($value['error'])) {
                continue;
            }
            if (is_scalar($value['error']) && (string) $value['error'] !== '0') {
                throw new ApiException('LightSMS alıcı hata kodu ' . (string) $value['error'], 0, (string) $value['error']);
            }
        }
    }
}
