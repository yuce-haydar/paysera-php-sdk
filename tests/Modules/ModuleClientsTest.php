<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Modules;

use Kikko\Paysera\Checkout\Classic\Codec;
use Kikko\Paysera\Checkout\Classic\PublicKeyProvider;
use Kikko\Paysera\Delivery\DeliveryClient;
use Kikko\Paysera\Exception\AuthenticationException;
use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\BearerAuthenticator;
use Kikko\Paysera\Http\MacAuthenticator;
use Kikko\Paysera\Http\MacCredentials;
use Kikko\Paysera\Notification\AccountNotificationParser;
use Kikko\Paysera\OpenBanking\OpenBankingClient;
use Kikko\Paysera\OpenBanking\PaymentProduct;
use Kikko\Paysera\Pos\PosClient;
use Kikko\Paysera\Recurring\RecurringBillingClient;
use Kikko\Paysera\Sms\LightSmsClient;
use Kikko\Paysera\Sms\LightSmsSigner;
use Kikko\Paysera\Tests\Http\FixedClock;
use Kikko\Paysera\Tests\Http\FixedNonce;
use Kikko\Paysera\Tests\Support\MockHttpClient;
use Kikko\Paysera\Tests\Support\TransportFactory;
use Kikko\Paysera\Transfer\TransferClient;
use Kikko\Paysera\Wallet\WalletClient;
use PHPUnit\Framework\TestCase;

final class ModuleClientsTest extends TestCase
{
    public function test_transfer_lifecycle_uses_mac_and_full_path(): void
    {
        $http = new MockHttpClient();
        $http->queue(201, '{"id":"55","status":"new"}');
        $http->queue(200, '{"id":"55","status":"registered"}');
        $http->queue(200, '{"id":"55","status":"signed"}');
        $http->queue(200, '{"id":"55","status":"done"}');
        $http->queue(200, '{"transfers":[]}');
        $http->queue(200, '{}');
        $client = new TransferClient(
            TransportFactory::make($http, $this->mac()),
            'https://wallet.paysera.com/transfer/rest/v1',
        );

        $created = $client->createTransfer([
            'amount' => ['amount' => '10.00', 'currency' => 'EUR'],
            'beneficiary' => ['iban' => 'LT121000011101001000'],
            'payer' => ['account_number' => 'EVP1'],
        ]);
        self::assertSame('new', $created['status']);
        self::assertSame('POST', $http->requests[0]->getMethod());
        self::assertSame(
            'https://wallet.paysera.com/transfer/rest/v1/transfers',
            (string) $http->requests[0]->getUri()
        );
        self::assertStringStartsWith('MAC ', $http->requests[0]->getHeaderLine('Authorization'));

        self::assertSame('registered', $client->registerTransfer('55')['status']);
        self::assertSame('PUT', $http->requests[1]->getMethod());
        self::assertStringEndsWith('/transfers/55/register', (string) $http->requests[1]->getUri());
        self::assertSame('', (string) $http->requests[1]->getBody());

        $client->signTransfer('55', ['signature' => 'sig']);
        self::assertStringContainsString('/sign', (string) $http->requests[2]->getUri());
        $client->getTransfer('55');
        $client->listTransfers(['debit_account_number' => 'EVP1', 'limit' => 20]);
        self::assertStringContainsString('debit_account_number=EVP1', (string) $http->requests[4]->getUri());
        $client->cancelTransfer('55');
        self::assertSame('DELETE', $http->requests[5]->getMethod());

        $bare = new MockHttpClient();
        $guard = new TransferClient(TransportFactory::make($bare), 'https://wallet.paysera.com/transfer/rest/v1');
        $this->expectException(ValidationException::class);
        $guard->listTransfers(['limit' => 20]);
    }

