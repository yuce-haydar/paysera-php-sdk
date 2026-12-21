# Recurring Billing

Ödeme istekleri: `https://checkout-eu-a.paysera.com/checkout/rest/v1`.

Bildirimler: `https://checkout-eu-a.paysera.com/notification/rest/v1`.

Kimlik: MAC. Şu uçlar imzasızdır ve `Authorization` almaz:

- `GET /payment-requests/{id}/public-info`
- `PUT /payment-requests/{id}/set-missing-email`
- `GET /payment-requests/{id}/methods`

İstemci: `PayseraClient::recurring()` → `RecurringBillingClient`.

Yalnızca üretim vardır. Kart formu Visa ve Mastercard içindir.

## Tutar

`price.amount` ana birimde ondalık **string**dir.

- `"9.99"` = 9,99
- `"999"` = 999,00 (9,99 değildir)
- JSON sayısı reddedilir (`ValidationException`, istek gitmez)

`Money::fromDecimal()` burada kullanılmaz. O metot minor tamsayı üretir.

## İlk ödeme ve sonraki tahsilat

İlk istekte `token_strategy` değerini `required` yapın. Müşteri kart formunda öder. Callback JSON'undaki `data.payment_request.issued_token` sonraki tahsilatın token'ıdır. Sonraki ay yeni bir payment request açılır ve `authorize($id, $token)` çağrılır.

```php
$created = $paysera->recurring()->createPaymentRequest([
    'business_id' => $businessId,
    'order_id' => 'ABO-1',
    'accept_url' => 'https://magaza.ornek/ok',
    'cancel_url' => 'https://magaza.ornek/iptal',
    'callback_url' => 'https://magaza.ornek/recurring/callback',
    'token_strategy' => 'required',
    'payer' => ['email' => 'ada@ornek.test'],
    'price' => ['amount' => '9.99', 'currency' => 'EUR'],
]);

$id = (string) $created['id'];

$notice = $paysera->recurring()->parseCallback($rawBody);
$token = $notice->issuedToken();

$paysera->recurring()->authorize($nextId, (string) $token);
```

`business_id` gövdede yoksa config'teki `recurring.business_id` eklenir.

Zorunlu alanlar: `business_id`, `order_id`, `accept_url`, `cancel_url`, `callback_url`, `payer` (dizi), `price.amount` (string), `price.currency`.

| Metot | HTTP | Kimlik |
| --- | --- | --- |
| `createPaymentRequest` | `POST /payment-requests` | MAC |
| `getPaymentRequest` | `GET /payment-requests/{id}` | MAC |
| `getPublicInfo` | `GET .../public-info` | yok |
| `setEmail` | `PUT .../set-email` | MAC |
| `setMissingEmail` | `PUT .../set-missing-email` | yok |
| `getMethods` | `GET .../methods` | yok |
| `authorize` | `PUT .../authorize` gövde `{"token":"..."}` | MAC |
| `listNotifications` | `GET /notifications` | MAC |
| `getNotification` | `GET /notifications/{id}` | MAC |
| `markNotificationRead` | `PUT /notifications/{id}/read` | MAC |

`PaymentRequestStatus`: `new`, `processing`, `authorized`, `captured`, `canceled`, `instantly_refunded`.

## E-posta gövdesi

`setEmail()` ve `setMissingEmail()` şu JSON'u gönderir: `{"email":"..."}`. Anahtar, uç adından çıkarılmıştır. Şema başka bir anahtar kullanıyorsa:

```php
$paysera->recurring()->request('PUT', '/payment-requests/' . rawurlencode($id) . '/set-email', [
    'json' => ['payer_email' => 'ada@ornek.test'],
]);
```

## İptal

`cancelPaymentRequest()` `ValidationException` fırlatır ve HTTP isteği göndermez. Paysera bu işlem için bir uç yayımlamamıştır.

## Callback

`parseCallback($rawBody)` JSON okur ve `data.payment_request` altındaki `issued_token`, `status`, `order_id` alanlarını `RecurringNotification` üzerinden verir. Yayımlanmış bir imza algoritması yoktur. Ayrıştırıcı imza doğruladığını söylemez. Ucu siz kimlik doğrulamalı bir kanalda tutun.
---

Kaynak: https://github.com/yuce-haydar/paysera-php-sdk (`paysera-sdk/paysera-php`). Kurulum: [30-dakikada-odeme-alma.md](30-dakikada-odeme-alma.md).
