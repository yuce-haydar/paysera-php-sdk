# paysera-sdk/paysera-php

Paysera için PHP 8.1+ Composer kütüphanesi. Çekirdek herhangi bir çerçeveye bağlı değildir. Laravel 11 ve 12 için servis sağlayıcı, `Paysera` facade ve yayımlanabilir `config/paysera.php` hazırdır.

Sürüm: `1.0.0`. Ad alanı: `PayseraSdk`. Lisans: MIT. Depo: [github.com/yuce-haydar/paysera-php-sdk](https://github.com/yuce-haydar/paysera-php-sdk).

Resmi başvuru: [developers.paysera.com](https://developers.paysera.com/). Bu kütüphane belgede olmayan yolu uydurmaz. Yayımlanmamış işlemler ya `request()` kaçış kapağına bırakılır ya da ağı hiç çağırmaz.

## 30 dakikada Paysera ödeme alma

Ayrıntı, tünel notu ve hata tablosu: [docs/30-dakikada-odeme-alma.md](docs/30-dakikada-odeme-alma.md). Kopyalanacak kod: [`examples/plain-php`](examples/plain-php), [`examples/laravel`](examples/laravel).

1. **Composer kurulumu.** Paket Packagist'te değildir. VCS deposunu ekleyip `paysera-sdk/paysera-php` isteyin. Kararlı etiket olmadığı için kısıt `dev-main` olur:

   ```bash
   composer config repositories.paysera-sdk vcs https://github.com/yuce-haydar/paysera-php-sdk
   composer require paysera-sdk/paysera-php:dev-main
   ```

2. **`.env` ve Laravel `vendor:publish`.** `PAYSERA_PROJECT_ID`, `PAYSERA_SIGN_PASSWORD`, `PAYSERA_TEST_MODE=true`, `APP_URL` (HTTPS, sonda `/` yok). Laravel'de `php artisan vendor:publish --tag=paysera-config` ve `examples/laravel/.env.example` satırlarını uygulamanın `.env` dosyasına ekleyin. Ardından `php artisan config:clear`.

3. **Paysera panelinde proje ve alan adı.** Proje numarası ve proje parolasını alın. Site adresini `accept` / `cancel` / `callback` ile aynı alan adına koyun ve Paysera'nın istediği yöntemle doğrulayın. Test ödemesine izin verin.

4. **`test=1` ile lokal veya staging denemesi.** `PAYSERA_TEST_MODE=true` istekte `test=1` yazar. Düz PHP: `php examples/plain-php/start-payment.php`. Laravel: `GET /odeme/baslat?amount=10.00`. `10.00` EUR minor birimde `1000` olur. Tarayıcı dönüşü (`accept`) ödeme kanıtı değildir.

5. **Callback.** Adres herkese açık HTTPS olsun. Laravel rotası `web` middleware içindeyse CSRF **419** verir; `examples/laravel/routes.php` callback'i dışarıda tutar, `csrf-exemption-snippet.php` Laravel 11 `bootstrap/app.php` ve Laravel 10 `VerifyCsrfToken` parçasını içerir. `parseCallback()` ss2 imzasını OpenSSL ile doğrular. `confirmsPayment()` status, tutar, para birimi ve test bayrağını kontrol eder. Aynı `orderid` bir kez kapanır. Yanıt HTTP 200 ve düz metin `OK` (`CallbackResponse::ok()`).

6. **Canlıya geçiş (`test=0`).** `PAYSERA_TEST_MODE=false` ve `PAYSERA_TEST=false`. Kütüphane canlı istekte `test` alanını hiç göndermez (`test=0` yazılmaz). Panelde testi kapatın, ss2 ve `orderid` kilidi açık kalsın, parolayı repoya koymayın. `(bool) "false"` PHP'de `true` olur; test bayrağını `filter_var` ile okuyun.

## Modüller

| Modül | İstemci | Kimlik |
| --- | --- | --- |
| Checkout Classic | `classic()` | `projectid` + `sign_password`, callback için RSA ss2 |
| Checkout Modern | `modern()` | OAuth2 `client_credentials`, webhook için `client_secret` |
| Transfers | `transfers()` | MAC `hmac-sha-256` |
| Wallet / Accounts | `wallet()` | MAC |
| Recurring Billing | `recurring()` | MAC; herkese açık uçlar imzasız |
| Delivery | `delivery()` | MAC (`project_id` / `sign_password`) |
| POS | `pos()` | Personal Access Token |
| LightSMS | `sms()` | login + API anahtarının MD5 imzası |
| Open Banking (Berlin Group 1.3) | `openBanking()` | QWAC mTLS; AIS için Bearer ve `Consent-ID` |
| Hesap bildirimi | `notifications()` | RSA-SHA1, Classic açık anahtarı |

Ayrıntı: [`docs/`](docs/). İlk ödeme: [docs/30-dakikada-odeme-alma.md](docs/30-dakikada-odeme-alma.md) ve [`examples/`](examples/). Makine okuması: [`llms.txt`](llms.txt), [`llms-full.txt`](llms-full.txt), [`AGENTS.md`](AGENTS.md).

## Gereksinimler

- PHP `>= 8.1`
- `ext-json`, `ext-mbstring`, `ext-openssl`, `ext-simplexml`
- Guzzle 7 (PSR-18). Kendi PSR-18 istemcinizi `GuzzleTransportFactory::create()` yerine `Transport` kurucusuna verebilirsiniz.

## Kurulum

Paket Packagist'te değildir. Composer'a depoyu siz eklersiniz. Kaynak ve sorunlar: [https://github.com/yuce-haydar/paysera-php-sdk](https://github.com/yuce-haydar/paysera-php-sdk).

```bash
composer config repositories.paysera-sdk vcs https://github.com/yuce-haydar/paysera-php-sdk
composer require paysera-sdk/paysera-php:dev-main
```

`v1.0.0` etiketi basıldıktan sonra kısıt `^1.0` olabilir. O güne kadar `dev-main` kullanın.

Yerel path:

```json
{
    "repositories": [
        { "type": "path", "url": "../paysera-php-sdk", "options": { "symlink": true } }
    ],
    "require": {
        "paysera-sdk/paysera-php": "*"
    }
}
```

Laravel paketi `illuminate/support` ister. `composer.json` içinde `suggest` olarak durur; uygulamanızda zaten vardır. Otomatik keşif `extra.laravel` kaydındadır:

- sağlayıcı: `PayseraSdk\Laravel\PayseraServiceProvider`
- takma ad: `Paysera` → `PayseraSdk\Laravel\Facades\Paysera`

## Yapılandırma

Şablon [`config/paysera.php`](config/paysera.php). Parolayı, MAC anahtarını ve `client_secret` değerini koda yazmayın. Ortam değişkeninden okuyun.

| Değişken | Kullanım |
| --- | --- |
| `PAYSERA_PROJECT_ID`, `PAYSERA_SIGN_PASSWORD` | Classic imza |
| `PAYSERA_CLIENT_ID`, `PAYSERA_CLIENT_SECRET` | Modern OAuth ve webhook |
| `PAYSERA_MAC_ID`, `PAYSERA_MAC_KEY` | Transfer, cüzdan, recurring, teslimat (modül anahtarı boşsa) |
| `PAYSERA_POS_TOKEN` | POS |
| `LIGHTSMS_LOGIN`, `LIGHTSMS_API_KEY` | LightSMS |
| `PAYSERA_QWAC_CERT`, `PAYSERA_QWAC_KEY` | Open Banking mTLS |

Eksik kimlik `PayseraClient` kurulumunda hata vermez. İlk ilgili çağrı `AuthenticationException` fırlatır.

## Düz PHP

```php
<?php

declare(strict_types=1);

use PayseraSdk\Checkout\Classic\CallbackResponse;
use PayseraSdk\PayseraClient;

$config = require 'vendor/paysera-sdk/paysera-php/config/paysera.php';
$paysera = PayseraClient::fromConfig($config);

$signed = $paysera->classic()->paymentRequest([
    'orderid' => 'SIP-1001',
    'amount' => 1000, // 10.00 EUR, minor birim
    'currency' => 'EUR',
    'accepturl' => 'https://magaza.ornek/odeme/tamam',
    'cancelurl' => 'https://magaza.ornek/odeme/iptal',
    'callbackurl' => 'https://magaza.ornek/odeme/callback',
    'paytext' => 'Sipariş SIP-1001',
    'test' => true,
]);

header('Location: ' . $signed->redirectUrl(), true, 302);

// Callback (GET veya POST). Yanıt gövdesi düz OK ile başlamalıdır.
$callback = $paysera->classic()->parseCallback($_GET);
if ($callback->confirmsPayment('SIP-1001', 1000, 'EUR', true)) {
    // siparişi bir kez kapatın; aynı orderid tekrar gelebilir
}
echo CallbackResponse::ok();
```

`amountFromDecimal('10.00', 'EUR')` aynı 1000 değerini üretir. Kayan nokta kullanmayın.

## Laravel

```bash
php artisan vendor:publish --tag=paysera-config
```

```php
use PayseraSdk\Checkout\Classic\CallbackResponse;
use PayseraSdk\Laravel\Facades\Paysera;

$signed = Paysera::classic()->builder()
    ->orderId($order->id)
    ->amountFromDecimal($order->total, 'EUR')
    ->currency('EUR')
    ->acceptUrl(route('checkout.ok'))
    ->cancelUrl(route('checkout.cancel'))
    ->callbackUrl(route('checkout.callback'))
    ->payText('Sipariş ' . $order->id)
    ->test(app()->environment('local'));

return response($signed->toHtml());
```

Kapsayıcıda `PayseraSdk\PayseraClient` ve `paysera` aynı tekil örnektir. Ayrıntı: [docs/laravel.md](docs/laravel.md).

## Tutar ölçeği

| API | Alan | Ölçek |
| --- | --- | --- |
| Classic 1.6–1.8 | `amount` | minor birim (`Money::fromDecimal`) |
| Classic 1.9 callback | `request_amount`, `pay_amount` | ana birim; `CallbackData` minor'a çevirir |
| Checkout Modern, cüzdan `price` / ekstre / `sufficient-amount` | `amount` | minor birim |
| Recurring | `price.amount` | ana birimde **string**. `"9.99"` 9,99'dur. `"999"` 999,00'dır. JSON sayı kabul edilmez |
| Transfer | `amount.amount` | string. Kütüphane birim çevirmez |
| POS | örnek tutarlar | ana birimde string (`"74.99"`) |
| Delivery | `weight` | gram (örnek değer) |
| Open Banking | tutar | Berlin Group gövdesi olduğu gibi iletilir |

## Geri çağrılar

- Classic: `ss2` RSA-SHA1 doğrulanır. Varsayılan `require_ss2=true` ve `allow_ss1_fallback=false`. Parola da varsa `ss1` birlikte kontrol edilir. `ss3` gelirse SHA-256 doğrulanır. Şifreli gövde (imza alanı yok) AES-256-GCM ile proje parolasıyla açılır. Başarılı işlemden sonra gövde `OK` olur.
- Modern: `X-Paysera-Signature`, ham gövdenin `client_secret` ile hex HMAC-SHA256 değeridir. `hash_equals` kullanılır.
- Hesap bildirimi: `data` + `sign`, RSA-SHA1. Yanıt `OK` ile başlar. Aynı `statement_id` tekrar işlenmez.
- Recurring callback JSON'unda yayımlanmış bir imza algoritması yoktur. `parseCallback()` imza iddiasında bulunmaz; `issued_token` alanını okur.

## Hatalar

Hepsi `PayseraSdk\Exception\PayseraException` altındadır.

| Sınıf | Ne zaman |
| --- | --- |
| `ValidationException` | İstek yerelde reddedildi. Ağ çağrılmaz |
| `AuthenticationException` | Kimlik eksik veya HTTP 401 |
| `SignatureVerificationException` | ss1, ss2, ss3 veya webhook imzası tutmadı |
| `ApiException` | Diğer 4xx/5xx. `statusCode`, `errorCode`, `responseBody`, `errorProperties` |

HTTP: zaman aşımı, üstel bekleme, `Retry-After` (en çok 5 saniye). GET, HEAD, PUT, DELETE ve OPTIONS 5xx ile bağlantı hatalarında yeniden dener. POST ve PATCH yalnızca 429'da dener; `retry_unsafe` açılırsa 5xx de denenir. MAC her denemede yeniden imzalanır. OAuth 401'de token düşer ve bir kez yenilenir.

## Test

```bash
composer install
composer test
composer phpstan
composer lint
```

PHPUnit Classic imzasını, gerçek RSA ss2'yi, MAC HMAC-SHA256 vektörünü ve sahte HTTP ile Modern, Transfer, Cüzdan, Recurring, Delivery, POS, LightSMS ve Open Banking çağrılarını kapsar.

## Yayımlanmamış işlemler

Bu metotlar istek göndermez ve `ValidationException` fırlatır:

- `RecurringBillingClient::cancelPaymentRequest()` — iptal ucu yayımlanmamıştır
- `OpenBankingClient::cancelPayment()` — ödeme iptali desteklenmez

Classic iade API'si yoktur. Modern iade `createRefund()` ile, zorunlu `Idempotency-Key` ile yapılır. Tek pencereli transfer, Georgia Open Banking ana makinesi ve kart hesabı için ayrı bir yol sabitlenmemiştir. Belgelediğiniz yolu `request($method, $path, $options)` ile çağırın.

`setEmail()` gövdesi `{"email":"..."}` gönderir. Şema farklıysa `request('PUT', '/payment-requests/{id}/set-email', ['json' => ...])` kullanın.
