<?php

declare(strict_types=1);

/**
 * Paysera Checkout Classic callback.
 *
 * ss2 OpenSSL (RSA-SHA1) ile doğrulanır. Tutar, para birimi, status ve test bayrağı
 * start-payment.php kaydıyla karşılaştırılır. Aynı orderid ikinci kez kapanmaz.
 * Başarı gövdesi düz metin OK ve HTTP 200'dir. HTML basmayın.
 *
 * accept.php ödendi sayılmaz. Yalnızca bu dosya siparişi kapatır.
 */

require_once __DIR__ . '/bootstrap.php';

use Kikko\Paysera\Checkout\Classic\PaymentStatus;
use Kikko\Paysera\Exception\PayseraException;

try {
    $query = [];
    foreach (array_merge($_GET, $_POST) as $key => $value) {
        if (!is_string($key)) {
            continue;
        }
        if (is_string($value) || is_int($value)) {
            $query[$key] = (string) $value;
        }
    }

    $callback = paysera_example_client()->classic()->parseCallback($query);
    $orderId = $callback->orderId();
    if ($orderId === null || $orderId === '') {
        paysera_fail(400, 'Callback orderid içermiyor.');
    }

    $expected = paysera_expected_order($orderId);
    if ($expected === null) {
        paysera_fail(404, 'Bu orderid için bekleyen sipariş yok.');
    }

    if ($callback->confirmsPayment($orderId, $expected['amount'], $expected['currency'], $expected['test'])) {
        $first = paysera_mark_paid_once($orderId);
        if ($first && PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Sipariş ilk kez kapatıldı: ' . $orderId . PHP_EOL);
        }
        // $first true ise stok, fatura ve e-posta burada bir kez çalışır.
        paysera_ok();
    }

    if ($callback->status() === PaymentStatus::Paid) {
        paysera_fail(409, 'İmza geçerli ancak tutar, para birimi veya test bayrağı sipariş kaydıyla uyuşmuyor. Sipariş kapatılmadı.');
    }

    // status 1 değil. İmza doğrulandı; sipariş kapanmaz. Paysera yeniden denemesin diye OK.
    paysera_ok();
} catch (PayseraException $e) {
    paysera_fail(400, $e->getMessage());
} catch (RuntimeException $e) {
    paysera_fail(500, $e->getMessage());
}
