# 30 dakikada Paysera ile ödeme alma

Bu liste, `paysera-sdk/paysera-php` paketini boş bir PHP veya Laravel projesine koyup Checkout Classic ile test ödemesi almak içindir. Süre, Paysera proje onayının ve HTTPS adresinizin hazır olmasına bağlıdır. Kod tarafı aşağıdaki sırayla biter.

Kaynak: [https://github.com/yuce-haydar/paysera-php-sdk](https://github.com/yuce-haydar/paysera-php-sdk)

Kopyalanacak dosyalar:

- Düz PHP: [`examples/plain-php`](../examples/plain-php)
- Laravel: [`examples/laravel`](../examples/laravel)

Paket Packagist'te değildir. Sürüm satırı `dev-main` olur. `v1.0.0` etiketi basıldıktan sonra `^1.0` yazılabilir. Sürümsüz `composer require paysera-sdk/paysera-php`, kararlılık ayarı `stable` iken paket bulamaz.

## 1. Composer kurulumu

Proje kökünde:

```bash
composer config repositories.paysera-sdk vcs https://github.com/yuce-haydar/paysera-php-sdk
composer require paysera-sdk/paysera-php:dev-main
```

Aynı iş `composer.json` içinde:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/yuce-haydar/paysera-php-sdk"
        }
    ],
    "require": {
        "paysera-sdk/paysera-php": "dev-main"
    }
}
```

PHP `>= 8.1` ve `ext-json`, `ext-mbstring`, `ext-openssl`, `ext-simplexml` gerekir. Guzzle paketi Composer ile gelir.

Yerel kopya ile denemek için:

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

## 2. .env ayarları ve Laravel vendor:publish

### Düz PHP

`examples/plain-php` klasörünü projenize alın (veya paketin içinden yayınlayın). `.env.example` dosyasını `.env` yapın:

```dotenv
PAYSERA_PROJECT_ID=123456
PAYSERA_SIGN_PASSWORD=proje-parolasi
PAYSERA_TEST_MODE=true
PAYSERA_TEST=true
APP_URL=https://magaza.ornek/paysera
```

`APP_URL`, `start-payment.php` dosyasının bulunduğu herkese açık kökün adresidir. Sonda `/` yoktur. `PAYSERA_TEST` boşsa örnek, `PAYSERA_TEST_MODE` değerini ona kopyalar. Paket config'i `PAYSERA_TEST` okur, o da boşsa `PAYSERA_TEST_MODE` okur.

Parolayı repoya koymayın.

### Laravel

```bash
php artisan vendor:publish --tag=paysera-config
```

Bu komut `config/paysera.php` yazar. `examples/laravel/.env.example` satırlarını uygulamanın `.env` dosyasına ekleyin. Ardından:

```bash
php artisan config:clear
```

Otomatik keşif açıksa sağlayıcı kendiliğinden bağlanır:

- `PayseraSdk\Laravel\PayseraServiceProvider`
- Facade: `Paysera`

Dosyalar:

- `examples/laravel/PayseraPaymentController.php` → `app/Http/Controllers/PayseraPaymentController.php`
- `examples/laravel/routes.php` → `routes/paysera.php`
- `examples/laravel/csrf-exemption-snippet.php` → CSRF notu, çalıştırılmaz

İlk denemede önbellek sürücüsü dosya olsun (`CACHE_DRIVER=file` veya Laravel 11'de `CACHE_STORE=file`). `orderid` kilidi süreçler arasında durur.

`config('paysera.checkout.classic.test')` dizge dönebilir. `(bool) "false"` PHP'de `true` olur. Kontrolcü `filter_var(..., FILTER_VALIDATE_BOOLEAN)` kullanır. Canlıya geçerken bu tuzağa düşmeyin.

## 3. Paysera panelinde proje ve alan adı

1. Paysera hesabında ödeme toplama projesi açın.
2. Proje numarasını `PAYSERA_PROJECT_ID` alanına, proje parolasını `PAYSERA_SIGN_PASSWORD` alanına yazın.
3. Site adresini ekleyin. `accepturl`, `cancelurl` ve `callbackurl` bu alan adında olmalıdır. Adres uyuşmazsa Paysera `0x13` döner.
4. Alan adını Paysera'nın verdiği yöntemle doğrulayın (dosya, meta etiketi veya DNS). Doğrulanmamış projede ödeme açılmaz (`0x11x0`).
5. Test ödemesine izin verin. İzin yokken `test=1` isteği `0x7` ile reddedilir.

Ayrı bir sandbox hostu yoktur. `test=1`, aynı `https://www.paysera.com/pay/` adresinde test ödemesidir.

