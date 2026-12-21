# Wallet ve hesaplar

Taban: `https://wallet.paysera.com/rest/v1`.

Kimlik: MAC. İstemci: `PayseraClient::wallet()` → `WalletClient`.

Ekstre tutarı, `price` ve `sufficient-amount` minor birimdedir (kuruş). `Money::fromDecimal()` kullanın.

## Okuma

```php
$me = $paysera->wallet()->getWallet('me');
$balance = $paysera->wallet()->getBalance('me');
$statements = $paysera->wallet()->getStatements('me', ['limit' => 50]);
$reservations = $paysera->wallet()->getReservationStatements('me');
$enough = $paysera->wallet()->hasSufficientAmount('me', 1000, 'EUR');
```

| Metot | HTTP |
| --- | --- |
| `getWallet($id = 'me')` | `GET /wallet/{id}` |
| `findWallet($query)` | `GET /wallet` |
| `listWallets($query)` | `GET /wallets` |
| `getBalance($id, $query)` | `GET /wallet/{id}/balance` |
| `getStatements($id, $query)` | `GET /wallet/{id}/statements` |
| `getReservationStatements($id, $query)` | `GET /wallet/{id}/reservation-statements` |
| `hasSufficientAmount($id, $cents, $currency)` | `GET /wallet/{id}/sufficient-amount?amount={kuruş}&currency=` |

`findWallet()` tam bir sorgu parametresi ister. İki parametre `ValidationException` olur.

## Yazma

```php
$paysera->wallet()->updateWallet($walletId, ['description' => 'Mağaza']);

$paysera->wallet()->createPayment([
    'price' => 1500,
    'currency' => 'EUR',
]);

$paysera->wallet()->createTransaction($transaction);
$paysera->wallet()->createAllowance($allowance);

$paysera->wallet()->convertCurrency([
    'account_number' => 'EVP...',
    'from_currency' => 'EUR',
    'to_currency' => 'USD',
    'from_amount' => 1000,
]);
```

| Metot | HTTP |
| --- | --- |
| `updateWallet($id, $body)` | `PUT /wallet/{id}` |
| `createPayment($payment)` | `POST /payment` |
| `createTransaction($transaction)` | `POST /transaction` |
| `createAllowance($allowance)` | `POST /allowance` |
| `convertCurrency($conversion)` | `POST /currency-conversion` |

`convertCurrency()` şu alanlardan tam birini ister: `from_amount`, `from_amount_decimal`, `to_amount`, `to_amount_decimal`.

HTTP 401 `AuthenticationException` olur. HTTP 403 `ApiException` olarak kalır.

Hesap bildirimi (ekstre callback'i) ayrı bir ayrıştırıcıdadır: [other-services.md](other-services.md).
---

Kaynak: https://github.com/yuce-haydar/paysera-php-sdk (`paysera-sdk/paysera-php`). Kurulum: [30-dakikada-odeme-alma.md](30-dakikada-odeme-alma.md).
