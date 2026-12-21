# Laravel

Paket `extra.laravel` ile keşfedilir. Laravel 11 ve 12 `illuminate/support` sağlar. Çekirdek Illuminate'a bağlı değildir. Sağlayıcı yalnızca uygulama onu yüklediğinde çalışır. Laravel 10 güvenlik duyuruları Composer'ın test paketini kurmasını kestiği için test bağımlılığı değildir.

- Sağlayıcı: `Kikko\Paysera\Laravel\PayseraServiceProvider`
- Facade: `Kikko\Paysera\Laravel\Paysera` (`Paysera`)

Otomatik keşif kapalıysa `config/app.php` içine sağlayıcıyı ve takma adı siz eklersiniz.

## Yapılandırma

```bash
php artisan vendor:publish --tag=paysera-config
```

Dosya `config/paysera.php` olur. `mergeConfigFrom` yayımlamadan önce de paket şablonunu okur. Yayımlanmış dosya onu ezer.

Ortam:

```dotenv
PAYSERA_PROJECT_ID=
PAYSERA_SIGN_PASSWORD=
PAYSERA_CLIENT_ID=
PAYSERA_CLIENT_SECRET=
PAYSERA_MAC_ID=
PAYSERA_MAC_KEY=
PAYSERA_POS_TOKEN=
PAYSERA_TEST=false
PAYSERA_TEST_MODE=false
```

Kurulum ve ilk ödeme: [30-dakikada-odeme-alma.md](30-dakikada-odeme-alma.md). Kopyalanacak kontrolcü: [examples/laravel](../examples/laravel). Depo: https://github.com/yuce-haydar/paysera-php-sdk

`sign_password` değerini repoya koymayın. `PAYSERA_TEST` boşsa config `PAYSERA_TEST_MODE` okur.

## Çözümleme

Kapsayıcıda tekil örnek:

- `Kikko\Paysera\PayseraClient::class`
- `paysera`

```php
public function __construct(private \Kikko\Paysera\PayseraClient $paysera) {}
```

Facade aynı örneği verir:

```php
use Kikko\Paysera\Laravel\Paysera;

Paysera::classic();
Paysera::modern();
Paysera::transfers();
Paysera::wallet();
Paysera::recurring();
Paysera::delivery();
Paysera::pos();
Paysera::sms();
Paysera::openBanking();
Paysera::notifications();
```

## Classic ödeme

```php
public function redirect(Order $order)
{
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
}
```

## Callback

```php
use Kikko\Paysera\Checkout\Classic\CallbackResponse;
use Kikko\Paysera\Exception\PayseraException;

public function callback(Request $request)
{
    try {
        $data = Paysera::classic()->parseCallback($request->query());
    } catch (PayseraException $e) {
        report($e);
        return response('ERROR', 400);
    }

    $order = Order::query()->where('public_id', $data->orderId())->first();
    if ($order !== null && $data->confirmsPayment(
        (string) $order->public_id,
        $order->amount_minor,
        $order->currency,
        filter_var(config('paysera.checkout.classic.test'), FILTER_VALIDATE_BOOLEAN)
    )) {
        $order->markPaidOnce();
    }

    return response(CallbackResponse::ok(), 200, ['Content-Type' => 'text/plain']);
}
```

Aynı `orderid` birden fazla gelebilir. Kapatma işlemi tek seferlik olmalıdır.

`(bool) "false"` PHP'de true olur. Test bayrağını `filter_var` ile okuyun. Callback rotasını `routes/web.php` içine koyarsanız CSRF 419 döner. Hazır rota ve istisna: `examples/laravel`.

## Modern webhook

```php
public function webhook(Request $request)
{
    $event = Paysera::modern()->parseWebhook(
        $request->getContent(),
        $request->headers->all()
    );

    if ($event->isKnown()) {
        ProcessPayseraWebhook::dispatch($event->qualifiedName(), $event->payload);
    }

    return response()->noContent();
}
```

Ham gövdeyi `getContent()` ile verin. Laravel'in JSON çözümlemesi imzayı bozar. `client_secret` config'teki Modern sırrıdır.

## Kuyruk

`PayseraClient` her çözümlemede yeni Guzzle taşıması kurar. Kuyruk işçisinde facade'i metot içinde çağırın. İstemciyi işin kurucusuna serileştirmeyin.
