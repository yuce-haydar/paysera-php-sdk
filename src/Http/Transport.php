<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

use Kikko\Paysera\Exception\ApiException;
use Kikko\Paysera\Exception\AuthenticationException;
use Kikko\Paysera\Exception\PayseraException;
use Kikko\Paysera\Support\Json;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * PSR-18 taşıyıcı. Kimlik doğrulama her denemede yeniden uygulanır; MAC nonce tek kullanımlıktır.
 */
final class Transport
{
    public function __construct(
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
        private readonly TransportConfig $config = new TransportConfig(),
        private readonly ?RequestAuthenticator $authenticator = null,
    ) {
    }

    /**
     * @param array{
     *     query?: array<string, mixed>,
     *     json?: array<mixed>|object,
     *     form?: array<string, mixed>,
     *     body?: string,
     *     headers?: array<string, string>,
     *     accept?: string,
     *     retry_unsafe?: bool
     * } $options
     * @return array<mixed>
     */
    public function send(string $method, string $url, array $options = [], ?RequestAuthenticator $authenticator = null): array
    {
        $raw = $this->sendRaw($method, $url, $options, $authenticator);
        if ($raw === '') {
            return [];
        }

        $trimmed = ltrim($raw);
        if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) {
            return ['raw' => $raw];
        }

        return Json::decode($raw);
    }

    /**
     * @param array{
     *     query?: array<string, mixed>,
     *     json?: array<mixed>|object,
     *     form?: array<string, mixed>,
     *     body?: string,
     *     headers?: array<string, string>,
     *     accept?: string,
     *     retry_unsafe?: bool
     * } $options
     */
    public function sendRaw(string $method, string $url, array $options = [], ?RequestAuthenticator $authenticator = null): string
    {
        $method = strtoupper($method);
        $auth = $authenticator ?? $this->authenticator;
        $attempt = 0;
        $authRetried = false;
        $retryUnsafe = (bool) ($options['retry_unsafe'] ?? $this->config->retryUnsafe);

        while (true) {
            $request = $this->buildRequest($method, $url, $options);
            if ($auth !== null) {
                $request = $auth->authenticate($request);
            }

            try {
                $response = $this->http->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                if ($this->canRetry($method, $attempt, true, $retryUnsafe, null)) {
                    $attempt++;
                    $this->pause($attempt, null);
                    continue;
                }
                throw new PayseraException('Paysera isteği başarısız: ' . $exception->getMessage(), 0, $exception);
            }

            $status = $response->getStatusCode();
            if ($status === 401 && $auth instanceof InvalidatableAuthenticator && !$authRetried) {
                $auth->invalidate();
                $authRetried = true;
                continue;
            }
            if ($status === 401) {
                throw new AuthenticationException(
                    ApiException::fromHttp($status, (string) $response->getBody())->getMessage()
                );
            }
            if ($status >= 400) {
                if ($this->canRetry($method, $attempt, false, $retryUnsafe, $status)) {
                    $attempt++;
                    $this->pause($attempt, $response);
                    continue;
                }
                throw ApiException::fromHttp($status, (string) $response->getBody());
            }

            return (string) $response->getBody();
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function buildRequest(string $method, string $url, array $options): RequestInterface
    {
        $query = $options['query'] ?? null;
        if (is_array($query) && $query !== []) {
            /** @var array<string, mixed> $query */
            $qs = QueryString::build($query);
            if ($qs !== '') {
                $url .= (str_contains($url, '?') ? '&' : '?') . $qs;
            }
        }

        $headers = [
            'User-Agent' => $this->config->userAgent,
            'Accept' => is_string($options['accept'] ?? null) ? $options['accept'] : 'application/json',
        ];
        $extra = $options['headers'] ?? [];
        if (is_array($extra)) {
            foreach ($extra as $name => $value) {
                if (is_string($name) && (is_string($value) || is_int($value))) {
                    $headers[$name] = (string) $value;
                }
            }
        }

        $body = null;
        if (array_key_exists('json', $options)) {
            $payload = $options['json'];
            if (is_array($payload) || is_object($payload)) {
                $body = Json::encode($payload);
                $headers['Content-Type'] = 'application/json';
            }
        } elseif (isset($options['form']) && is_array($options['form'])) {
            /** @var array<string, mixed> $form */
            $form = $options['form'];
            $body = QueryString::build($form);
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        } elseif (isset($options['body']) && is_string($options['body'])) {
            $body = $options['body'];
            if (!isset($headers['Content-Type'])) {
                $headers['Content-Type'] = 'application/octet-stream';
            }
        }

        $request = $this->requests->createRequest($method, $url);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request->withBody($this->streams->createStream($body));
        }

        return $request;
    }

    private function canRetry(string $method, int $attempt, bool $connectionError, bool $retryUnsafe, ?int $status): bool
    {
        if ($attempt >= $this->config->retries) {
            return false;
        }
        if ($connectionError) {
            return $retryUnsafe || $this->isIdempotent($method);
        }
        if ($status === 429) {
            return true;
        }
        if ($status !== null && $status >= 500) {
            return $retryUnsafe || $this->isIdempotent($method);
        }

        return false;
    }

    private function isIdempotent(string $method): bool
    {
        return in_array($method, ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'], true);
    }

    private function pause(int $attempt, ?ResponseInterface $response): void
    {
        $delayMs = $this->config->retryDelayMs * (2 ** max(0, $attempt - 1));
        if ($delayMs > 5000) {
            $delayMs = 5000;
        }
        if ($response !== null) {
            $retryAfter = $response->getHeaderLine('Retry-After');
            if ($retryAfter !== '' && ctype_digit($retryAfter)) {
                $delayMs = min(5000, ((int) $retryAfter) * 1000);
            }
        }
        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }
}
