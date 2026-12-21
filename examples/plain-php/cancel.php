<?php

declare(strict_types=1);

/**
 * Alıcı ödemeyi iptal ettiğinde tarayıcı buraya döner.
 * Callback ayrıca gelebilir. Siparişi bu sayfada ödenmiş yapmayın.
 */

$orderId = isset($_GET['orderid']) && is_string($_GET['orderid']) ? $_GET['orderid'] : '';
header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>Ödeme iptal edildi</title>
</head>
<body>
    <h1>Ödeme iptal edildi</h1>
    <p>Alıcı Paysera sayfasından ayrıldı. Bu dönüş siparişi kapatmaz.</p>
    <?php if ($orderId !== ''): ?>
        <p>Sipariş no: <?= htmlspecialchars($orderId, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <p><a href="start-payment.php">Yeniden dene</a></p>
</body>
</html>
