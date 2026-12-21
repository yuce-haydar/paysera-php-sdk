<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

use Kikko\Paysera\Exception\AuthenticationException;

/**
 * Checkout Modern client_credentials token'ı.
 *
 * POST {tokenUrl}
 * grant_type=client_credentials&client_id=...&client_secret=...
 */
final class OAuthTokenProvider
{
    private ?string $accessToken = null;

    private int $expiresAt = 0;

    public function __construct(
        private readonly Transport $transport,
        private readonly string $tokenUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly ?string $scope = null,
        private readonly Clock $clock = new SystemClock(),
    ) {
    }

    public function getToken(): string
    {
        if ($this->clientId === '' || $this->clientSecret === '') {
            throw new AuthenticationException(
                'Checkout Modern client_id ve client_secret gerekli. Proje Integrations sayfasından alınır.'
            );
        }
        if ($this->accessToken !== null && $this->clock->now() < $this->expiresAt) {
            return $this->accessToken;
        }

        $form = [
            'grant_type' => 'client_credentials',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ];
        if ($this->scope !== null && $this->scope !== '') {
            $form['scope'] = $this->scope;
        }

        $payload = $this->transport->send('POST', $this->tokenUrl, [
            'form' => $form,
            'retry_unsafe' => true,
        ]);

        $token = $payload['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new AuthenticationException('Token yanıtında access_token yok.');
        }

        $ttl = 60;
        if (isset($payload['expires_in']) && is_numeric($payload['expires_in'])) {
            $ttl = max(1, (int) $payload['expires_in'] - 30);
        }

        $this->accessToken = $token;
        $this->expiresAt = $this->clock->now() + $ttl;

        return $token;
    }

    public function invalidate(): void
    {
        $this->accessToken = null;
        $this->expiresAt = 0;
    }
}