## 4. test=1 ile lokal veya staging denemesi

`PAYSERA_TEST_MODE=true` iken istekte `test=1` vardır.

Düz PHP:

```bash
cd examples/plain-php
cp .env.example .env
# .env içini doldurun
php start-payment.php
```

CLI, Paysera yönlendirme adresini basar. Tarayıcıdan `start-payment.php?orderid=SIP-1001&amount=10.00` açılırsa 302 ile ödeme sayfasına gider. `10.00` EUR istekte `1000` minor birimdir. Kayan nokta yazmayın.

Laravel:

```text
GET /odeme/baslat?orderid=SIP-1001&amount=10.00
```

Checkout Modern linki (OAuth `PAYSERA_CLIENT_ID` / `PAYSERA_CLIENT_SECRET` gerekir):

```text
GET /odeme/modern?orderid=MOD-1001&amount=10.00
```

Modern'de `test=1` parametresi yoktur. Test, Paysera projesinin test kipidir. Link yanıtındaki adres `payment_URL` alanındadır. Aynı gövdeyle ikinci çağrı ikinci sipariş açar.

Tarayıcının döndüğü `accept.php` veya `/odeme/tamam` ödemenin geçtiğini göstermez. Parayı callback kapatır.

`localhost` tarayıcı için yeter, Paysera sunucusu için yetmez. Callback'i denemek için staging HTTPS veya Paysera'nın erişebildiği bir tünel kullanın.

## 5. Callback sözleşmesi

Callback, ödeme sayfasından sonra Paysera sunucusunun sizin sunucunuza yaptığı istektir. Aşağıdakilerin hepsi bir arada olmalıdır.

| Konu | Ne yapın |
| --- | --- |
| Adres | Düz PHP: `{APP_URL}/callback.php`. Laravel: `route('paysera.callback')` yani `/odeme/callback`. |
| HTTPS | Paysera callback'i herkese açık HTTPS ister. Sertifika geçerli olsun. |
| CSRF | Callback jeton taşımaz. Rota `web` grubundaysa Laravel **419** döner ve imza kodu çalışmaz. `routes/paysera.php` dosyasını `web.php` içinden yüklemeyin. Laravel 11 için `bootstrap/app.php` `validateCsrfTokens(except:)`, Laravel 10 için `VerifyCsrfToken::$except`. İkisi `csrf-exemption-snippet.php` içindedir. |
| ss2 | `parseCallback()` ham `data` üzerinde OpenSSL RSA-SHA1 doğrular. `require_ss2` açık, `allow_ss1_fallback` kapalı kalsın. Açık anahtar `https://www.paysera.com/download/public.key` adresinden gelir. |
| Tutar ve para birimi | `confirmsPayment($orderId, $amountMinor, 'EUR', $test)` status'un `1` (Paid) olmasını, tutarı, para birimini ve test bayrağını birlikte ister. `Accepted` (2) henüz tahsilat değildir. |
| Idempotency | Aynı `orderid` birçok kez gelir. İlk gelişte siparişi kapatın, sonrakinde işi tekrarlamayın. Yine de gövde `OK` olsun. |
| Yanıt | HTTP 200, `Content-Type: text/plain`, gövde tam olarak `OK`. HTML, JSON, yönlendirme veya hata sayfası olmasın. `CallbackResponse::ok()` bu metni verir. |

