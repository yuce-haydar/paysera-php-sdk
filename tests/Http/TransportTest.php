<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Http;

use Kikko\Paysera\Exception\ApiException;
use Kikko\Paysera\Exception\AuthenticationException;
use Kikko\Paysera\Http\MacAuthenticator;
use Kikko\Paysera\Http\MacCredentials;
use Kikko\Paysera\Tests\Support\FakeNetworkError;
use Kikko\Paysera\Tests\Support\MockHttpClient;
use Kikko\Paysera\Tests\Support\TransportFactory;
use PHPUnit\Framework\TestCase;

final class TransportTest extends TestCase
{
    public function test_get_retries_server_errors_and_post_does_not(): void
    {
        $http = new MockHttpClient();
        $http->queue(503, 'nope');
        $http->queue(200, '{"ok":true}');
        $transport = TransportFactory::make($http, retries: 1);

        $result = $transport->send('GET', 'https://wallet.paysera.com/rest/v1/wallet/me');

        self::assertSame(['ok' => true], $result);
        self::assertCount(2, $http->requests);

        $post = new MockHttpClient();
        $post->queue(500, '{"error":"boom"}');
        $postTransport = TransportFactory::make($post, retries: 2);

        try {
            $postTransport->send('POST', 'https://wallet.paysera.com/transfer/rest/v1/transfers', [
                'json' => ['a' => 1],
            ]);
            self::fail('POST 500 yeniden denenmeden hata vermeli');
        } catch (ApiException $exception) {
            self::assertSame(500, $exception->statusCode);
        }
        self::assertCount(1, $post->requests);
    }

    public function test_post_retries_429_and_connection_errors_stay_bounded(): void
    {
        $http = new MockHttpClient();
        $http->queue(429, 'slow', ['Retry-After' => '0']);
        $http->queue(201, '{"id":"1"}');
        $transport = TransportFactory::make($http, retries: 1);

        $result = $transport->send('POST', 'https://example.test/transfers', ['json' => ['a' => 1]]);

        self::assertSame(['id' => '1'], $result);
        self::assertCount(2, $http->requests);

        $failing = new MockHttpClient();
        $failing->queueException(new FakeNetworkError('kapandı'));
        $failingTransport = TransportFactory::make($failing, retries: 0);
        $this->expectException(\Kikko\Paysera\Exception\PayseraException::class);
        $failingTransport->send('GET', 'https://example.test/wallet/me');
    }

    public function test_401_is_authentication_exception_and_mac_header_is_sent(): void
    {
        $http = new MockHttpClient();
        $http->queue(401, '{"error":"unauthorized","error_description":"bad mac"}');
        $auth = new MacAuthenticator(
            new MacCredentials('id', 'key'),
            new FixedClock(10),
            new FixedNonce('n'),
        );
        $transport = TransportFactory::make($http, $auth);

        try {
            $transport->send('GET', 'https://wallet.paysera.com/rest/v1/wallet/me');
            self::fail('401 bekleniyordu');
        } catch (AuthenticationException $exception) {
            self::assertStringContainsString('bad mac', $exception->getMessage());
        }

        self::assertStringStartsWith('MAC ', $http->requests[0]->getHeaderLine('Authorization'));
    }

    public function test_api_exception_exposes_status_and_properties(): void
    {
        $exception = ApiException::fromHttp(422, '{"error":"invalid_properties","error_description":"Validation failed","error_properties":{"amount":["big"]}}');

        self::assertSame(422, $exception->statusCode);
        self::assertSame('invalid_properties', $exception->errorCode);
        self::assertSame(['amount' => ['big']], $exception->errorProperties);
    }
}
