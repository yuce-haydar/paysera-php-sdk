<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Laravel;

use Kikko\Paysera\Checkout\Classic\Codec;
use Kikko\Paysera\PayseraClient;
use PHPUnit\Framework\TestCase;

final class ClientConfigTest extends TestCase
{
    public function test_string_test_flag_enables_classic_test_payment(): void
    {
        self::assertInstanceOf(PayseraClient::class, PayseraClient::fromConfig([
            'checkout' => [
                'classic' => ['project_id' => '42', 'sign_password' => 'pw', 'test' => '1'],
            ],
        ]));
        $configured = PayseraClient::fromConfig([
            'checkout' => [
                'classic' => ['project_id' => '42', 'sign_password' => 'pw', 'test' => 'true'],
            ],
        ]);
        $signed = $configured->classic()->paymentRequest([
            'orderid' => '1',
            'amount' => 100,
            'currency' => 'EUR',
            'accepturl' => 'https://shop.test/ok',
            'cancelurl' => 'https://shop.test/no',
            'callbackurl' => 'https://shop.test/cb',
        ]);
        self::assertStringContainsString('test=1', Codec::decode($signed->data));
    }
}