    public function test_wallet_reads_and_writes(): void
    {
        $http = new MockHttpClient();
        foreach ([200, 200, 200, 200, 200, 200, 200, 201, 201, 201, 201] as $status) {
            $http->queue($status, '{"ok":true}');
        }
        $client = new WalletClient(TransportFactory::make($http, $this->mac()), 'https://wallet.paysera.com/rest/v1');

        $client->getWallet('me');
        $client->findWallet(['email' => 'ada@paysera.com']);
        $client->getBalance('14471', ['convert_to' => 'EUR']);
        $client->getStatements('14471', ['limit' => 20, 'direction' => 'in']);
        $client->getReservationStatements('14471');
        $client->hasSufficientAmount('14471', 1000, 'EUR');
        $client->updateWallet('14471', ['description' => 'Ana hesap']);
        $client->createPayment(['price' => 1999, 'currency' => 'EUR', 'description' => 'Sipariş']);
        $client->createTransaction(['payments' => [1], 'redirect_uri' => 'https://shop.test/return']);
        $client->createAllowance(['currency' => 'EUR', 'max_price' => 5000]);
        $client->convertCurrency([
            'account_number' => 'EVP0010001000101',
            'from_currency' => 'EUR',
            'to_currency' => 'USD',
            'to_amount' => 200,
            'max_from_amount' => 150,
        ]);

        self::assertSame('GET', $http->requests[0]->getMethod());
        self::assertStringEndsWith('/wallet/me', (string) $http->requests[0]->getUri());
        self::assertStringContainsString('email=ada%40paysera.com', (string) $http->requests[1]->getUri());
        self::assertStringContainsString('/wallet/14471/sufficient-amount?amount=1000&currency=EUR', (string) $http->requests[5]->getUri());
        self::assertSame('POST', $http->requests[10]->getMethod());
        self::assertStringEndsWith('/currency-conversion', (string) $http->requests[10]->getUri());

        $this->expectException(ValidationException::class);
        $client->findWallet(['email' => 'a@b.c', 'phone' => '370600']);
    }

    public function test_recurring_billing_and_missing_cancel_route(): void
    {
        $http = new MockHttpClient();
        $http->queue(201, '{"id":"pr-1","status":"new"}');
        $http->queue(200, '{"id":"pr-1","status":"captured","issued_token":"tok"}');
        $http->queue(200, '{"methods":["card"]}');
        $http->queue(200, '{"status":"authorized"}');
        $http->queue(200, '{"notifications":[]}');
        $http->queue(200, '{}');
        $client = new RecurringBillingClient(
            TransportFactory::make($http),
            'https://checkout-eu-a.paysera.com/checkout/rest/v1',
            $this->mac(),
            'https://checkout-eu-a.paysera.com/notification/rest/v1',
            'biz-1',
        );

        $created = $client->createPaymentRequest([
            'order_id' => 'SUB-1',
            'price' => ['amount' => '9.99', 'currency' => 'EUR'],
            'payer' => ['email' => 'ada@shop.test'],
            'accept_url' => 'https://shop.test/ok',
            'cancel_url' => 'https://shop.test/no',
            'callback_url' => 'https://shop.test/callback',
            'token_strategy' => 'required',
        ]);
        self::assertSame('pr-1', $created['id']);
        $payload = json_decode((string) $http->requests[0]->getBody(), true);
        self::assertSame('biz-1', $payload['business_id']);
        self::assertSame('9.99', $payload['price']['amount']);

        $client->getPaymentRequest('pr-1');
        $public = $client->getMethods('pr-1');
        self::assertSame('card', $public['methods'][0]);
        self::assertSame('', $http->requests[2]->getHeaderLine('Authorization'));

        $client->authorize('pr-1', 'tok');
        self::assertStringEndsWith('/payment-requests/pr-1/authorize', (string) $http->requests[3]->getUri());
        $client->listNotifications();
        self::assertStringStartsWith(
            'https://checkout-eu-a.paysera.com/notification/rest/v1/notifications',
            (string) $http->requests[4]->getUri()
        );
        $client->markNotificationRead('n-1');

        $notice = $client->parseCallback('{"data":{"payment_request":{"order_id":"SUB-1","status":"captured","issued_token":"tok-2"}}}');
        self::assertSame('tok-2', $notice->issuedToken());
        self::assertSame('SUB-1', $notice->orderId());

        $cancelRejected = false;
        try {
            $client->cancelPaymentRequest('pr-1');
        } catch (ValidationException $exception) {
            $cancelRejected = true;
            self::assertStringContainsString('yayımlamıyor', $exception->getMessage());
        }
        self::assertTrue($cancelRejected);
        self::assertCount(6, $http->requests);

        $this->expectException(ValidationException::class);
        $client->createPaymentRequest([
            'order_id' => 'SUB-2',
            'price' => ['amount' => 999, 'currency' => 'EUR'],
            'payer' => ['email' => 'a@b.c'],
            'accept_url' => 'https://shop.test/ok',
            'cancel_url' => 'https://shop.test/no',
            'callback_url' => 'https://shop.test/callback',
        ]);
    }

