# Checkout Modern

Taban: `https://api.paysera.com`.

Kimlik: `POST https://api.paysera.com/auth/realms/Paysera/protocol/openid-connect/token`

Gövde `application/x-www-form-urlencoded`: `grant_type=client_credentials`, `client_id`, `client_secret`. İsteğe bağlı `scope`. Basic başlığı kullanılmaz. Token `expires_in - 30` saniye tutulur, alt sınır 60 saniyedir. HTTP 401 token'ı düşürür ve bir kez yeniler.

Ayrı sandbox yoktur. Test, Merchant Portal'daki proje Test Mode'udur.

Tutarlar minor birimdir. Sipariş oluşturmada idempotency anahtarı yoktur. Aynı gövdeyi tekrar göndermek ikinci sipariş açar.

İstemci: `PayseraClient::modern()`.

## Sipariş ve ödeme bağlantısı

```php
use PayseraSdk\Support\Money;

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

`startCheckout()` yeni bir uç değildir. `POST /merchant-order/integration/v1/orders` ardından `POST /checkout-payment-link/integration/v1/payment-links` çağırır.

Tek tek:

| Metot | HTTP |
| --- | --- |
| `createOrder($order)` | `POST /merchant-order/integration/v1/orders` |
| `getOrder($id)` | `GET /merchant-order/integration/v1/orders/{id}` |
| `listOrders($query)` | `GET /merchant-order/integration/v1/orders` |
| `updateOrder($id, $patch)` | `PATCH /merchant-order/integration/v1/orders/{id}` |
| `createPaymentLink($link)` | `POST /checkout-payment-link/integration/v1/payment-links` |
| `getPaymentMethods($query)` | `GET /checkout-project/integration/v1/methods` |

`updateOrder()` gövdesi düzdür: `reference`, `amount`, `currency` alanlarından en az biri. Liste süzgeci tekrarlanan anahtardır. `listOrders(['status' => ['paid', 'canceled']])` sorgusu `status=paid&status=canceled` olur. `status[]` yazılmaz.

Sipariş durumları: `pending_payment`, `paid`, `canceled`, `closed`. `OrderStatus::fromPaysera('cancelled')` değeri `canceled` yapar.

Ayrı bir `GET /payments/{id}` şablonu bu istemcide sabitlenmemiştir. Durum sipariş GET'i ve webhook ile okunur. Belgelenmiş bir yol `request()` ile çağrılır.

## İade

```php
$key = $paysera->modern()::refundIdempotencyKey();

$eligibility = $paysera->modern()->getRefundEligibility($paymentId);

$refund = $paysera->modern()->createRefund(
    $paymentId,
    Money::fromDecimal('10.00', 'EUR'),
    'EUR',
    $key,
    'SIP-2002-iade'
);
```

| Metot | HTTP |
| --- | --- |
| `getRefundEligibility($paymentId)` | `GET /payment-executor/integration/v1/payments/{id}/refunds/eligibility` |
| `createRefund(...)` | `POST .../payments/{id}/refunds` |
| `getRefund($paymentId, $refundId)` | `GET .../payments/{id}/refunds/{refundId}` |
| `listRefunds($paymentId, $query)` | `GET .../payments/{id}/refunds` |

`Idempotency-Key` zorunludur. Aynı anahtar ve aynı gövde 200, aynı anahtar ve farklı gövde 409 döner. İlk başarı 201'dir. `amount` pozitif minor tamsayıdır. `payer_iban` ve `payer_name` ikisi birlikte gider.

`RefundStatus`: `initiated`, `processing`, `completed`, `failed`.

## Webhook

İmza başlığı `X-Paysera-Signature`: ham gövdenin `client_secret` ile HMAC-SHA256 hex değeri. `X-Paysera-Signature-Alg` varsa değeri `HMAC-SHA256` olmalıdır. Diğer başlıklar: `X-Paysera-Created-At`, `X-Paysera-Request-Id`, `X-Paysera-Callback-Id`. Laravel `$request->headers->all()` her başlığı dize listesi olarak verir. Doğrulayıcı ilk değeri okur.

```php
$event = $paysera->modern()->parseWebhook(
    $request->getContent(),
    $request->headers->all()
);

if ($event->isKnown() && $event->qualifiedName() === 'payment/status_updated') {
    $payload = $event->payload;
}
```

Bilinen olaylar (`WebhookEvent::KNOWN`):

- `order/amount_paid_updated`
- `payment/status_updated`
- `payment/payer.details_updated`
- `refund/status_updated`
- `order/status_updated`

Doğrulama başarılıysa bilinmeyen olay da `WebhookEvent` olur. `isKnown()` false ise yok sayın. İmza tutmazsa `SignatureVerificationException`.

Ödeme denemesi webhook durumları: `pending_settlement`, `settled`, `failed`, `rejected`, `cancelled`, `expired`, `refunded`, `chargeback`. `PaymentAttemptStatus::isWebhookStatus()` bu kümeyi söyler.
---

Kaynak: https://github.com/yuce-haydar/paysera-php-sdk (`paysera-sdk/paysera-php`). Kurulum: [30-dakikada-odeme-alma.md](30-dakikada-odeme-alma.md).