İmza bozuksa 400 dönün ve `OK` yazmayın. İmza doğru, tutar kayıtla uyuşmuyorsa siparişi kapatmayın. İmza doğru ama status `1` değilse siparişi kapatmadan `OK` dönün; Paysera boşuna yeniden denemesin.

Düz PHP örneği siparişi `storage/orders.json` içine yazar ve kapanışı `storage/paid-orders.json` içinde `orderid` ile kilitler. Laravel örneği aynı işi `Cache::add('paysera.paid.{orderid}')` ile yapar. Üretimde bunun yerini `paid_at` boşken yapılan tek `UPDATE` alır.

Modern webhook Classic callback değildir. Ham gövde `getContent()` ile verilir. Başlık `X-Paysera-Signature`, `client_secret` ile HMAC-SHA256'tır. Laravel başlıkları dize listesidir; doğrulayıcı ilk değeri okur. Rota: `POST /odeme/modern/webhook`.

## 6. Canlıya geçiş (`test=0`)

Canlı istekte `test=1` gitmez. Kütüphane `test=0` da yazmaz; `PAYSERA_TEST_MODE=false` iken `test` alanını hiç koymaz. Paysera bunu canlı ödeme kabul eder.

Kontrol listesi:

1. `PAYSERA_TEST_MODE=false` ve `PAYSERA_TEST=false`. `php artisan config:clear` çalışsın. `(bool) "false"` tuzağı olmadığını `filter_var` ile doğrulayın.
2. Panelde test ödemesi kapatılsın, proje onaylı ve alan adı doğrulanmış olsun.
3. Canlı proje numarası ve parola ortamda olsun. Eski test parolası kalmasın.
4. Callback HTTPS, CSRF dışı ve ss2 zorunlu kalsın.
5. `orderid` hâlâ tek sefer kapanıyor olsun. Deneme ödemesinin canlı kaydı kapatmadığından emin olun.
6. Tutar minor birimde kalsın. `10.00` EUR = `1000`.
7. `accepturl` hâlâ kanıt sayılmasın.
8. Parola, `client_secret` ve MAC anahtarı logda ve repoda olmasın.
9. Bir küçük canlı ödemeyi kendi kartınızla yapıp callback günlüğünde tek `OK` ve tek kapanış görün.
10. Classic iade API'si yoktur. İade için Checkout Modern `createRefund()` ve `Idempotency-Key` gerekir.

## Sık takılmalar

| Belirti | Bakılacak yer |
| --- | --- |
| 419 Page Expired | Callback `web` middleware içinde. CSRF istisnası veya rotayı dışarı alın. |
| Gövde HTML ve Paysera durmuyor | Hata sayfası basılıyor. Düz `OK` ve 200 şart. |
| `0x13` | URL'lerin alan adı paneldeki site ile aynı değil. |
| `0x14` | Proje parolası yanlış veya `data` bozulmuş. |
| `0x7` | `test=1` var, panelde test ödemesi kapalı. |
| ss2 eksik | İstek imzasız. `require_ss2` kapatmayın. |
| Tutar uyuşmuyor | Sipariş kuruş, callback ana birim sanılmış. `confirmsPayment` minor ister. 1.9'da `orderAmountMinor()` çevirir. |
| Çift fatura | `orderid` kilidi yok veya önbellek yalnızca tek süreçte duruyor. |
| Modern ikinci sipariş | `startCheckout()` tekrar çağrılmış. Ayrı bir idempotency anahtarı yoktur. |

Ayrıntılı API: [checkout-classic.md](checkout-classic.md), [checkout-modern.md](checkout-modern.md), [laravel.md](laravel.md).
