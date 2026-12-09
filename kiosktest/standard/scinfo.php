<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../../invtest/db.php';
require_once __DIR__ . '/../../assets/photo.php';

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// A size the customer can read, e.g. '6" × 2.5"' (width × height), from values like '6 Inches'.
// When both values are the same (as on some round cheesecakes) only the width is shown: '8"'.
function kioskSizeLabel(string $width, string $height): string
{
    $inches = static function (string $value): string {
        $value = trim($value);
        return preg_match('/^(\d+(?:\.\d+)?)\s*(?:in(?:ch(?:es)?)?|")?$/i', $value, $match) ? $match[1] . '"' : $value;
    };
    $w = $inches($width);
    $h = $inches($height);
    if ($w === '' || $w === $h) {
        return $w !== '' ? $w : $h;
    }
    return $h !== '' ? $w . ' × ' . $h : $w;
}

$itemId = filter_var($_GET['cfi-Id'] ?? null, FILTER_VALIDATE_INT);
$recipeId = trim((string) ($_GET['rec-Id'] ?? ''));
$categoryId = trim((string) ($_GET['cfc-Id'] ?? ''));
$item = null;
$variants = [];
$loadError = '';
$categories = [];

if ($itemId === false || $itemId < 1 || $recipeId === '') {
    http_response_code(400);
    exit('A valid cake item is required.');
}

try {
    $itemStatement = $conn->prepare(
        'SELECT i.`cfi-Id`, i.`cfc-Id`, i.`rec-Id`, i.`cfi-Description`,
                i.`cfi-Photopath`, r.`rec-Name`
         FROM `m13.2-cakefamily_item` i
         INNER JOIN `m22-recipe_master` r ON r.`rec-Id` = i.`rec-Id`
         WHERE i.`cfi-Id` = ? AND i.`rec-Id` = ?
         LIMIT 1'
    );
    $itemStatement->bind_param('is', $itemId, $recipeId);
    $itemStatement->execute();
    $itemResult = $itemStatement->get_result();
    $item = $itemResult->fetch_assoc();
    $itemStatement->close();

    if (!$item) {
        http_response_code(404);
        exit('Cake item not found.');
    }

    $variantStatement = $conn->prepare(
        'SELECT v.`cfv-Id`, v.`recvar-Id`, v.`cfv-Height`, v.`cfv-Width`,
                v.`cfv-Pax`, v.`cfv-Price`
         FROM `m13.3-cakefamily_variant` v
         WHERE v.`cfi-Id` = ?
         ORDER BY v.`cfv-Price` ASC, v.`cfv-Id` ASC'
    );
    $variantStatement->bind_param('i', $itemId);
    $variantStatement->execute();
    $variantResult = $variantStatement->get_result();

    while ($row = $variantResult->fetch_assoc()) {
        $variants[] = $row;
    }

    $variantStatement->close();

    $categoryList = $conn->query(
        "SELECT `cfc-Id`, `cfc-Name`
         FROM `m13-cakefamily_category`
         WHERE `cfc-Id` IN ('Classic', 'Premium', 'Chicago')"
    );
    $categoriesById = [];
    while ($categoryRow = $categoryList->fetch_assoc()) {
        $categoriesById[(string) $categoryRow['cfc-Id']] = $categoryRow;
    }
    foreach (['Classic', 'Premium', 'Chicago'] as $allowedCategoryId) {
        if (isset($categoriesById[$allowedCategoryId])) {
            $categories[] = $categoriesById[$allowedCategoryId];
        }
    }
} catch (mysqli_sql_exception | RuntimeException $exception) {
    error_log('Cake family item detail load error: ' . $exception->getMessage());
    $loadError = 'Cake item details could not be loaded.';
}

