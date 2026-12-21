# Checkout Classic

Taban ödeme adresi: `https://www.paysera.com/pay/`.

İstemci: `PayseraClient::classic()` → `Kikko\Paysera\Checkout\Classic\CheckoutClassicClient`.

Spesifikasyon sürümü varsayılan `1.8`'dir. Tutar minor birimdedir: 10,00 EUR = `1000`.

## Ödeme isteği

```php
use Kikko\Paysera\Support\Money;

$signed = $paysera->classic()->builder()
    ->projectId($projectId)          // config'teki değer builder()'da hazır gelir
    ->orderId('SIP-1001')            // en çok 40 karakter; tekrarlar bu kimlikte birleşir
    ->amount(Money::fromDecimal('10.00', 'EUR'))
    ->currency('EUR')
    ->acceptUrl('https://magaza.ornek/ok')
    ->cancelUrl('https://magaza.ornek/iptal')
    ->callbackUrl('https://magaza.ornek/callback')
    ->country('LT')
    ->language('LIT')
    ->payment('hanza')
    ->payText('Sipariş SIP-1001')
    ->email('ada@ornek.test')
    ->firstName('Ada')
    ->lastName('Lovelace')
    ->onlyPayments(['hanza', 'vb2'])
    ->timeLimit('2026-12-31 23:59:59')
    ->test(false);

echo $signed->toHtml();
// veya
header('Location: ' . $signed->redirectUrl(), true, 302);
```

Dizi ile aynı iş:

```php
$signed = $paysera->classic()->paymentRequest([
    'orderid' => 'SIP-1001',
    'amount' => 1000,
    'currency' => 'EUR',
    'accepturl' => 'https://magaza.ornek/ok',
    'cancelurl' => 'https://magaza.ornek/iptal',
    'callbackurl' => 'https://magaza.ornek/callback',
]);
```

`sign_password` ve `sign` diziye konamaz. `test` true iken `test=1` eklenir, false iken parametre hiç yazılmaz. `only_payments` ve `disallow_payments` virgülle birleşir. `periodicPayments()` anahtarlara `periodic_payments_` öneki, `beneficiary()` `beneficiary_` öneki ekler. Tanınmayan alanlar `extra()` ile geçer.

Zorunlu alanlar: `projectid` (en çok 11 hane), `orderid`, `accepturl`, `cancelurl`, `callbackurl`, `version`, `amount`, `currency`.

`SignedPaymentRequest` parola içermez. `data` base64url (`+/` → `-_`) kodlu sorgu dizesidir. `sign` = `md5(data + sign_password)`.

## Callback

Paysera `callbackurl` adresine `data` ve `ss2` (varsa `ss1`, `ss3`) gönderir. Ayrıştırıcı:

1. Açık anahtarı enjekte edilmiş PEM, önbellek dosyası veya `https://www.paysera.com/download/public.key` adresinden alır. Önbellek TTL varsayılan 86400 saniyedir.
2. `ss2` için `openssl_verify(ham data, imza, anahtar, OPENSSL_ALGO_SHA1)` çalıştırır.
3. `ss3` varsa SHA-256 ile doğrular.
4. Parola yapılandırılmışsa ve `ss1` geldiyse `md5` beklenen değerle karşılaştırır.
5. `ss1`/`ss2`/`ss3` yoksa gövdeyi AES-256-GCM ile proje parolasıyla açar. IV uzunluğu `openssl_cipher_iv_length('aes-256-gcm')` (12), etiket son 16 bayttır. Anahtar ham paroladır.

```php
use Kikko\Paysera\Checkout\Classic\CallbackResponse;
use Kikko\Paysera\Exception\SignatureVerificationException;

try {
    $callback = $paysera->classic()->parseCallback($_REQUEST);
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    echo $e->getMessage();
    return;
}

if ($callback->confirmsPayment('SIP-1001', 1000, 'EUR')) {
    // status === Paid (1) ve orderid, tutar, para birimi, test bayrağı eşleşir
}

echo CallbackResponse::ok(); // "OK"
```

`confirmsPayment()` yalnızca `PaymentStatus::Paid` için true döner. `Accepted` (2) henüz gerçekleşmemiş emirdir. `PaidWithoutBankConfirmation` (4) beneficiary/PIS akışıdır. `Refunded` (5) spesifikasyon 1.9'a aittir.

| Durum | Değer | `confirmsOrder()` |
| --- | --- | --- |
| NotPaid | 0 | hayır |
| Paid | 1 | evet |
| Accepted | 2 | hayır |
| AdditionalInfo | 3 | hayır |
| PaidWithoutBankConfirmation | 4 | hayır |
| Refunded | 5 | hayır |

Spesifikasyon 1.9'da `request_amount` ve `pay_amount` ana birimdedir. `orderAmountMinor()` ve `paidAmountMinor()` para biriminin ölçeğiyle minor'a çevirir. 1.6–1.8'de `amount` zaten minor'dur.

`projectid` config ile uyuşmazsa `ValidationException` fırlar.

Varsayılanlar: `require_ss2=true`, `allow_ss1_fallback=false`. ss2 zorunluluğunu kapatmak callback'i zayıflatır. Üretimde açık bırakın.

## Ödeme yöntemleri

```php
$methods = $paysera->classic()->getPaymentMethods('EUR', 1000, 'LIT', 'LT');
foreach ($methods as $method) {
    echo $method->key, ' ', $method->title, ' ', $method->logoUrl, PHP_EOL;
}
```

URL: `https://www.paysera.com/payment-methods/{projectId}/currency:{c}/amount:{kuruş}/language:{lang}`. Ülke XML içinde süzülür. `min`/`max` öznitelikleri `min_amount` ve `max_amount` adlarıyla da okunur.

## Hata kodları

`ClassicError::describe($code)` şu kodlar için Türkçe açıklama döndürür: `0x6`, `0x7`, `0x11x0`, `0x13`, `0x14`. Diğer kodlarda `null`.

Classic'te iade ucu yoktur.
---

Kaynak: https://github.com/yuce-haydar/paysera-php-sdk (`kikko/paysera-php`). Kurulum: [30-dakikada-odeme-alma.md](30-dakikada-odeme-alma.md).