    public function test_delivery_pos_and_lightsms(): void
    {
        $deliveryHttp = new MockHttpClient();
        $deliveryHttp->queue(201, '{"id":"ord-1","status":"new"}');
        $deliveryHttp->queue(200, '{"gateways":[{"code":"omniva"}]}');
        $deliveryHttp->queue(200, '%PDF-1.4');
        $delivery = new DeliveryClient(
            TransportFactory::make($deliveryHttp, $this->mac()),
            'https://delivery-api.paysera.com/rest/v1',
        );
        $delivery->createOrder([
            'project_id' => 'p1',
            'shipments' => [['weight' => 2000]],
            'sender' => ['type' => 'sender'],
            'receiver' => ['type' => 'receiver'],
        ]);
        $delivery->getGateways([
            'from_country_code' => 'LT',
            'to_country_code' => 'LV',
            'shipments' => [['weight' => 2000]],
        ]);
        self::assertSame('PUT', $deliveryHttp->requests[1]->getMethod());
        self::assertStringEndsWith('/gateways', (string) $deliveryHttp->requests[1]->getUri());
        self::assertSame('%PDF-1.4', $delivery->downloadLabel('ord-1'));

        $posHttp = new MockHttpClient();
        $posHttp->queue(201, '{"id":"pos-1"}');
        $posHttp->queue(204, '');
        $posHttp->queue(200, '{"items":[{"number":"CR-1"}]}');
        $pos = new PosClient(
            TransportFactory::make($posHttp, new BearerAuthenticator('pos-token')),
            'https://pos.paysera.com/eapi/v1',
        );
        $pos->createOrder(['orderPositions' => [['name' => 'Çay', 'price' => '1.50']]]);
        self::assertSame('Bearer pos-token', $posHttp->requests[0]->getHeaderLine('Authorization'));
        $pos->cancelOrder('pos-1');
        self::assertSame('POST', $posHttp->requests[1]->getMethod());
        self::assertStringEndsWith('/orders/pos-1/cancel', (string) $posHttp->requests[1]->getUri());
        $registers = $pos->listCashRegisters();
        self::assertSame('CR-1', $registers['items'][0]['number']);

        $smsHttp = new MockHttpClient();
        $smsHttp->queue(200, "1732809600\n");
        $smsHttp->queue(200, '{"370600":{"error":"0","id_sms":"sms-1","cost":"0.5"}}');
        $sms = new LightSmsClient(
            TransportFactory::make($smsHttp),
            'https://www.lightsms.com/external/get/',
            'YourLogin',
            'your_api_key_here',
        );
        $sent = $sms->send('370600', 'Hello', 'Brand');
        self::assertSame('sms-1', $sent['370600']['id_sms']);
        $query = [];
        parse_str($smsHttp->requests[1]->getUri()->getQuery(), $query);
        $expected = [
            'login' => 'YourLogin',
            'phone' => '370600',
            'return' => 'json',
            'sender' => 'Brand',
            'text' => 'Hello',
            'timestamp' => '1732809600',
        ];
        self::assertSame(LightSmsSigner::sign($expected, 'your_api_key_here'), $query['signature']);
        self::assertSame('969d5f5cfe9120c85bc1b3a358b448f9', md5('YourLoginjson1732809600your_api_key_here'));
    }