$categoryId = $item ? (string) $item['cfc-Id'] : $categoryId;
$selectedVariantIndex = 0;
$selectedVariant = $variants[$selectedVariantIndex] ?? null;
$itemName = $item ? (string) $item['rec-Name'] : 'Cake';
$description = $item ? trim((string) $item['cfi-Description']) : '';
if (!isset($_SESSION['kiosk_cart_csrf'])) {
    $_SESSION['kiosk_cart_csrf'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | <?= esc($itemName) ?></title>
    <link rel="stylesheet" href="../assets/kiosk.css?v=9">
    <?php require_once __DIR__ . '/../../assets/brand_head.php'; clBrandHead('kiosk'); ?>
</head>
<body>
    <main>
        <div class="cake-detail-page">
        <?php if ($loadError !== ''): ?>
            <p class="cake-detail-page__message" role="alert"><?= esc($loadError) ?></p>
        <?php elseif (!$item): ?>
            <p class="cake-detail-page__message">Cake item not found.</p>
        <?php else: ?>
            <div class="cake-detail-layout">
                <article class="cake-detail-product">
                    <div class="cake-detail-product__photo" aria-label="Chosen cake photo">
                        <?php $itemPhoto = clPhotoUrl($item['cfi-Photopath'] ?? null); ?>
                        <?php if ($itemPhoto !== ''): ?>
                            <img src="<?= esc($itemPhoto) ?>" alt="<?= esc($itemName) ?>">
                        <?php else: ?>
                            <span aria-hidden="true"></span>
                        <?php endif; ?>
                    </div>
                    <div class="cake-detail-product__copy">
                        <p class="cake-detail-product__eyebrow">Chosen Cake</p>
                        <h1><?= esc($itemName) ?></h1>
                        <p class="cake-detail-product__price" id="selectedPrice">
                            <?= $selectedVariant ? '₱' . esc(number_format((float) $selectedVariant['cfv-Price'], 2)) : 'Price unavailable' ?>
                        </p>
                    </div>
                </article>

                <section class="cake-detail-info" aria-label="Cake information">
                    <section class="cake-detail-section">
                        <h2>Description</h2>
                        <p><?= $description !== '' ? esc($description) : 'No description available.' ?></p>
                    </section>

                    <section class="cake-detail-section">
                        <h2>Available Sizes</h2>
                        <?php if ($variants === []): ?>
                            <p>No sizes available.</p>
                        <?php else: ?>
                            <div class="cake-detail-sizes" role="list">
                                <?php foreach ($variants as $index => $variant): ?>
                                    <button
                                        type="button"
                                        class="cake-detail-size<?= $index === $selectedVariantIndex ? ' is-selected' : '' ?>"
                                        role="listitem"
                                        data-index="<?= (int) $index ?>"
                                        data-variant-id="<?= (int) $variant['cfv-Id'] ?>"
                                        data-price="<?= esc(number_format((float) $variant['cfv-Price'], 2, '.', '')) ?>"
                                        data-height="<?= esc((string) $variant['cfv-Height']) ?>"
                                        data-width="<?= esc((string) $variant['cfv-Width']) ?>"
                                        data-pax="<?= esc((string) $variant['cfv-Pax']) ?>"
                                        aria-pressed="<?= $index === $selectedVariantIndex ? 'true' : 'false' ?>"
                                    >
                                        <span class="cake-detail-size__label"><?= esc(kioskSizeLabel((string) $variant['cfv-Width'], (string) $variant['cfv-Height'])) ?></span>
                                        <span class="cake-detail-size__meta"><?= esc((string) $variant['cfv-Pax']) ?> · ₱<?= esc(number_format((float) $variant['cfv-Price'], 2)) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="cake-detail-section cake-detail-quantity">
                        <h2>Quantity</h2>
                        <div class="cake-detail-quantity__control" aria-label="Quantity">
                            <button type="button" id="quantityDecrease" aria-label="Decrease quantity">−</button>
                            <output id="quantityValue" aria-live="polite" aria-atomic="true">1</output>
                            <button type="button" id="quantityIncrease" aria-label="Increase quantity">+</button>
                        </div>
                    </section>

                    <section class="cake-detail-section cake-detail-measures">
                        <div class="cake-detail-measure">
                            <h2>Dimensions</h2>
                            <div class="cake-detail-dimension">
                                <strong id="dimensionHeight"><?= esc((string) ($selectedVariant['cfv-Height'] ?? '-')) ?></strong>
                                <div class="cake-detail-dimension__image">
                                    <img src="../assets/dmsn.png" alt="Cake dimensions">
                                </div>
                                <strong id="dimensionWidth"><?= esc((string) ($selectedVariant['cfv-Width'] ?? '-')) ?></strong>
                            </div>
                        </div>

                        <div class="cake-detail-measure">
                            <h2>Good For</h2>
                            <div class="cake-detail-pax">
                                <img src="../assets/pax.png" alt="Number of people">
                                <strong id="paxLabel"><?= esc((string) ($selectedVariant['cfv-Pax'] ?? '-')) ?></strong>
                            </div>
                        </div>
                    </section>
                </section>
            </div>
        <?php endif; ?>

        <footer class="cake-detail-footer">
            <a class="cake-detail-footer__back" href="scitem.php?cfc-Id=<?= rawurlencode($categoryId !== '' ? $categoryId : 'Classic') ?>">Back</a>
            <form class="cake-detail-footer__form" method="post" action="../cart.php">
                <input type="hidden" name="csrf_token" value="<?= esc((string) $_SESSION['kiosk_cart_csrf']) ?>">
                <input type="hidden" name="action" value="add">
                <input type="hidden" id="cartVariantId" name="variant_id" value="<?= (int) ($selectedVariant['cfv-Id'] ?? 0) ?>">
                <input type="hidden" id="cartQuantity" name="quantity" value="1">
                <button type="submit" class="cake-detail-footer__cart">Add to Cart</button>
            </form>
        </footer>
        </div>
    </main>

    <script>
        document.querySelectorAll('.cake-detail-size').forEach((button) => {
            button.addEventListener('click', () => {
                document.querySelectorAll('.cake-detail-size').forEach((sizeButton) => {
                    sizeButton.classList.remove('is-selected');
                    sizeButton.setAttribute('aria-pressed', 'false');
                });

                button.classList.add('is-selected');
                button.setAttribute('aria-pressed', 'true');

                document.getElementById('selectedPrice').textContent =
                    '₱' + Number(button.dataset.price).toLocaleString('en-PH', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                document.getElementById('dimensionHeight').textContent = button.dataset.height;
                document.getElementById('dimensionWidth').textContent = button.dataset.width;
                document.getElementById('paxLabel').textContent = button.dataset.pax;
            });
        });

        const quantityValue = document.getElementById('quantityValue');
        const quantityDecrease = document.getElementById('quantityDecrease');
        const quantityIncrease = document.getElementById('quantityIncrease');
        const cartQuantity = document.getElementById('cartQuantity');
        const cartVariantId = document.getElementById('cartVariantId');

        if (quantityValue && quantityDecrease && quantityIncrease && cartQuantity) {
            let quantity = 1;
            quantityDecrease.disabled = true;
            quantityIncrease.disabled = quantity >= 999999;

            quantityDecrease.addEventListener('click', () => {
                if (quantity > 1) {
                    quantity -= 1;
                    quantityValue.textContent = quantity;
                    cartQuantity.value = quantity;
                    quantityDecrease.disabled = quantity === 1;
                    quantityIncrease.disabled = quantity >= 999999;
                }
            });

            quantityIncrease.addEventListener('click', () => {
                if (quantity >= 999999) return;
                quantity += 1;
                quantityValue.textContent = quantity;
                cartQuantity.value = quantity;
                quantityDecrease.disabled = false;
                quantityIncrease.disabled = quantity >= 999999;
            });
        }

        if (cartVariantId) {
            document.querySelectorAll('.cake-detail-size').forEach((button) => {
                button.addEventListener('click', () => {
                    cartVariantId.value = button.dataset.variantId;
                });
            });
        }
    </script>
    <script src="../assets/idle.js?v=1"></script>
</body>
</html>