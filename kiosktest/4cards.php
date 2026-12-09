<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | Choose a Category</title>
    <link rel="stylesheet" href="assets/kiosk.css?v=6">
    <?php require_once __DIR__ . '/../assets/brand_head.php'; clBrandHead('kiosk'); ?>
</head>
<body>
    <main class="category-menu">
        <header class="kiosk-brand">
            <span class="kiosk-brand__mark"><img src="/cl-test/assets/favicon/android-chrome-192x192.png" alt=""></span>
            <span class="kiosk-brand__copy">
                <span class="kiosk-brand__eyebrow">Welcome to CakeLab</span>
                <h1 class="kiosk-brand__title">What are we baking for you today?</h1>
            </span>
        </header>
        <a class="category-card" href="custom/custom.php">
            <span class="category-card__copy">
                <span class="category-card__title">Design Your Own</span>
                <span class="category-card__subtitle">Pick a base cake and size, then choose the color, side design, toppings, and your message.</span>
            </span>
            <span class="category-card__icon">
                <img src="assets/Custom.png" alt="">
            </span>
        </a>

        <a class="category-card" href="standard/scitem.php?cfc-Id=Classic">
            <span class="category-card__copy">
                <span class="category-card__title">Signature Collection</span>
                <span class="category-card__subtitle">Pre-designed favorites like our Chilled Cheesecakes, ready to customize with a quick topper note.</span>
            </span>
            <span class="category-card__icon">
                <img src="assets/Signature.png" alt="">
            </span>
        </a>

        <div class="category-card category-card--soon" aria-disabled="true">
            <span class="category-card__copy">
                <span class="category-card__title">Party Bites &amp; Confection <span class="category-card__badge">Coming soon</span></span>
                <span class="category-card__subtitle">Quick treats like cupcakes, macarons, donuts, and more!</span>
            </span>
            <span class="category-card__icon">
                <img src="assets/Confection.png" alt="">
            </span>
        </div>

        <div class="category-card category-card--soon" aria-disabled="true">
            <span class="category-card__copy">
                <span class="category-card__title">Wedding &amp; Event Packages <span class="category-card__badge">Coming soon</span></span>
                <span class="category-card__subtitle">Elegant multi-tier visual galleries and bundled packages for special celebrations.</span>
            </span>
            <span class="category-card__icon">
                <img src="assets/Event.png" alt="">
            </span>
        </div>
    </main>
    <?php include __DIR__ . '/cart_footer.php'; ?>
    <script src="assets/idle.js?v=1"></script>
</body>
</html>