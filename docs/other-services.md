# Delivery, POS, LightSMS, Open Banking, hesap bildirimi

## Delivery

Taban: `https://delivery-api.paysera.com/rest/v1`.

MAC kimliği `project_id`, anahtar `sign_password` olur. Config'te `delivery.project_id` ve `delivery.sign_password` boşsa ortak `mac.id` / `mac.key` kullanılır.

Kapsam belgede LT, LV ve EE'dir. Kütüphane ülke kodunu yerelde kesmez.

İstemci: `PayseraClient::delivery()`.

| Metot | HTTP |
| --- | --- |
| `createOrder($order)` | `POST /orders` |
| `listOrders($query)` | `GET /orders` |
| `getGateways($filter)` | `PUT /gateways` |
| `getGateway($id)` | `GET /gateways/{id}` |
| `generateLabel($orderId)` | `POST /orders/{id}/label` |
| `downloadLabel($orderId)` | `GET` etiket, ham PDF (`string`) |

Ağırlık örneği gram cinsindendir. Gövdeyi resmi şema ile doldurun. Eksik bir yolu `request()` ile çağırın.

## POS

Üretim: `https://pos.paysera.com/eapi/v1`.

Demo: `https://pos-demo.paysera.com/eapi/v1` (`PAYSERA_POS_BASE_URL`).

Kimlik: `Authorization: Bearer {PAT}`. Token `PAYSERA_POS_TOKEN`.

İstemci: `PayseraClient::pos()`.

Tutarlar ana birimde string'dir (`"74.99"`). Sayfalama `page` ve `pageSize`.

| Metot | HTTP |
| --- | --- |
| `listOrders($query)` | `GET /orders` |
| `createOrder($order)` | `POST /orders` |
| `getOrder($id)` | `GET /orders/{id}` |
| `updateOrder($id, $patch)` | `PATCH /orders/{id}` |
| `cancelOrder($id)` | `POST /orders/{id}/cancel` (204, boş gövde) |
| `listCashRegisters()` | `GET /cash-registers` |
| `listInvoices($query)` | `GET /invoices` |

## LightSMS

Taban: `https://www.lightsms.com/external/get/`.

İstemci: `PayseraClient::sms()`.

Akış:

1. `GET timestamp.php` sunucu zamanını verir. Süre 10 saniyedir.
2. Parametreler `ksort` edilir. `signature` imzaya girmez.
3. Yalnızca değerler birleştirilir, sona API anahtarı eklenir, `md5` küçük harf hex alınır.
4. API anahtarı istekte gönderilmez.

Örnek: `md5("YourLoginjson1732809600your_api_key_here")` = `969d5f5cfe9120c85bc1b3a358b448f9`.

Doğrulanmış betikler: `timestamp.php`, `send.php`, `status.php`, `senders.php`.

```php
$paysera->sms()->send('37060000000', 'Merhaba', 'MAGAZA');
$paysera->sms()->getStatus($smsId);
$paysera->sms()->getSenders();
```

Başka bir betik için ad `^[a-z0-9_-]+\.php$` kalıbına uymalı ve resmi referanstan alınmalıdır:

```php
$paysera->sms()->call('balance.php');
```

Sandbox yoktur. Deneme mesajı ücretlendirilir.

## Open Banking (Berlin Group 1.3)

Taban: `https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1`.

İstemci: `PayseraClient::openBanking()`.

Taşıma QWAC sertifikası ister (`cert_path`, `key_path`). QSealC kullanılmaz. Sertifika yokken AIS/PIS çağrısı `AuthenticationException` fırlatır ve istek gitmez. `certificateConfigured` bayrağı transport kurulurken set edilir.

PIS ürünleri (`PaymentProduct`):

- `sepa-credit-transfers`
- `instant-sepa-credit-transfers`
- `target-2-payments`
- `domestic-ron-transfers`

```php
use Kikko\Paysera\OpenBanking\PaymentProduct;

$payment = $paysera->openBanking()->initiatePayment(
    PaymentProduct::SepaCreditTransfers,
    $berlinGroupBody,
    ['TPP-Redirect-URI' => 'https://tpp.test/ok']
);

$status = $paysera->openBanking()->getPaymentStatus(
    PaymentProduct::SepaCreditTransfers,
    $paymentId
);
```

| Metot | HTTP |
| --- | --- |
| `initiatePayment` | `POST /payments/{product}` |
| `getPayment` | `GET /payments/{product}/{id}` |
| `getPaymentStatus` | `GET /payments/{product}/{id}/status` |
| `listPaymentAuthorisations` | `GET /payments/{product}/{id}/authorisations` |
| `createConsent` | `POST /consents` |
| `getConsent` | `GET /consents/{id}` |
| `listAccounts` | `GET /accounts` |
| `getAccount` | `GET /accounts/{id}` |
| `getBalances` | `GET /accounts/{id}/balances` |
| `listTransactions` | `GET /accounts/{id}/transactions` |
| `getTransaction` | `GET /accounts/{id}/transactions/{transactionId}` |

`POST .../authorisations` desteklenmez. Yetkilendirme yönlendirmeli OAuth'tur.

`cancelPayment()` `ValidationException` fırlatır ve istek göndermez.

Rıza gövdesi: `access`, `recurringIndicator`, `validUntil`, `frequencyPerDay`, `combinedServiceIndicator`.

AIS başlıkları: `Authorization: Bearer`, `Consent-ID`, `X-Request-ID` (UUID). `listTransactions()` `bookingStatus` için yalnızca `booked`, `pending`, `both` kabul eder.

Kart hesabı ayrı bir yola sabitlenmemiştir. Belge, kart hesap kimliğinin hesap hareketleri kaynağında kullanılabileceğini söyler. Georgia Open Banking başka bir standarttır. Ana makine config `open_banking.base_url` ile değiştirilir. Kütüphane o ana makine için bir adres uydurmaz.

Tutarlar Berlin Group gövdesinde olduğu gibi gider.

## Hesap bildirimi

Paysera hesap hareketini `data` ve `sign` ile POST eder. İmza, ham `data` üzerinde RSA-SHA1'tir. Açık anahtar Classic ile aynıdır: `https://www.paysera.com/download/public.key`.

```php
use Kikko\Paysera\Checkout\Classic\CallbackResponse;

$notice = $paysera->notifications()->parse($_POST);
if ($notice->statementId() !== null && $this->store->remember($notice->statementId())) {
    // amount, currency, account, type
}
echo $paysera->notifications()->ok(); // "OK"
```

`CallbackResponse::startsWithOk($body)` yanıtın `OK` ile başladığını kontrol eder. Aynı `statement_id` ikinci kez işlenmez. Bunu siz tutarsınız. Ayrıştırıcı depo tutmaz.
---

Kaynak: https://github.com/yuce-haydar/paysera-php-sdk (`kikko/paysera-php`). Kurulum: [30-dakikada-odeme-alma.md](30-dakikada-odeme-alma.md).
