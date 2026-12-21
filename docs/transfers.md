# Transfers

Taban: `https://wallet.paysera.com/transfer/rest/v1`.

Kimlik: MAC `hmac-sha-256`. Kimlik bilgisi self-servis değildir; Paysera destek ekibi verir. Yalnızca üretim vardır. Çağrılar gerçek para hareket ettirir.

İstemci: `PayseraClient::transfers()` → `TransferClient`.

`amount.amount` string'dir. Kütüphane kuruşa çevirmez. Create Transfer sayfasındaki örnekle aynı ölçeği gönderin.

## Yaşam döngüsü

`new` → `register` → `sign` → `done`.

`DELETE /transfers/{id}` durumu `rejected` yapar. `failed` işleme sırasında oluşur.

`TransferStatus`: `new`, `registered`, `signed`, `done`, `rejected`, `failed`.

Oluşan transfer görünmezdir. `register` / `sign` veya `auto_process_to_done` onu ilerletir. İmza öncesi `vop_check` alanını okuyun.

```php
$transfer = $paysera->transfers()->createTransfer([
    'amount' => ['amount' => '10.00', 'currency' => 'EUR'],
    'beneficiary' => $beneficiary,
    'payer' => $payer,
]);

$id = (string) $transfer['id'];
$paysera->transfers()->registerTransfer($id);
$paysera->transfers()->signTransfer($id);
$current = $paysera->transfers()->getTransfer($id);
```

| Metot | HTTP |
| --- | --- |
| `createTransfer($transfer)` | `POST /transfers` |
| `getTransfer($id)` | `GET /transfers/{id}` |
| `listTransfers($query)` | `GET /transfers` |
| `registerTransfer($id, $body)` | `PUT /transfers/{id}/register` |
| `reserveTransfer($id, $body)` | `PUT /transfers/{id}/reserve` |
| `signTransfer($id, $body)` | `PUT /transfers/{id}/sign` |
| `cancelTransfer($id)` | `DELETE /transfers/{id}` |

`listTransfers()` sorgusunda `debit_account_number` veya `credit_account_number` olmalıdır. İkisi de yoksa `ValidationException` fırlar ve istek gitmez.

`amount`, `beneficiary` ve `payer` nesne olmak zorundadır. `$beneficiary` ve `$payer` Create Transfer şemasındaki nesnelerdir. Kütüphane bu nesnelerin iç alanlarını yeniden adlandırmaz. `amount.amount` string kalır.

Tek pencere (single window) yolları bu istemcide sabitlenmemiştir. Belgelediğiniz yolu `request($method, $path, $options)` ile çağırın. `TransferClient`, `ApiClient` olduğundan bu metot açıktır.

## MAC

Normalleştirilmiş dize, her satır `\n` ile biter (son satır da):

```
{timestamp}\n
{nonce}\n
{METHOD}\n
{path ve query}\n
{host küçük harf}\n
{port}\n
{ext}\n
```

HTTPS portu her zaman `443`, HTTP portu `80`'dir. Yol, sorgu dahil tam yoldur (`/transfer/rest/v1/transfers/10145`). `ext` boş olabilir. Gövde boş değilse `ext` içine `body_hash=` + `urlencode(base64(sha256(gövde)))` yazılır. Boş SHA-256 base64 değeri `47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=` dır ve boş gövdede kullanılmaz.

`mac = base64(hmac_sha256(mac_key, normalized))`. Anahtar ham string'dir, base64 çözülmez. Nonce 32 alfasayısal karakterdir. Algoritma yalnızca `hmac-sha-256`. İsteğe bağlı `ext` alanları: `project_id`, `location_id`.

Başlık: `Authorization: MAC id="...", ts="...", nonce="...", mac="...", ext="..."`.
---

Kaynak: https://github.com/yuce-haydar/paysera-php-sdk (`paysera-sdk/paysera-php`). Kurulum: [30-dakikada-odeme-alma.md](30-dakikada-odeme-alma.md).
