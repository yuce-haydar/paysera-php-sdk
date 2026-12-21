<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

use Kikko\Paysera\Exception\AuthenticationException;
use Psr\Http\Message\RequestInterface;

/**
 * Paysera MAC imzası.
 *
 * Normalize dize, her satırın sonunda `\n` olacak şekilde şunları birleştirir:
 * timestamp, nonce, HTTP metodu, yol + sorgu, küçük harf host, port (HTTPS için her zaman 443), ext.
 * mac = Base64(HMAC-SHA256(mac_key, normalize dize)).
 *
 * Gövde varsa ext `body_hash=` + urlencode(Base64(SHA-256(gövde))) olur.
 * Gövde yoksa body_hash yazılmaz.
 */
final class MacAuthenticator implements RequestAuthenticator
{
    public function __construct(
        private readonly MacCredentials $credentials,
        private readonly Clock $clock = new SystemClock(),
        private readonly NonceGenerator $nonces = new RandomNonceGenerator(),
    ) {
    }

    public function authenticate(RequestInterface $request): RequestInterface
    {
        if ($this->credentials->id === '' || $this->credentials->key === '') {
            throw new AuthenticationException('MAC id ve mac_key boş olamaz.');
        }
        if (strtolower($this->credentials->algorithm) !== 'hmac-sha-256') {
            throw new AuthenticationException(
                'Yalnızca hmac-sha-256 MAC algoritması uygulanır. Paysera farklı bir mac_algorithm verdiyse destek ekibine sorun.'
            );
        }

        $body = (string) $request->getBody();
        if ($request->getBody()->isSeekable()) {
            $request->getBody()->rewind();
        }

        $timestamp = (string) $this->clock->now();
        $nonce = $this->nonces->generate();
        $ext = $this->buildExt($body);
        $mac = $this->sign($request, $timestamp, $nonce, $ext);

        $header = sprintf(
            'MAC id="%s", ts="%s", nonce="%s", mac="%s"',
            $this->credentials->id,
            $timestamp,
            $nonce,
            $mac
        );
        if ($ext !== '') {
            $header .= ', ext="' . $ext . '"';
        }

        return $request->withHeader('Authorization', $header);
    }

    /**
     * Testlerin ve hata ayıklamanın aynı dizeyi üretmesi için açık bırakıldı.
     */
    public function normalizedString(RequestInterface $request, string $timestamp, string $nonce, string $ext): string
    {
        $uri = $request->getUri();
        $path = $uri->getPath();
        if ($path === '') {
            $path = '/';
        }
        $query = $uri->getQuery();
        $requestUri = $query === '' ? $path : $path . '?' . $query;
        $scheme = strtolower($uri->getScheme());
        $port = $scheme === 'http' ? '80' : '443';

        return implode("\n", [
            $timestamp,
            $nonce,
            strtoupper($request->getMethod()),
            $requestUri,
            strtolower($uri->getHost()),
            $port,
            $ext,
        ]) . "\n";
    }

    public function sign(RequestInterface $request, string $timestamp, string $nonce, string $ext): string
    {
        $normalized = $this->normalizedString($request, $timestamp, $nonce, $ext);

        return base64_encode(hash_hmac('sha256', $normalized, $this->credentials->key, true));
    }

    public function buildExt(string $body): string
    {
        $parts = [];
        if ($body !== '') {
            $hash = base64_encode(hash('sha256', $body, true));
            $parts[] = 'body_hash=' . urlencode($hash);
        }
        if ($this->credentials->projectId !== null && $this->credentials->projectId !== '') {
            $parts[] = 'project_id=' . urlencode($this->credentials->projectId);
        }
        if ($this->credentials->locationId !== null && $this->credentials->locationId !== '') {
            $parts[] = 'location_id=' . urlencode($this->credentials->locationId);
        }

        return implode('&', $parts);
    }
}
