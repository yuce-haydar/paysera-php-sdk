# AGENTS.md

Bu dosya `paysera-sdk/paysera-php` üzerinde çalışan bir kod aracısı içindir. İnsan dokümanı `README.md` ve `docs/` altındadır. Tam imza listesi `llms-full.txt` içindedir.

## Değişmez kurallar

- Tutarları kuruş (minor birim) olarak gönderin veya `Money::fromDecimal()` kullanın. Classic 1.6–1.8, Checkout Modern, cüzdan `price`, ekstre tutarı ve `sufficient-amount` minor birimdir.
- Recurring `price.amount` ana birimde ondalık stringdir. `"9.99"` 9,99 eder. `"999"` 999,00 eder. `fromDecimal()` sonucunu bu alana yazmayın.
- Transfer `amount.amount` stringdir. SDK ölçek çevirmez.
- POS örnekleri ana birimde stringdir (`"74.99"`).
- Classic callback'te ss2'yi her zaman doğrulayın. Varsayılan `require_ss2=true` ve `allow_ss1_fallback=false` kalsın.
- Classic callback yanıtı düz metin `OK` olmalıdır (`CallbackResponse::ok()`).
- Idempotency `orderid` üzerindedir. Aynı sipariş ikinci kez kapanmasın.
- `sign_password`, MAC anahtarı, `client_secret` ve API anahtarını koda gömmeyin.
- Belgede olmayan HTTP yolu eklemeyin. Yeni bir resmi yol varsa onu `request()` ile çağıran ince bir metot ve bu dosyada bir not yeter. Tahmin edilen gövde anahtarı eklemeyin.
- `cancelPaymentRequest()` ve `cancelPayment()` ağ çağırmaz. Bunu "düzeltip" istek göndermeyin.

## Paket

- PHP `>= 8.1`, `declare(strict_types=1);`, PSR-4 `PayseraSdk\` → `src/`
- Giriş: `PayseraClient::fromConfig()` ve `PayseraSdk\Laravel\Facades\Paysera`
- HTTP: `Transport` (PSR-18). Yeniden deneme sayısı, ilk denemeden sonraki ek denemelerdir.
- POST/PATCH yalnızca 429'da yinelenir. `retry_unsafe` bunu genişletir.
- 401 → `AuthenticationException`. Diğer 4xx/5xx → `ApiException`.
- MAC her denemede yeni nonce ve ts ile imzalanır. Anahtar base64 çözülmez.
- Recurring'in herkese açık uçları MAC'sizdir. Taşımanın varsayılan authenticator'ı null olmalıdır. MAC, istemciye ayrıca verilir.

## Depo ve 30 dakikalık entegrasyon

Kaynak: https://github.com/yuce-haydar/paysera-php-sdk
Paket: `paysera-sdk/paysera-php`. Kurulum VCS + `composer require paysera-sdk/paysera-php:dev-main`.

İnsan listesi: `docs/30-dakikada-odeme-alma.md`

Kopyalanacak örnekler:

- `examples/plain-php` — `.env.example`, `start-payment.php`, `callback.php`, `accept.php`, `cancel.php`
- `examples/laravel` — `PayseraPaymentController.php`, `routes.php`, `csrf-exemption-snippet.php`, `.env.example`

Ortam: `PAYSERA_PROJECT_ID`, `PAYSERA_SIGN_PASSWORD`, `PAYSERA_TEST_MODE=true`, `APP_URL`.
`config/paysera.php` önce `PAYSERA_TEST`, boşsa `PAYSERA_TEST_MODE` okur.

Callback rotasını `routes/web.php` içine koyma. CSRF 419 üretir. Laravel 11 parçası `bootstrap/app.php` içinde `validateCsrfTokens(except:)`, Laravel 10 parçası `VerifyCsrfToken::$except`. İkisi `examples/laravel/csrf-exemption-snippet.php` dosyasındadır.

Classic callback: `parseCallback` ss2 doğrular, `confirmsPayment` status/tutar/para birimi/test ister, `orderid` bir kez kapanır, gövde düz `OK`, HTTP 200, `text/plain`. `accepturl` kanıt değildir.
Canlı: `PAYSERA_TEST_MODE=false`. `test` parametresi o zaman yazılmaz. `(bool) "false"` true olduğu için bayrağı `filter_var` ile oku.
Modern webhook ham gövde ister. Laravel `headers->all()` dize listesidir; `WebhookVerifier` ilk değeri okur.

Örnekler kütüphane yüzeyi değildir. PHPStan yollarına eklenmez. Sözdizimi `php -l` ve `tests/Docs/ExamplesSyntaxTest.php` ile doğrulanır.

## Doğrulama

```bash
composer test
composer phpstan
composer lint
```

PHPStan seviye 6, `src` ve `tests`. Orchestra Testbench `^9 || ^10` (Laravel 11/12) PHP 8.2 ister. PHP 8.1 CI bu paketi kurmaz ve `phpunit.php81.xml` ile `phpstan.php81.neon` kullanır. `composer.lock` kasıtlı olarak yok sayılır. `vendor/` commit edilmez.

`llms-full.txt` üretmek için: `php bin/generate-llms-full.php`. Her `src` sınıfının adı bu dosyada geçmelidir. Bunu `tests/Docs/LlmsCoverageTest.php` denetler.

## Dokunulmaması gereken sözleşmeler

- ss2, ham `data` dizesi üzerinde SHA-1 RSA'dır. base64url imza çözülür.
- ss1 = `md5(data + password)`.
- Şifreli Classic callback AES-256-GCM'dir. Anahtar ham proje parolasıdır, hash'lenmez. IV 12 bayt, etiket son 16 bayttır.
- Modern webhook imzası ham gövdenin hex HMAC-SHA256 değeridir. Karşılaştırma `hash_equals`.
- Modern liste süzgeci `status=paid&status=canceled` şeklindedir.
- Modern iade `Idempotency-Key` olmadan gitmez. `payer_iban` ve `payer_name` birlikte gider.
- LightSMS imzası sıralı değerlerin birleşimi artı API anahtarı, MD5 hex. Anahtar gönderilmez.
- Open Banking `bookingStatus` yalnızca `booked`, `pending`, `both`.
