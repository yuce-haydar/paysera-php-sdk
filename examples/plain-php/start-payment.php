<?php

declare(strict_types=1);

/**
 * Checkout Classic ödemesini açar ve Paysera'ya yönlendirir.
 *
 * Tarayıcı: https://magaza.ornek/start-payment.php?orderid=SIP-1001&amount=10.00
 * CLI:      php start-payment.php   (yönlendirme adresini basar)
 *
 * amount ana birimdir ve iki hane ister. 10.00 EUR, istekte 1000 minor birim olur.
 */

require_once __DIR__ . '/bootstrap.php';

use Kikko\Paysera\Exception\PayseraException;
use Kikko\Paysera\Support\Money;

try {
    $orderId = $_GET['orderid'] ?? ('SIP-' . gmdate('YmdHis'));
    if (!is_string($orderId) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $orderId)) {
        paysera_fail(400, 'orderid en fazla 40 karakter olabilir ve yalnızca harf, rakam, _ ve - içerebilir.');
    }
    $major = $_GET['amount'] ?? '10.00';
    if (!is_string($major) || !preg_match('/^\d+\.\d{2}$/', $major)) {
        paysera_fail(400, 'amount 10.00 biçiminde, ana birimde ve iki kuruş hanesiyle verilmelidir.');
    }

    $currency = 'EUR';
    $amountMinor = Money::fromDecimal($major, $currency);
    $test = paysera_test_mode();
    $appUrl = paysera_app_url();
    if (!str_starts_with($appUrl, 'https://')) {
        fwrite(STDERR, "Uyarı: APP_URL HTTPS değil. Paysera callback'i herkese açık bir HTTPS adresine gider.\n");
    }

    $signed = paysera_example_client()->classic()->paymentRequest([
        'orderid' => $orderId,
        'amount' => $amountMinor,
        'currency' => $currency,
        'accepturl' => $appUrl . '/accept.php',
        'cancelurl' => $appUrl . '/cancel.php',
        'callbackurl' => $appUrl . '/callback.php',
        'paytext' => 'Sipariş ' . $orderId,
        'test' => $test,
    ]);
    paysera_remember_order($orderId, $amountMinor, $currency, $test);

    $url = $signed->redirectUrl();
    if (PHP_SAPI === 'cli') {
        echo $url, PHP_EOL;
        exit(0);
    }

    header('Location: ' . $url, true, 302);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $url;
    exit(0);
} catch (PayseraException | RuntimeException $e) {
    paysera_fail(500, $e->getMessage());
}