    public function test_open_banking_and_account_notification(): void
    {
        $http = new MockHttpClient();
        $http->queue(201, '{"paymentId":"p-1","transactionStatus":"RCVD"}');
        $http->queue(200, '{"transactionStatus":"ACCP"}');
        $http->queue(200, '{"accounts":[{"resourceId":"acc-1"}]}');
        $http->queue(200, '{"transactions":{"booked":[]}}');
        $client = new OpenBankingClient(
            TransportFactory::make($http),
            'https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1',
            true,
            'psu-token',
        );

        $client->initiatePayment(PaymentProduct::SepaCreditTransfers, [
            'instructedAmount' => ['currency' => 'EUR', 'amount' => '12.50'],
            'creditorName' => 'Ada',
        ], ['TPP-Redirect-URI' => 'https://tpp.test/ok']);
        self::assertSame(
            'https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1/payments/sepa-credit-transfers',
            (string) $http->requests[0]->getUri()
        );
        self::assertNotSame('', $http->requests[0]->getHeaderLine('X-Request-ID'));
        self::assertSame('https://tpp.test/ok', $http->requests[0]->getHeaderLine('TPP-Redirect-URI'));
        self::assertSame('', $http->requests[0]->getHeaderLine('Authorization'));

        $status = $client->getPaymentStatus('sepa-credit-transfers', 'p-1');
        self::assertSame('ACCP', $status['transactionStatus']);

        $accounts = $client->listAccounts('consent-1', ['withBalance' => true]);
        self::assertSame('acc-1', $accounts['accounts'][0]['resourceId']);
        self::assertSame('Bearer psu-token', $http->requests[2]->getHeaderLine('Authorization'));
        self::assertSame('consent-1', $http->requests[2]->getHeaderLine('Consent-ID'));

        $client->listTransactions('acc-1', 'consent-1', ['bookingStatus' => 'booked']);
        self::assertStringContainsString('bookingStatus=booked', (string) $http->requests[3]->getUri());

        $cancelRejected = false;
        try {
            $client->cancelPayment('p-1');
        } catch (ValidationException $exception) {
            $cancelRejected = true;
            self::assertStringContainsString('desteklemez', $exception->getMessage());
        }
        self::assertTrue($cancelRejected);
        self::assertCount(4, $http->requests);

        $locked = new OpenBankingClient(TransportFactory::make(new MockHttpClient()), 'https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1', false);
        try {
            $locked->getConsent('c-1');
            self::fail('Sertifikasız istek gitmemeli');
        } catch (AuthenticationException) {
            self::assertTrue(true);
        }

        $plain = http_build_query([
            'type' => 'MK',
            'amount' => '10.00',
            'currency' => 'EUR',
            'account' => 'EVP1',
            'statement_id' => 'st-1',
            'credit' => '1',
        ]);
        $data = Codec::encode($plain);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        $signature = '';
        self::assertTrue(openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA1));
        $parser = new AccountNotificationParser(new PublicKeyProvider($details['key']));
        $notification = $parser->parse([
            'data' => $data,
            'sign' => strtr(base64_encode($signature), '+/', '-_'),
        ]);
        self::assertSame('st-1', $notification->statementId());
        self::assertTrue($notification->isCredit());
        self::assertSame('OK', $parser->ok());
    }

    private function mac(): MacAuthenticator
    {
        return new MacAuthenticator(
            new MacCredentials('mac-id', 'mac-key'),
            new FixedClock(1343811600),
            new FixedNonce('nQnNaSNyubfPErjRO55yaaEYo9YZfKHN'),
        );
    }
}
