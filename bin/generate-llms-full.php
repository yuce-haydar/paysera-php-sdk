<?php

declare(strict_types=1);

/**
 * llms-full.txt üretir. Çıktı, elle yazılmış reçeteler ve src yansımasıdır.
 *
 *   php bin/generate-llms-full.php
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$out = $root . '/llms-full.txt';
file_put_contents($out, recipes() . "\n" . reflectSrc($root . '/src'));
fwrite(STDOUT, $out . PHP_EOL);

function recipes(): string
{
    return <<<'TXT'
# kikko/paysera-php — llms-full.txt

Ad alanı: Kikko\Paysera
Sürüm sabiti: Kikko\Paysera\PayseraClient::VERSION = 1.0.0
PHP: >= 8.1, declare(strict_types=1), PSR-4 src/
Bağımlılık: guzzlehttp/guzzle ^7.8, psr/http-client, psr/http-factory, psr/http-message
İsteğe bağlı: illuminate/support ^11 || ^12 (Laravel otomatik keşif). Testbench ^9 || ^10. PHP 8.1 işinde Testbench kurulmaz.

Bu dosya iki parçadır. Önce kopyalanabilir reçeteler, sonra her public sınıfın imzası.
İmza bölümü bin/generate-llms-full.php ile src üzerinden üretilir. Elle düzeltmeyin. Kodu değiştirince betiği yeniden çalıştırın.

Belgede olmayan yol eklenmez. request() ve requestRaw() resmi yolu çağırmak içindir.

## Kurulum

Depo: https://github.com/yuce-haydar/paysera-php-sdk

```bash
composer config repositories.kikko-paysera vcs https://github.com/yuce-haydar/paysera-php-sdk
composer require kikko/paysera-php:dev-main
```

Path:

```json
{"repositories":[{"type":"path","url":"../paysera-php-sdk","options":{"symlink":true}}],"require":{"kikko/paysera-php":"*"}}
```

## Reçete: 30 dakikada ödeme

İnsan listesi: docs/30-dakikada-odeme-alma.md
Düz PHP: examples/plain-php (.env.example, start-payment.php, callback.php, accept.php, cancel.php)
Laravel: examples/laravel (PayseraPaymentController.php, routes.php, csrf-exemption-snippet.php, .env.example)

Ortam: PAYSERA_PROJECT_ID, PAYSERA_SIGN_PASSWORD, PAYSERA_TEST_MODE=true, APP_URL
config checkout.classic.test = PAYSERA_TEST, boşsa PAYSERA_TEST_MODE.
Laravel: php artisan vendor:publish --tag=paysera-config

Callback HTTPS olmalı. routes/web.php içine koyma (CSRF 419). Laravel 11 bootstrap/app.php validateCsrfTokens(except:). Laravel 10 VerifyCsrfToken::$except.
parseCallback ss2 (OpenSSL RSA-SHA1) doğrular. require_ss2 true kalsın.
confirmsPayment(orderid, minor, currency, test) status Paid, tutar, para birimi ve test bayrağını ister.
Aynı orderid bir kez kapanır. Gövde tam olarak OK, HTTP 200, Content-Type text/plain. CallbackResponse::ok().
accepturl kanıt değildir.
(bool) "false" true olur. Test bayrağını filter_var FILTER_VALIDATE_BOOLEAN ile oku.
Canlı: PAYSERA_TEST_MODE=false. test parametresi yazılmaz. test=0 da yazılmaz.
Modern webhook ham gövdedir. Laravel headers->all() listelerini WebhookVerifier ilk değere indirger.
Modern ödeme linki: modern()->startCheckout(...). Adres payment_link.payment_URL. Tekrar ikinci sipariş açar.

Laravel extra.laravel:
- providers: Kikko\Paysera\Laravel\PayseraServiceProvider
- aliases.Paysera: Kikko\Paysera\Laravel\Paysera
- php artisan vendor:publish --tag=paysera-config

## Yapılandırma şekli

config/paysera.php anahtarları:
- checkout.classic: project_id, sign_password, pay_url, payment_methods_url, public_key, public_key_url, public_key_cache, public_key_ttl, version, test, require_ss2, allow_ss1_fallback
- checkout.modern: base_url, client_id, client_secret, token_url, scope
- mac: id, key, algorithm, project_id, location_id
- transfer: base_url, mac_id, mac_key
- wallet: base_url, mac_id, mac_key
- recurring: base_url, notification_base_url, business_id, mac_id, mac_key
- delivery: base_url, project_id, sign_password
- pos: base_url, token
- lightsms: base_url, login, api_key
- open_banking: base_url, cert_path, cert_passphrase, key_path, key_passphrase, access_token
- notification: public_key, public_key_url, public_key_cache
- http: timeout, connect_timeout, retries, retry_delay_ms, retry_unsafe, user_agent

Eksik kimlik kurulumda hata vermez. İlk çağrı AuthenticationException fırlatır.

## Tutar sözleşmesi

```php
use Kikko\Paysera\Support\Money;

Money::fromDecimal('10.00', 'EUR'); // 1000
Money::fromDecimal('1000', 'JPY');  // 1000, üs 0
Money::toDecimal(1000, 'EUR');      // "10.00"
Money::exponent('KWD');             // 3
```

- Classic 1.6–1.8 amount, Modern purchase.amount, cüzdan price ve sufficient-amount: minor int
- Classic 1.9 callback request_amount ve pay_amount: ana birim. CallbackData::orderAmountMinor() ve paidAmountMinor() minor döndürür
- Recurring price.amount: ana birim string. "9.99" = 9.99. "999" = 999.00. JSON number ValidationException
- Transfer amount.amount: string. SDK çevirmez
- POS tutarları: ana birim string, örnek "74.99"
- Delivery weight örneği gramdır
- Open Banking tutarı Berlin Group gövdesinde iletilir

## Reçete: düz PHP giriş

```php
use Kikko\Paysera\PayseraClient;

$config = require 'vendor/kikko/paysera-php/config/paysera.php';
$paysera = PayseraClient::fromConfig($config);
```

## Reçete: Checkout Classic ödeme

```php
$signed = $paysera->classic()->builder()
    ->orderId('SIP-1001')
    ->amountFromDecimal('10.00', 'EUR')
    ->currency('EUR')
    ->acceptUrl('https://magaza.ornek/ok')
    ->cancelUrl('https://magaza.ornek/iptal')
    ->callbackUrl('https://magaza.ornek/callback')
    ->payText('Sipariş SIP-1001')
    ->test(false);

header('Location: ' . $signed->redirectUrl(), true, 302);
// $signed->toHtml() otomatik POST formu üretir. Parola çıktıda yoktur.
```

Dizi biçimi paymentRequest([...]) aynı zorunlu alanları ister: projectid, orderid, accepturl, cancelurl, callbackurl, version, amount, currency.
projectid config'ten gelir. orderid en çok 40 karakter, projectid en çok 11 hane.
sign_password ve sign extra() ile reddedilir.
test true ise test=1 yazılır. false ise parametre yazılmaz.
onlyPayments / disallowPayments virgül listesi. periodicPayments öneki periodic_payments_. beneficiary öneki beneficiary_.

Kodlama: data = strtr(base64_encode(http_build_query), '+/', '-_'), dolgu = kalır.
sign = md5(data + sign_password).

## Reçete: Checkout Classic callback

```php
use Kikko\Paysera\Checkout\Classic\CallbackResponse;
use Kikko\Paysera\Exception\SignatureVerificationException;

try {
    $callback = $paysera->classic()->parseCallback($_GET);
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    echo $e->getMessage();
    return;
}

if ($callback->confirmsPayment('SIP-1001', 1000, 'EUR')) {
    // status Paid (1) ve orderid, tutar, para birimi, test eşleşir
}

echo CallbackResponse::ok();
```

ss2: openssl_verify(ham data, base64url decode imza, public key, OPENSSL_ALGO_SHA1).
Açık anahtar sırası: enjekte PEM, dosya önbelleği, GET https://www.paysera.com/download/public.key (TTL 86400).
ss3 varsa SHA-256. Parola varsa ve ss1 geldiyse md5 de tutmak zorundadır.
İmza alanı yoksa AES-256-GCM. IV uzunluğu openssl_cipher_iv_length('aes-256-gcm') = 12. Etiket son 16 bayt. Anahtar ham parola.
require_ss2 varsayılan true. allow_ss1_fallback varsayılan false.
PaymentStatus: 0 NotPaid, 1 Paid, 2 Accepted, 3 AdditionalInfo, 4 PaidWithoutBankConfirmation, 5 Refunded.
confirmsOrder() yalnızca Paid.
Aynı orderid tekrar gelebilir. Kapatma tek seferlik olmalıdır.
Classic iade API'si yoktur.

Ödeme yöntemleri:

```php
$methods = $paysera->classic()->getPaymentMethods('EUR', 1000, 'LIT', 'LT');
```

URL: {payment_methods_url}/{projectId}/currency:{c}/amount:{kuruş}/language:{lang}
country yerelde süzülür.

## Reçete: Checkout Modern

Token: POST {token_url} form grant_type=client_credentials, client_id, client_secret, isteğe bağlı scope. Basic yok.
Önbellek expires_in-30, alt sınır 60 sn. HTTP 401 token'ı düşürür, bir kez yeniler.
Ayrı sandbox yok. Sipariş oluşturmada idempotency key yok. Tekrar ikinci sipariş açar.

```php
use Kikko\Paysera\Support\Money;

$checkout = $paysera->modern()->startCheckout(
    [
        'purchase' => [
            'reference' => 'SIP-2002',
            'amount' => Money::fromDecimal('25.50', 'EUR'),
            'currency' => 'EUR',
        ],
    ],
    [
        'name' => 'Sipariş SIP-2002',
        'experience' => ['language' => 'lit'],
    ]
);
$order = $checkout['order'];
$link = $checkout['payment_link'];
```

startCheckout yeni uç değildir: POST /merchant-order/integration/v1/orders sonra POST /checkout-payment-link/integration/v1/payment-links.
createOrder purchase.reference, purchase.currency ve (payer_sets_amount true değilse) purchase.amount (pozitif int) ister.
createPaymentLink order_id, name, experience.language ister. startCheckout order_id'yi yanıtın order_id veya id alanından yazar.

```php
$paysera->modern()->listOrders(['status' => ['paid', 'canceled']]);
// sorgu: status=paid&status=canceled
$paysera->modern()->updateOrder($orderId, ['amount' => 2000]);
```

updateOrder en az reference, amount veya currency ister. amount pozitif int. currency ISO 4217.
OrderStatus: pending_payment, paid, canceled, closed. fromPaysera('cancelled') => canceled.

İade. Idempotency-Key zorunlu. Aynı anahtar+gövde 200, aynı anahtar+farklı gövde 409, ilk başarı 201.
payer_iban ve payer_name birlikte gider.

```php
$key = $paysera->modern()::refundIdempotencyKey();
$paysera->modern()->getRefundEligibility($paymentId);
$paysera->modern()->createRefund($paymentId, 1000, 'EUR', $key, 'SIP-2002');
$paysera->modern()->getRefund($paymentId, $refundId);
$paysera->modern()->listRefunds($paymentId);
```

Yollar /payment-executor/integration/v1/payments/{id}/refunds ve .../eligibility.

Webhook. Ham gövde. Başlık X-Paysera-Signature = hex hmac_sha256(client_secret, raw body).
X-Paysera-Signature-Alg varsa HMAC-SHA256 olmalı. Karşılaştırma hash_equals.

```php
$event = $paysera->modern()->parseWebhook($rawBody, $headers);
$event->qualifiedName(); // type/name
$event->isKnown();
$event->callbackId();
$event->requestId();
$event->createdAt();
$event->isTest();
```

WebhookEvent::KNOWN:
- order/amount_paid_updated
- payment/status_updated
- payment/payer.details_updated
- refund/status_updated
- order/status_updated

PaymentAttemptStatus webhook kümesi: pending_settlement, settled, failed, rejected, canceled, expired, refunded, chargeback.
RefundStatus: initiated, processing, completed, failed.
Ayrı GET /payments/{id} şablonu sabitlenmemiştir.

## Reçete: Transfer

Taban https://wallet.paysera.com/transfer/rest/v1. MAC. Üretim, gerçek para.
amount.amount string. SDK kuruşa çevirmez.

```php
$transfer = $paysera->transfers()->createTransfer([
    'amount' => ['amount' => '10.00', 'currency' => 'EUR'],
    'beneficiary' => $beneficiary,
    'payer' => $payer,
]);
$id = (string) $transfer['id'];
$paysera->transfers()->registerTransfer($id);
$paysera->transfers()->signTransfer($id);
$paysera->transfers()->getTransfer($id);
$paysera->transfers()->listTransfers(['debit_account_number' => $account]);
$paysera->transfers()->cancelTransfer($id);
```

listTransfers debit_account_number veya credit_account_number ister. İkisi yoksa ValidationException, istek yok.
Durumlar: new, registered, signed, done, rejected, failed.
DELETE durumu rejected yapar.
Tek pencere yolu request() ile çağrılır.

MAC normalleştirme, her satır \n ile biter:
timestamp, nonce, UPPER method, full path+query, lowercase host, port (https 443, http 80), ext.
body boş değilse ext içinde body_hash=urlencode(base64(sha256(body))).
Boş gövde hash'i yazılmaz. Boş SHA-256 base64: 47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=
mac = base64(hash_hmac('sha256', normalized, mac_key, true)). Anahtar base64 çözülmez.
Nonce 32 alfasayısal. ext isteğe bağlı project_id ve location_id.
Her yeniden denemede ts ve nonce yenilenir.

## Reçete: Cüzdan

Taban https://wallet.paysera.com/rest/v1. MAC.
price, ekstre tutarı, sufficient-amount minor birimdir.

```php
$paysera->wallet()->getWallet('me');
$paysera->wallet()->findWallet(['account_number' => $account]); // tam bir parametre
$paysera->wallet()->listWallets();
$paysera->wallet()->getBalance('me');
$paysera->wallet()->getStatements('me', ['limit' => 50]); // limit 1–200
$paysera->wallet()->getReservationStatements('me');
$paysera->wallet()->hasSufficientAmount('me', 1000, 'EUR');
$paysera->wallet()->updateWallet($id, $body);
$paysera->wallet()->createPayment(['price' => 1500, 'currency' => 'EUR']);
$paysera->wallet()->createTransaction($transaction);
$paysera->wallet()->createAllowance($allowance);
$paysera->wallet()->convertCurrency([
    'account_number' => $account,
    'from_currency' => 'EUR',
    'to_currency' => 'USD',
    'from_amount' => 1000,
]);
```

convertCurrency account_number, from_currency, to_currency ve şu dörtlüden tam birini ister: from_amount, from_amount_decimal, to_amount, to_amount_decimal.
findWallet tam bir dolu parametre ister.
HTTP 401 AuthenticationException. HTTP 403 ApiException.

## Reçete: Recurring

Checkout tabanı https://checkout-eu-a.paysera.com/checkout/rest/v1
Bildirim tabanı https://checkout-eu-a.paysera.com/notification/rest/v1
MAC. Üretim. Visa/Mastercard kart formu.
Herkese açık ve Authorization gönderilmeyen uçlar: public-info, set-missing-email, methods.
Taşımanın varsayılan authenticator'ı null olmalıdır. MAC istemciye verilir.

```php
$created = $paysera->recurring()->createPaymentRequest([
    'order_id' => 'ABO-1',
    'accept_url' => 'https://magaza.ornek/ok',
    'cancel_url' => 'https://magaza.ornek/iptal',
    'callback_url' => 'https://magaza.ornek/recurring/callback',
    'token_strategy' => 'required',
    'payer' => $payer,
    'price' => ['amount' => '9.99', 'currency' => 'EUR'],
]);
$notice = $paysera->recurring()->parseCallback($rawBody);
$token = $notice->issuedToken();
$paysera->recurring()->authorize($nextId, (string) $token);
$paysera->recurring()->getMethods($id);          // imzasız
$paysera->recurring()->getPublicInfo($id);       // imzasız
$paysera->recurring()->setMissingEmail($id, $email); // imzasız, json {"email":"..."}
$paysera->recurring()->setEmail($id, $email);    // MAC, json {"email":"..."}
$paysera->recurring()->listNotifications();
$paysera->recurring()->markNotificationRead($notificationId);
```

business_id gövdede yoksa config recurring.business_id yazılır.
price.amount string ve /^\d+(\.\d+)?$/ olmalı.
PaymentRequestStatus: new, processing, authorized, captured, canceled, instantly_refunded.
parseCallback imza algoritması iddia etmez. issued_token yolu: data.payment_request.issued_token.
cancelPaymentRequest() ValidationException fırlatır, HTTP yok.
set-email anahtarı email'dir. Şema farklıysa request('PUT', '/payment-requests/{id}/set-email', ['json' => ...]).

## Reçete: Delivery

Taban https://delivery-api.paysera.com/rest/v1
MAC id = delivery.project_id veya mac.id. MAC key = delivery.sign_password veya mac.key.
Belge kapsamı LT, LV, EE. SDK ülke kesmez.

```php
$paysera->delivery()->createOrder($order);
$paysera->delivery()->listOrders();
$paysera->delivery()->getGateways($filter); // PUT /gateways
$paysera->delivery()->getGateway($id);
$paysera->delivery()->generateLabel($orderId);   // POST, JSON
$pdf = $paysera->delivery()->downloadLabel($orderId); // GET, ham PDF
```

## Reçete: POS

Üretim https://pos.paysera.com/eapi/v1
Demo https://pos-demo.paysera.com/eapi/v1
Bearer PAT (PAYSERA_POS_TOKEN). Tutarlar ana birim string. Sayfalama page, pageSize.

```php
$paysera->pos()->listOrders(['page' => 1, 'pageSize' => 20]);
$paysera->pos()->createOrder($order);
$paysera->pos()->getOrder($id);
$paysera->pos()->updateOrder($id, $patch);
$paysera->pos()->cancelOrder($id); // POST /orders/{id}/cancel, 204
$paysera->pos()->listCashRegisters();
$paysera->pos()->listInvoices();
```

## Reçete: LightSMS

Taban https://www.lightsms.com/external/get/
İmza: ksort, signature hariç, yalnızca değerleri birleştir, API anahtarını sona ekle, md5 hex.
Anahtar istekte gitmez. Timestamp 10 saniye. Sandbox yok.

Doğrulanmış vektör: md5("YourLoginjson1732809600your_api_key_here") = 969d5f5cfe9120c85bc1b3a358b448f9

```php
use Kikko\Paysera\Sms\LightSmsSigner;

LightSmsSigner::sign(['login' => 'YourLogin', 'return' => 'json', 'timestamp' => '1732809600'], 'your_api_key_here');
$paysera->sms()->send('37060000000', 'Merhaba', 'MAGAZA');
$paysera->sms()->getStatus($smsId);
$paysera->sms()->getSenders();
$paysera->sms()->call('balance.php'); // ad ^[a-z0-9_-]+\.php$ ve resmi referanstan
```

Sabit metotların betikleri: timestamp.php, send.php, status.php, senders.php.

## Reçete: Open Banking Berlin Group 1.3

Taban https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1
QWAC mTLS (cert_path, key_path). QSealC yok. Sertifikasız çağrı AuthenticationException, istek yok.
Georgia OB başka standarttır. base_url config ile değişir. SDK o host'u uydurmaz.

PaymentProduct:
- sepa-credit-transfers
- instant-sepa-credit-transfers
- target-2-payments
- domestic-ron-transfers

```php
use Kikko\Paysera\OpenBanking\PaymentProduct;

$paysera->openBanking()->initiatePayment(PaymentProduct::SepaCreditTransfers, $body, [
    'TPP-Redirect-URI' => 'https://tpp.test/ok',
]);
$paysera->openBanking()->getPayment(PaymentProduct::SepaCreditTransfers, $paymentId);
$paysera->openBanking()->getPaymentStatus(PaymentProduct::SepaCreditTransfers, $paymentId);
$paysera->openBanking()->listPaymentAuthorisations(PaymentProduct::SepaCreditTransfers, $paymentId);
$paysera->openBanking()->createConsent([
    'access' => $access,
    'recurringIndicator' => true,
    'validUntil' => '2026-12-31',
    'frequencyPerDay' => 4,
    'combinedServiceIndicator' => false,
]);
$paysera->openBanking()->listAccounts($consentId, ['withBalance' => true]);
$paysera->openBanking()->getBalances($accountId, $consentId);
$paysera->openBanking()->listTransactions($accountId, $consentId, ['bookingStatus' => 'booked']);
$paysera->openBanking()->getTransaction($accountId, $transactionId, $consentId);
```

POST /payments/{product}/{id}/authorisations desteklenmez (yönlendirmeli OAuth).
cancelPayment() ValidationException, HTTP yok.
bookingStatus yalnızca booked, pending, both.
AIS başlıkları: Authorization Bearer, Consent-ID, X-Request-ID UUID.
Kart hesabı ayrı path değildir. Kart hesap id'si accounts transactions kaynağında kullanılır.
Rıza zorunlu alanları: access (nesne), recurringIndicator, validUntil, frequencyPerDay, combinedServiceIndicator.

## Reçete: hesap bildirimi

POST data + sign. RSA-SHA1 ham data üzerinde. Aynı Classic açık anahtarı. Yanıt OK ile başlar. statement_id ile tekilleştirin.

```php
$notice = $paysera->notifications()->parse($_POST);
$notice->statementId();
$notice->type();
$notice->amount();
$notice->currency();
$notice->account();
$notice->isCredit();
echo $paysera->notifications()->ok();
```

## Reçete: Laravel

```php
use Kikko\Paysera\Checkout\Classic\CallbackResponse;
use Kikko\Paysera\Laravel\Paysera;

$signed = Paysera::classic()->builder()
    ->orderId((string) $order->getKey())
    ->amountFromDecimal($order->total, 'EUR')
    ->currency('EUR')
    ->acceptUrl(route('paysera.accept'))
    ->cancelUrl(route('paysera.cancel'))
    ->callbackUrl(route('paysera.callback'))
    ->payText('Sipariş ' . $order->getKey())
    ->test(app()->environment('local'));

return response($signed->toHtml());
```

```php
$data = Paysera::classic()->parseCallback($request->query());
if ($data->confirmsPayment((string) $order->public_id, $order->amount_minor, $order->currency, (bool) config('paysera.checkout.classic.test'))) {
    $order->markPaidOnce();
}
return response(CallbackResponse::ok(), 200, ['Content-Type' => 'text/plain']);
```

```php
$event = Paysera::modern()->parseWebhook($request->getContent(), $request->headers->all());
```

Kapsayıcı: Kikko\Paysera\PayseraClient ve paysera aynı singleton.
İşi serileştirmeyin. Facade'i handle() içinde çağırın.

## Reçete: hatalar

```php
use Kikko\Paysera\Exception\ApiException;
use Kikko\Paysera\Exception\AuthenticationException;
use Kikko\Paysera\Exception\PayseraException;
use Kikko\Paysera\Exception\SignatureVerificationException;
use Kikko\Paysera\Exception\ValidationException;

try {
    $paysera->modern()->getOrder($id);
} catch (ValidationException $e) {
    // yerel, HTTP yok
} catch (AuthenticationException $e) {
    // kimlik eksik veya 401
} catch (SignatureVerificationException $e) {
    // imza
} catch (ApiException $e) {
    $e->statusCode;
    $e->errorCode;
    $e->responseBody;
    $e->errorProperties;
} catch (PayseraException $e) {
}
```

HTTP: retries = ilk denemeden sonraki ek deneme. GET HEAD PUT DELETE OPTIONS 5xx ve bağlantı hatasında yinelenir.
POST ve PATCH yalnızca 429, retry_unsafe true ise 5xx de. Retry-After uygulanır, bekleme tavanı 5 sn, aksi halde üstel.
MAC her denemede yeniden imzalanır.

## ClassicError::MAP

- 0x6 projectid eksik veya proje bulunamadı
- 0x7 test=1 var ama projede test ödemesi kapalı
- 0x11x0 proje henüz kontrol edilmemiş
- 0x13 URL uyuşmazlığı
- 0x14 geçersiz imza

describe() bilmediği kodda null döner.

## Kaçış kapağı

```php
$paysera->transfers()->request('GET', '/transfers/' . rawurlencode($id) . '/some-published-path');
$paysera->delivery()->requestRaw('GET', '/orders/' . rawurlencode($id) . '/label');
```

$path resmi belgedeki göreli yoldur. https:// ile başlarsa taban yok sayılır.
options: query, json, headers, body, accept. query dizisi tekrarlı anahtar üretir. bool true/false yazılır.

TXT;
}

function reflectSrc(string $src): string
{
    $classes = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $contents = (string) file_get_contents($file->getPathname());
        if (!preg_match('/^namespace ([^;]+);/m', $contents, $namespace)) {
            continue;
        }
        if (!preg_match('/^(?:final |abstract |readonly )*(class|interface|enum|trait) (\w+)/m', $contents, $type)) {
            continue;
        }
        $classes[] = $namespace[1] . '\\' . $type[2];
    }
    sort($classes);

    $blocks = ["# Public API yansıması", ''];
    foreach ($classes as $className) {
        $reflection = new ReflectionClass($className);
        $kind = 'class';
        if ($reflection->isEnum()) {
            $kind = 'enum';
        } elseif ($reflection->isInterface()) {
            $kind = 'interface';
        } elseif ($reflection->isTrait()) {
            $kind = 'trait';
        }
        $modifiers = [];
        if ($reflection->isFinal()) {
            $modifiers[] = 'final';
        }
        if ($reflection->isAbstract() && !$reflection->isInterface()) {
            $modifiers[] = 'abstract';
        }
        if ($reflection->isReadOnly()) {
            $modifiers[] = 'readonly';
        }
        $header = trim(implode(' ', $modifiers) . ' ' . $kind . ' ' . $className);
        $parent = $reflection->getParentClass();
        if ($parent instanceof ReflectionClass && $parent->getName() !== '') {
            $header .= ' extends ' . $parent->getName();
        }
        $interfaces = $reflection->getInterfaceNames();
        if ($interfaces !== []) {
            $header .= ' implements ' . implode(', ', $interfaces);
        }
        $blocks[] = '## ' . $header;
        $doc = trim((string) $reflection->getDocComment());
        if ($doc !== '') {
            $blocks[] = $doc;
        }
        if ($reflection->isEnum()) {
            $cases = [];
            foreach ($reflection->getReflectionConstants() as $constant) {
                if ($constant->isEnumCase()) {
                    $value = $constant->getValue();
                    $backed = $value instanceof BackedEnum ? ' = ' . var_export($value->value, true) : '';
                    $cases[] = $constant->getName() . $backed;
                }
            }
            if ($cases !== []) {
                $blocks[] = 'cases: ' . implode(', ', $cases);
            }
        }
        foreach ($reflection->getReflectionConstants() as $constant) {
            if ($constant->isEnumCase() || !$constant->isPublic()) {
                continue;
            }
            $blocks[] = 'const ' . $constant->getName() . ' = ' . exportShort($constant->getValue());
        }
        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getDeclaringClass()->getName() !== $className) {
                continue;
            }
            $blocks[] = 'public ' . ($property->isReadOnly() ? 'readonly ' : '')
                . (string) $property->getType() . ' $' . $property->getName();
        }
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $className) {
                continue;
            }
            $blocks[] = signature($method);
            $methodDoc = trim((string) $method->getDocComment());
            if ($methodDoc !== '') {
                $blocks[] = $methodDoc;
            }
        }
        $blocks[] = '';
    }

    return implode("\n", $blocks);
}

function signature(ReflectionMethod $method): string
{
    $params = [];
    foreach ($method->getParameters() as $parameter) {
        $type = $parameter->hasType() ? (string) $parameter->getType() . ' ' : '';
        $prefix = $parameter->isPassedByReference() ? '&' : '';
        $prefix .= $parameter->isVariadic() ? '...' : '';
        $text = $type . $prefix . '$' . $parameter->getName();
        if ($parameter->isOptional() && !$parameter->isVariadic()) {
            if ($parameter->isDefaultValueAvailable()) {
                $text .= ' = ' . exportShort($parameter->getDefaultValue());
            } else {
                $text .= ' = <default>';
            }
        }
        $params[] = $text;
    }
    $static = $method->isStatic() ? 'static ' : '';
    $return = $method->hasReturnType() ? ': ' . (string) $method->getReturnType() : '';

    return $static . $method->getName() . '(' . implode(', ', $params) . ')' . $return;
}

function exportShort(mixed $value): string
{
    if (is_array($value)) {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded === false ? 'array' : $encoded;
    }

    return var_export($value, true);
}
