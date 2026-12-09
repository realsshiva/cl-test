<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | Welcome</title>
    <link rel="stylesheet" href="assets/kiosk.css?v=7">
    <?php require_once __DIR__ . '/../assets/brand_head.php'; clBrandHead('kiosk'); ?>
</head>
<body>
    <!-- The Start screen as a cake: a white card with strawberry glaze running down from its top edge
         and a cream, cherry and macaron topper sitting on it. Both pictures were modelled and rendered
         in Blender; the scripts that rebuild them are kept outside the project (kiosk-3d-assets). -->
    <main class="landing landing--cake">
        <div class="landing-cake">
            <img class="landing-cake__topper" src="assets/landing-topper.png" width="640" height="440" alt="">
            <section class="landing-cake__card">
                <img class="landing-cake__drips" src="assets/landing-drip.png" width="1320" height="312" alt="">
                <img class="landing__logo" src="assets/logo.png" alt="CakeLab">
                <span class="landing__branch" role="img" aria-label="The Dessert Shop by Grace"></span>
                <a class="landing__start" href="4cards.php">Start</a>
                <p class="landing-cake__hint">Tap Start to begin your order</p>
            </section>
        </div>
    </main>
</body>
</html>
