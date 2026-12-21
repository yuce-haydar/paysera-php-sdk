<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Checkout\Modern;

use Kikko\Paysera\Checkout\Modern\CheckoutModernClient;
use Kikko\Paysera\Checkout\Modern\OrderStatus;
use Kikko\Paysera\Checkout\Modern\WebhookVerifier;
use Kikko\Paysera\Exception\SignatureVerificationException;
use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\BearerAuthenticator;
use Kikko\Paysera\Http\OAuthAuthenticator;
use Kikko\Paysera\Http\OAuthTokenProvider;
use Kikko\Paysera\Tests\Http\FixedClock;
use Kikko\Paysera\Tests\Support\MockHttpClient;
use Kikko\Paysera\Tests\Support\TransportFactory;
use PHPUnit\Framework\TestCase;

final class CheckoutModernTest extends TestCase
{
    public function test_oauth_and_order_payment_link_and_methods(): void
    {
        $tokens = new MockHttpClient();
        $tokens->queue(200, '{"access_token":"tok-1","expires_in":3600}');
        $tokens->queue(200, '{"access_token":"tok-2","expires_in":3600}');
        $api = new MockHttpClient();
        $api->queue(401, '{"error":"unauthorized"}');
        $api->queue(201, '{"order_id":"ord-1","id":"ord-1"}');
        $api->queue(201, '{"payment_URL":"https://pay.test/abc","link_id":"lnk-1"}');
        $api->queue(200, '{"items":[{"key":"card"}]}');

        $provider = new OAuthTokenProvider(
            TransportFactory::make($tokens),
            'https://api.paysera.com/auth/realms/Paysera/protocol/openid-connect/token',
            'client',
            'secret',
            clock: new FixedClock(1_000),
        );
        $client = new CheckoutModernClient(
            TransportFactory::make($api),
            'https://api.paysera.com',
            new OAuthAuthenticator($provider),
            'secret',
        );

        $started = $client->startCheckout(
            [
                'purchase' => ['reference' => 'ORDER-1', 'amount' => 1000, 'currency' => 'EUR'],
                'redirect_urls' => [
                    'success_url' => 'https://shop.test/ok',
                    'failure_url' => 'https://shop.test/fail',
                    'callback_url' => 'https://shop.test/hook',
                ],
            ],
            ['name' => 'Order', 'experience' => ['language' => 'tr']],
        );

        self::assertSame('ord-1', $started['order']['order_id']);
        self::assertSame('https://pay.test/abc', $started['payment_link']['payment_URL']);
        self::assertSame('Bearer tok-2', $api->requests[1]->getHeaderLine('Authorization'));
        self::assertStringContainsString('grant_type=client_credentials', (string) $tokens->requests[0]->getBody());

        $methods = $client->getPaymentMethods(['amount' => 1000, 'currency' => 'EUR']);
        self::assertSame('card', $methods['items'][0]['key']);
        self::assertStringContainsString('amount=1000&currency=EUR', (string) $api->requests[3]->getUri());
    }

    public function test_list_update_and_refunds(): void
    {
        $http = new MockHttpClient();
        $http->queue(200, '{"items":[]}');
        $http->queue(200, '{"order_id":"ord-1"}');
        $http->queue(200, '{"eligible":true,"remaining_refundable":1000}');
        $http->queue(201, '{"refund_id":"ref-1","status":"initiated"}');
        $http->queue(200, '{"id":"ref-1","status":"completed"}');
        $client = $this->client($http);

        $client->listOrders(['status' => ['paid', 'canceled'], 'size' => 50]);
        $uri = (string) $http->requests[0]->getUri();
        self::assertStringContainsString('status=paid&status=canceled', $uri);
        self::assertStringNotContainsString('status%5B', $uri);
        self::assertStringNotContainsString('status[]', $uri);

        $client->updateOrder('ord-1', ['amount' => 3000, 'currency' => 'EUR']);
        self::assertSame('PATCH', $http->requests[1]->getMethod());

        $client->getRefundEligibility('pay-1');
        $client->createRefund('pay-1', 1000, 'EUR', 'idem-1', 'REF-1');
        self::assertSame('idem-1', $http->requests[3]->getHeaderLine('Idempotency-Key'));
        self::assertStringContainsString('/payments/pay-1/refunds', (string) $http->requests[3]->getUri());
        $body = json_decode((string) $http->requests[3]->getBody(), true);
        self::assertSame(1000, $body['amount']);

        $refund = $client->getRefund('pay-1', 'ref-1');
        self::assertSame('completed', $refund['status']);
        self::assertSame(OrderStatus::Paid, OrderStatus::fromPaysera('paid'));
        self::assertSame(OrderStatus::Canceled, OrderStatus::fromPaysera('cancelled'));
    }

    public function test_webhook_verifies_raw_body_and_rejects_tampering(): void
    {
        $body = '{"event":{"type":"payment","name":"status_updated"},"is_test":true}';
        $secret = 'client-secret';
        $signature = hash_hmac('sha256', $body, $secret);
        $event = (new WebhookVerifier($secret))->verify($body, [
            'X-Paysera-Signature' => $signature,
            'X-Paysera-Signature-Alg' => 'HMAC-SHA256',
            'X-Paysera-Callback-Id' => 'cb-9',
        ]);

        self::assertSame('payment/status_updated', $event->qualifiedName());
        self::assertTrue($event->isKnown());
        self::assertSame('cb-9', $event->callbackId());
        self::assertTrue($event->isTest());

        $client = new CheckoutModernClient(
            TransportFactory::make(new MockHttpClient()),
            'https://api.paysera.com',
            new BearerAuthenticator('tok'),
            $secret,
        );
        self::assertTrue($client->parseWebhook($body, ['x-paysera-signature' => strtoupper($signature)])->isKnown());

        $this->expectException(SignatureVerificationException::class);
        (new WebhookVerifier($secret))->verify($body . ' ', ['X-Paysera-Signature' => $signature]);
    }

    public function test_webhook_accepts_laravel_header_lists(): void
    {
        $body = '{"event":{"type":"payment","name":"status_updated"},"is_test":false}';
        $secret = 'client-secret';
        $signature = hash_hmac('sha256', $body, $secret);
        $event = (new WebhookVerifier($secret))->verify($body, [
            'X-Paysera-Signature' => [$signature],
            'X-Paysera-Signature-Alg' => ['HMAC-SHA256'],
            'X-Paysera-Callback-Id' => ['cb-laravel'],
        ]);

        self::assertSame('cb-laravel', $event->callbackId());
        self::assertTrue($event->isKnown());
        self::assertFalse($event->isTest());
    }

    public function test_order_without_amount_is_rejected_locally(): void
    {
        $client = $this->client(new MockHttpClient());
        $this->expectException(ValidationException::class);
        $client->createOrder(['purchase' => ['reference' => '1', 'currency' => 'EUR']]);
    }

    private function client(MockHttpClient $http): CheckoutModernClient
    {
        return new CheckoutModernClient(
            TransportFactory::make($http),
            'https://api.paysera.com',
            new BearerAuthenticator('tok'),
            'secret',
        );
    }
}
