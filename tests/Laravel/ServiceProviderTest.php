<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Laravel;

use Kikko\Paysera\Laravel\Paysera;
use Kikko\Paysera\Laravel\PayseraServiceProvider;
use Kikko\Paysera\PayseraClient;
use Orchestra\Testbench\TestCase;

final class ServiceProviderTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [PayseraServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Paysera' => Paysera::class,
        ];
    }

    public function test_client_config_and_facade_are_bound(): void
    {
        $client = $this->app->make(PayseraClient::class);
        self::assertInstanceOf(PayseraClient::class, $client);
        self::assertSame($client, $this->app->make('paysera'));
        self::assertSame($client, Paysera::getFacadeRoot());

        self::assertSame('https://www.paysera.com/pay/', config('paysera.checkout.classic.pay_url'));
        self::assertSame('https://api.paysera.com', config('paysera.checkout.modern.base_url'));
        self::assertSame('https://wallet.paysera.com/transfer/rest/v1', config('paysera.transfer.base_url'));
        self::assertSame('https://wallet.paysera.com/rest/v1', config('paysera.wallet.base_url'));
        self::assertSame('https://checkout-eu-a.paysera.com/checkout/rest/v1', config('paysera.recurring.base_url'));
        self::assertSame('https://delivery-api.paysera.com/rest/v1', config('paysera.delivery.base_url'));
        self::assertSame('https://pos.paysera.com/eapi/v1', config('paysera.pos.base_url'));
        self::assertSame('https://www.lightsms.com/external/get/', config('paysera.lightsms.base_url'));
        self::assertSame(
            'https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1',
            config('paysera.open_banking.base_url')
        );
        self::assertTrue(config('paysera.checkout.classic.require_ss2'));
        self::assertFalse(config('paysera.checkout.classic.allow_ss1_fallback'));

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
        self::assertStringContainsString('test=1', \Kikko\Paysera\Checkout\Classic\Codec::decode($signed->data));
    }

    public function test_config_can_be_published(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'paysera-config', '--no-interaction' => true])
            ->assertSuccessful();

        $published = config_path('paysera.php');
        self::assertFileExists($published);
        $contents = (string) file_get_contents($published);
        self::assertStringContainsString('PAYSERA_SIGN_PASSWORD', $contents);
        self::assertStringContainsString('PAYSERA_MAC_KEY', $contents);
        self::assertStringContainsString(
            "\$env('PAYSERA_TEST', \$env('PAYSERA_TEST_MODE', false))",
            $contents
        );
    }
}
