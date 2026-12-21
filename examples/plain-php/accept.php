<?php

declare(strict_types=1);

/**
 * Alıcının tarayıcısı ödeme sayfasından buraya döner.
 * Bu sayfa ödemenin geçtiğini kanıtlamaz. Sipariş yalnızca callback.php içinde kapanır.
 */

$orderId = isset($_GET['orderid']) && is_string($_GET['orderid']) ? $_GET['orderid'] : '';
header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>Ödeme sayfasından dönüldü</title>
</head>
<body>
    <h1>Ödeme sayfasından dönüldü</h1>
    <p>Tarayıcı dönüşü alındı. Sipariş, Paysera callback'i ss2 imzasını doğrulayıp tutar ve para birimi uyuşunca kapanır.</p>
    <?php if ($orderId !== ''): ?>
        <p>Sipariş no: <?= htmlspecialchars($orderId, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
</body>
</html>
