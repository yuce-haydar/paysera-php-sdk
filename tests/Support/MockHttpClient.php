<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

final class MockHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface|Throwable> */
    private array $queue = [];

    /**
     * @param array<string, string> $headers
     */
    public function queue(int $status, string $body = '', array $headers = []): void
    {
        $this->queue[] = new Response($status, $headers, $body);
    }

    public function queueException(Throwable $exception): void
    {
        $this->queue[] = $exception;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        if ($this->queue === []) {
            throw new RuntimeException('Sırada yanıt yok: ' . $request->getMethod() . ' ' . (string) $request->getUri());
        }

        $next = array_shift($this->queue);
        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }
}
