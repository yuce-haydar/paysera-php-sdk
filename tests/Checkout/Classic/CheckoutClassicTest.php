<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Checkout\Classic;

use Kikko\Paysera\Checkout\Classic\CallbackParser;
use Kikko\Paysera\Checkout\Classic\CallbackResponse;
use Kikko\Paysera\Checkout\Classic\CheckoutClassicClient;
use Kikko\Paysera\Checkout\Classic\Codec;
use Kikko\Paysera\Checkout\Classic\PaymentStatus;
use Kikko\Paysera\Checkout\Classic\PublicKeyProvider;
use Kikko\Paysera\Exception\SignatureVerificationException;
use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Support\Money;
use Kikko\Paysera\Tests\Support\MockHttpClient;
use Kikko\Paysera\Tests\Support\TransportFactory;
use PHPUnit\Framework\TestCase;

final class CheckoutClassicTest extends TestCase
{
    public function test_request_roundtrip_ss1_redirect_and_form(): void
    {
        $client = new CheckoutClassicClient('123456', 'top-secret');
        $signed = $client->paymentRequest(
            $client->builder()
                ->orderId('ORDER-1')
                ->amountFromDecimal('10.00', 'EUR')
                ->acceptUrl('https://shop.test/accept')
                ->cancelUrl('https://shop.test/cancel')
                ->callbackUrl('https://shop.test/callback')
                ->language('ENG')
                ->email('ada@shop.test')
                ->test(true)
        );

        $decoded = Codec::parseQuery(Codec::decode($signed->data));
        self::assertSame('1000', $decoded['amount']);
        self::assertSame('EUR', $decoded['currency']);
        self::assertSame('1', $decoded['test']);
        self::assertSame(md5($signed->data . 'top-secret'), $signed->sign);
        self::assertStringStartsWith('https://www.paysera.com/pay/?', $signed->redirectUrl());
        self::assertStringContainsString('name="data"', $signed->toHtml());
        self::assertStringNotContainsString('top-secret', $signed->toHtml());
        self::assertStringNotContainsString('top-secret', $signed->redirectUrl());
    }

    public function test_array_request_and_validation(): void
    {
        $client = new CheckoutClassicClient('9', 'pw');
        $signed = $client->paymentRequest([
            'orderid' => '44',
            'amount' => 250,
            'currency' => 'USD',
            'accepturl' => 'https://shop.test/ok',
            'cancelurl' => 'https://shop.test/no',
            'callbackurl' => 'https://shop.test/cb',
        ]);
        $decoded = Codec::parseQuery(Codec::decode($signed->data));
        self::assertSame('9', $decoded['projectid']);
        self::assertSame('250', $decoded['amount']);

        $this->expectException(ValidationException::class);
        $client->builder()->orderId(str_repeat('a', 41));
    }

    public function test_ss2_and_ss1_verification_and_rejection(): void
    {
        $password = 'top-secret';
        $data = $this->encoded([
            'projectid' => '123',
            'orderid' => '99',
            'amount' => '1000',
            'currency' => 'EUR',
            'status' => '1',
            'test' => '0',
            'version' => '1.8',
            'name' => 'Ada',
            'surename' => 'Lovelace',
        ]);
        [$public, $private] = $this->keyPair();
        $ss2 = $this->sign($data, $private, OPENSSL_ALGO_SHA1);
        $ss3 = $this->sign($data, $private, OPENSSL_ALGO_SHA256);
        $ss1 = Codec::signSs1($data, $password);

        $parser = new CallbackParser(new PublicKeyProvider($public), $password, '123');
        $callback = $parser->parse([
            'data' => $data,
            'ss1' => $ss1,
            'ss2' => $ss2,
            'ss3' => $ss3,
        ]);

        $status = $callback->status();
        self::assertSame(PaymentStatus::Paid, $status);
        self::assertNotNull($status);
        self::assertTrue($status->confirmsOrder());
        self::assertSame('Ada', $callback->name());
        self::assertSame('Lovelace', $callback->surname());
        self::assertTrue($callback->confirmsPayment('99', 1000, 'EUR'));
        self::assertFalse($callback->confirmsPayment('99', 1000, 'EUR', true));
        self::assertFalse($callback->confirmsPayment('99', 999, 'EUR'));
        self::assertSame(CallbackResponse::OK, CallbackResponse::ok());

        $tampered = substr($data, 0, -1) . ($data[-1] === 'A' ? 'B' : 'A');
        try {
            $parser->parse(['data' => $tampered, 'ss1' => Codec::signSs1($tampered, $password), 'ss2' => $ss2]);
            self::fail('Bozuk ss2 kabul edilmemeli');
        } catch (SignatureVerificationException) {
            self::assertTrue(true);
        }

        try {
            $parser->parse(['data' => $data, 'ss1' => 'deadbeef', 'ss2' => $ss2]);
            self::fail('Hatalı ss1 kabul edilmemeli');
        } catch (SignatureVerificationException) {
            self::assertTrue(true);
        }
    }

