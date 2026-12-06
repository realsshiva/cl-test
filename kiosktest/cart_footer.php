<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$footerCart = isset($_SESSION['kiosk_cart']) && is_array($_SESSION['kiosk_cart'])
    ? $_SESSION['kiosk_cart']
    : [];
$footerTotalCents = 0;
$footerItemCount = 0;
$footerHasCustom = false;
foreach ($footerCart as $footerItem) {
    $footerHasCustom = $footerHasCustom || (($footerItem['type'] ?? 'standard') === 'custom');
    $footerQuantity = max(0, (int) ($footerItem['quantity'] ?? 0));
    $footerPriceCents = (int) round((float) ($footerItem['unit_price'] ?? 0) * 100);
    $footerTotalCents += $footerPriceCents * $footerQuantity;
    $footerItemCount += $footerQuantity;
}
$footerTotal = number_format($footerTotalCents / 100, 2, '.', ',');
?>
<footer class="kiosk-cart-footer" aria-label="My Orders summary">
    <div class="kiosk-cart-footer__summary">
        <strong>My Orders</strong>
        <span>Total: ₱<?= htmlspecialchars($footerTotal, ENT_QUOTES, 'UTF-8') ?><?= $footerHasCustom ? ' + custom cake' : '' ?></span>
        <span>Items: <?= $footerItemCount ?></span>
    </div>
    <a href="/cl-test/kiosktest/cart.php">View Order &gt;&gt;&gt;</a>
</footer>