    public function test_ss1_fallback_and_default_requires_ss2(): void
    {
        $data = $this->encoded([
            'projectid' => '5',
            'orderid' => '1',
            'status' => '1',
            'amount' => '10',
            'currency' => 'EUR',
        ]);
        $parser = new CallbackParser(new PublicKeyProvider('not-used'), 'pw', '5');
        $this->expectException(SignatureVerificationException::class);
        $parser->parse(['data' => $data, 'ss1' => Codec::signSs1($data, 'pw')]);
    }

    public function test_ss1_fallback_can_be_enabled(): void
    {
        $data = $this->encoded([
            'projectid' => '5',
            'orderid' => '1',
            'status' => '2',
            'amount' => '10',
            'currency' => 'EUR',
            'test' => '1',
        ]);
        $parser = new CallbackParser(new PublicKeyProvider('not-used'), 'pw', '5', true, true);
        $callback = $parser->parse(['data' => $data, 'ss1' => Codec::signSs1($data, 'pw')]);

        self::assertSame(PaymentStatus::Accepted, $callback->status());
        self::assertTrue($callback->isTest());
        self::assertFalse($callback->confirmsPayment('1', 10, 'EUR', true));
    }

    public function test_version_19_amount_is_major_units_and_encrypted_callback(): void
    {
        $data = $this->encoded([
            'projectid' => '5',
            'orderid' => '7',
            'status' => '1',
            'version' => '1.9',
            'request_amount' => '12.5',
            'request_currency' => 'EUR',
            'pay_amount' => '12.50',
            'pay_currency' => 'EUR',
            'test' => '0',
        ]);
        [$public, $private] = $this->keyPair();
        $parser = new CallbackParser(new PublicKeyProvider($public), 'pw', '5');
        $callback = $parser->parse([
            'data' => $data,
            'ss2' => $this->sign($data, $private, OPENSSL_ALGO_SHA1),
        ]);

        self::assertSame(1250, $callback->orderAmountMinor());
        self::assertSame(1250, $callback->paidAmountMinor());
        self::assertTrue($callback->isSpecification19());
        self::assertTrue($callback->confirmsPayment('7', Money::fromDecimal('12.50', 'EUR'), 'EUR'));

        $password = str_repeat('k', 32);
        $plain = http_build_query([
            'projectid' => '5',
            'orderid' => '8',
            'status' => '1',
            'amount' => '300',
            'currency' => 'EUR',
            'version' => '1.8',
        ]);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $password, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        self::assertNotFalse($cipher);
        $encoded = Codec::encode($iv . $cipher . $tag);
        $encrypted = (new CallbackParser(new PublicKeyProvider('unused'), $password, '5'))->parse(['data' => $encoded]);
        self::assertTrue($encrypted->confirmsPayment('8', 300, 'EUR'));
    }

    public function test_payment_methods_are_filtered_by_country(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0"?>
            <payment_types_document>
              <country code="tr" title="Turkey">
                <payment_group title="Cards">
                  <payment_type key="card" title="Card" logo_url="https://cdn.test/card.png" min_amount="100" max_amount="500000" currency="EUR"/>
                </payment_group>
              </country>
              <country code="lt" title="Lithuania">
                <payment_type key="hanza" title="Swedbank"/>
              </country>
            </payment_types_document>
            XML;
        $http = new MockHttpClient();
        $http->queue(200, $xml, ['Content-Type' => 'application/xml']);
        $client = new CheckoutClassicClient(
            '6028',
            'pw',
            transport: TransportFactory::make($http),
        );

        $methods = $client->getPaymentMethods('EUR', 1000, 'en', 'TR');

        self::assertCount(1, $methods);
        self::assertSame('card', $methods[0]->key);
        self::assertSame('Turkey', $methods[0]->countryTitle);
        self::assertSame('100', $methods[0]->minAmount);
        $uri = (string) $http->requests[0]->getUri();
        self::assertSame(
            'https://www.paysera.com/payment-methods/6028/currency:EUR/amount:1000/language:en',
            $uri
        );
    }

    public function test_project_mismatch_is_rejected(): void
    {
        $data = $this->encoded(['projectid' => '1', 'orderid' => '2', 'status' => '1']);
        [$public, $private] = $this->keyPair();
        $parser = new CallbackParser(new PublicKeyProvider($public), null, '9');

        $this->expectException(ValidationException::class);
        $parser->parse(['data' => $data, 'ss2' => $this->sign($data, $private, OPENSSL_ALGO_SHA1)]);
    }

    /**
     * @param array<string, string> $fields
     */
    private function encoded(array $fields): string
    {
        return Codec::encode(http_build_query($fields, '', '&'));
    }

    /**
     * @return array{0: string, 1: \OpenSSLAsymmetricKey}
     */
    private function keyPair(): array
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);

        return [$details['key'], $key];
    }

    private function sign(string $data, \OpenSSLAsymmetricKey $private, int $algorithm): string
    {
        $raw = '';
        self::assertTrue(openssl_sign($data, $raw, $private, $algorithm));

        return strtr(base64_encode($raw), '+/', '-_');
    }
}
