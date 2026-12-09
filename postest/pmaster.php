<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$categoryId = trim($_GET['ptc-Id'] ?? $_POST['ptc-Id'] ?? '');
if ($categoryId === '' || !ctype_digit($categoryId)) {
    http_response_code(400);
    exit('A valid product category is required.');
}

$categoryQuery = $conn->prepare(
    'SELECT `ptc-Id`, `ptc-Category`, `reccat-Id`
     FROM `m10-product_category`
     WHERE `ptc-Id` = ?
     LIMIT 1'
);
$categoryQuery->bind_param('i', $categoryId);
$categoryQuery->execute();
$category = $categoryQuery->get_result()->fetch_assoc();
$categoryQuery->close();

if (!$category) {
    http_response_code(404);
    exit('Product category not found.');
}

$inventoryMode = ($_GET['view'] ?? '') === 'inventory';
$embedded = $inventoryMode && ($_GET['embedded'] ?? '') === '1';
if (posIsManager() && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')) {
    http_response_code(403);
    exit('Retail Managers cannot add or edit products.');
}
if (posIsManager() && !$inventoryMode) {
    header('Location: /cl-test/postest/pmaster.php?ptc-Id=' . rawurlencode($categoryId) . '&view=inventory');
    exit;
}
$error = '';
$success = '';
$selectedSource = '';
$selectedRecipeId = '';
$selectedVariantId = '';
$externalName = '';
$externalVariant = '';
$productPrice = '';
$editProductId = '';
$editProductName = '';
$editProductVariant = '';
$editIsExternal = false;
$editingProduct = false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = $_POST['action'] ?? 'add_product';

    if ($action === 'edit_product') {
        $editingProduct = true;
        $editProductId = trim($_POST['pti-Id'] ?? '');
        $editProductName = trim($_POST['product-name'] ?? '');
        $editProductVariant = trim($_POST['product-variant'] ?? '');
        $productPrice = trim($_POST['price'] ?? '');

        if ($editProductId === '' || !ctype_digit($editProductId)) {
            $error = 'Choose a valid product to edit.';
        } else {
            $existingProductQuery = $conn->prepare(
                'SELECT p.`pti-Id`, p.`pti-Name`, p.`pti-Variant`, p.`pti-CutFrom`,
                        slice.`pti-Id` AS slice_id, slice.`pti-CutYield` AS slice_yield,
                        EXISTS (
                            SELECT 1
                            FROM `m22-recipe_master` r
                            INNER JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
                            LEFT JOIN `m222-recipe_variant3` v ON v.`rec-Id` = r.`rec-Id`
                            WHERE r.`reccat-Id` = c.`reccat-Id`
                              AND r.`rec-Name` = p.`pti-Name`
                              AND (
                                  (v.`recvar-Id` IS NULL AND p.`pti-Variant` IS NULL)
                                  OR v.`recvar-Type` <=> p.`pti-Variant`
                              )
                        ) AS is_bakeshop
                 FROM `m10.1-product_information` p
                 LEFT JOIN `m10.1-product_information` slice ON slice.`pti-CutFrom` = p.`pti-Id`
                 WHERE p.`pti-Id` = ? AND p.`ptc-Id` = ?
                 LIMIT 1'
            );
            $existingProductQuery->bind_param('ii', $editProductId, $categoryId);
            $existingProductQuery->execute();
            $existingProduct = $existingProductQuery->get_result()->fetch_assoc();
            $existingProductQuery->close();

            if (!$existingProduct) {
                $error = 'Product not found in this category.';
                $editingProduct = false;
            } else {
                $editIsExternal = !(bool)$existingProduct['is_bakeshop'];
                if ($error === '') {
                    // A slice costs exactly its whole cake's price / slices per cake, so the whole cake's
                    // price sets both, in steps that keep the slice price in whole ₱5.
                    $sliceId = $existingProduct['slice_id'] !== null ? (int)$existingProduct['slice_id'] : null;
                    $sliceYield = (int)($existingProduct['slice_yield'] ?? 0);
                    $priceCents = is_numeric($productPrice) ? (int)round((float)$productPrice * 100) : 0;
                    if ($productPrice === '' || !is_numeric($productPrice) || (float)$productPrice < 0 || (float)$productPrice > 99999999.99) {
                        $error = 'Enter a valid product price from 0.00 to 99999999.99.';
                    } elseif ($existingProduct['pti-CutFrom'] !== null) {
                        $error = 'A slice is priced from its whole cake. Change the price of the whole cake instead.';
                    } elseif ($sliceId !== null && $sliceYield > 0 && $priceCents % ($sliceYield * 500) !== 0) {
                        $error = 'This cake is also sold by the slice: enter a price in steps of ₱'
                            . ($sliceYield * 5) . ' so each of its ' . $sliceYield . ' slices costs a whole ₱5 step.';
                    } elseif ($editIsExternal && ($editProductName === '' || strlen($editProductName) > 50)) {
                        $error = 'Enter a product name no longer than 50 characters.';
                    } elseif ($editIsExternal && strlen($editProductVariant) > 50) {
                        $error = 'Product variant must be no longer than 50 characters.';
                    } else {
                        $price = (float)$productPrice;
                        if ($editIsExternal) {
                            $variantName = $editProductVariant === '' ? null : $editProductVariant;
                            $update = $conn->prepare(
                                'UPDATE `m10.1-product_information`
                                 SET `pti-Name` = ?, `pti-Variant` = ?, `pti-Price` = ?
                                 WHERE `pti-Id` = ? AND `ptc-Id` = ?'
                            );
                            $update->bind_param('ssdii', $editProductName, $variantName, $price, $editProductId, $categoryId);
                        } else {
                            $update = $conn->prepare(
                                'UPDATE `m10.1-product_information`
                                 SET `pti-Price` = ?
                                 WHERE `pti-Id` = ? AND `ptc-Id` = ?'
                            );
                            $update->bind_param('dii', $price, $editProductId, $categoryId);
                        }
                        $conn->begin_transaction();
                        $update->execute();
                        $update->close();
                        if ($sliceId !== null && $sliceYield > 0) {
                            $slicePrice = number_format($priceCents / $sliceYield / 100, 2, '.', '');
                            $sliceUpdate = $conn->prepare(
                                'UPDATE `m10.1-product_information` SET `pti-Price` = ? WHERE `pti-Id` = ?'
                            );
                            $sliceUpdate->bind_param('si', $slicePrice, $sliceId);
                            $sliceUpdate->execute();
                            $sliceUpdate->close();
                        }
                        $conn->commit();
                        $success = $sliceId !== null ? 'Product updated. Its slice price is now ₱'
                            . number_format($priceCents / max($sliceYield, 1) / 100, 2) . '.' : 'Product updated.';
                        $editingProduct = false;
                    }
                }
            }
        }
    } elseif ($action === 'add_product') {
        $selectedSource = $_POST['product-source'] ?? '';
        $productPrice = trim($_POST['price'] ?? '');

        if ($productPrice === '' || !is_numeric($productPrice) || (float)$productPrice < 0 || (float)$productPrice > 99999999.99) {
            $error = 'Enter a valid product price from 0.00 to 99999999.99.';
        } elseif ($selectedSource === 'bakeshop') {
        $selectedRecipeId = trim($_POST['rec-Id'] ?? '');
        $selectedVariantId = trim($_POST['recvar-Id'] ?? '');

        if ($category['reccat-Id'] === null) {
            $error = 'Bakeshop products can only be added to a category linked to a Bakeshop category.';
        } elseif ($selectedRecipeId === '') {
            $error = 'Choose a Bakeshop product name.';
        } else {
            $recipeQuery = $conn->prepare(
                'SELECT `rec-Name`
                 FROM `m22-recipe_master`
                 WHERE `rec-Id` = ? AND `reccat-Id` = ?
                 LIMIT 1'
            );
            $recipeQuery->bind_param('ss', $selectedRecipeId, $category['reccat-Id']);
            $recipeQuery->execute();
            $recipe = $recipeQuery->get_result()->fetch_assoc();
            $recipeQuery->close();

            if (!$recipe) {
                $error = 'The selected Bakeshop product does not belong to this category.';
            } elseif (strlen($recipe['rec-Name']) > 50) {
                $error = 'The selected Bakeshop product name is longer than the product name field allows.';
            } else {
                $variantName = null;
                $variantCountQuery = $conn->prepare(
                    'SELECT COUNT(*) AS variant_count
                     FROM `m222-recipe_variant3`
                     WHERE `rec-Id` = ?'
                );
                $variantCountQuery->bind_param('s', $selectedRecipeId);
                $variantCountQuery->execute();
                $variantCount = (int)$variantCountQuery->get_result()->fetch_assoc()['variant_count'];
                $variantCountQuery->close();

                if ($variantCount > 0 && $selectedVariantId === '') {
                    $error = 'Choose a Bakeshop product variant.';
                } elseif ($selectedVariantId !== '') {
                    $variantQuery = $conn->prepare(
                        'SELECT `recvar-Type`
                         FROM `m222-recipe_variant3`
                         WHERE `recvar-Id` = ? AND `rec-Id` = ?
                         LIMIT 1'
                    );
                    $variantQuery->bind_param('ss', $selectedVariantId, $selectedRecipeId);
                    $variantQuery->execute();
                    $variant = $variantQuery->get_result()->fetch_assoc();
                    $variantQuery->close();

                    if (!$variant) {
                        $error = 'The selected variant does not belong to this Bakeshop product.';
                    } else {
                        $variantName = $variant['recvar-Type'];
                    }
                }

                if ($error === '') {
                    $insert = $conn->prepare(
                        'INSERT INTO `m10.1-product_information`
                            (`ptc-Id`, `pti-Name`, `pti-Variant`, `pti-Price`)
                         VALUES (?, ?, ?, ?)'
                    );
                    $price = (float)$productPrice;
                    $insert->bind_param('issd', $categoryId, $recipe['rec-Name'], $variantName, $price);
                    $insert->execute();
                    $insert->close();
                    $success = 'Product added.';
                }
            }
        }
    } elseif ($selectedSource === 'external') {
        $externalName = trim($_POST['product-name'] ?? '');
        $externalVariant = trim($_POST['product-variant'] ?? '');

        if ($externalName === '' || strlen($externalName) > 50) {
            $error = 'Enter a product name no longer than 50 characters.';
        } elseif (strlen($externalVariant) > 50) {
            $error = 'Product variant must be no longer than 50 characters.';
        } else {
            $variantName = $externalVariant === '' ? null : $externalVariant;
            $insert = $conn->prepare(
                'INSERT INTO `m10.1-product_information`
                    (`ptc-Id`, `pti-Name`, `pti-Variant`, `pti-Price`)
                 VALUES (?, ?, ?, ?)'
            );
            $price = (float)$productPrice;
            $insert->bind_param('issd', $categoryId, $externalName, $variantName, $price);
            $insert->execute();
            $insert->close();
            $success = 'Product added.';
        }
    } else {
        $error = 'Choose a product type.';
    }
    } else {
        $error = 'Invalid product action.';
    }
}

$recipes = [];
$variants = [];
if ($category['reccat-Id'] !== null) {
    $recipeList = $conn->prepare(
        'SELECT `rec-Id`, `rec-Name`
         FROM `m22-recipe_master`
         WHERE `reccat-Id` = ?
         ORDER BY `rec-Name`'
    );
    $recipeList->bind_param('s', $category['reccat-Id']);
    $recipeList->execute();
    $recipeResult = $recipeList->get_result();
    while ($row = $recipeResult->fetch_assoc()) {
        $recipes[] = $row;
    }
    $recipeList->close();

    $variantList = $conn->prepare(
        'SELECT v.`recvar-Id`, v.`rec-Id`, v.`recvar-Type`
         FROM `m222-recipe_variant3` v
         INNER JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
         WHERE r.`reccat-Id` = ?
         ORDER BY v.`recvar-Type`'
    );
    $variantList->bind_param('s', $category['reccat-Id']);
    $variantList->execute();
    $variantResult = $variantList->get_result();
    while ($row = $variantResult->fetch_assoc()) {
        $variants[] = $row;
    }
    $variantList->close();
}

$productsQuery = $conn->prepare(
    'SELECT p.`pti-Id`, p.`pti-Photo`, p.`pti-Name`, p.`pti-Variant`, p.`pti-Price`,
            NOT EXISTS (
                SELECT 1
                FROM `m22-recipe_master` r
                INNER JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
                LEFT JOIN `m222-recipe_variant3` v ON v.`rec-Id` = r.`rec-Id`
                WHERE r.`reccat-Id` = c.`reccat-Id`
                  AND r.`rec-Name` = p.`pti-Name`
                  AND (
                      (v.`recvar-Id` IS NULL AND p.`pti-Variant` IS NULL)
                      OR v.`recvar-Type` <=> p.`pti-Variant`
                  )
            ) AS is_external
     FROM `m10.1-product_information` p
     WHERE p.`ptc-Id` = ?
     ORDER BY p.`pti-Name`, p.`pti-Variant`'
);
$productsQuery->bind_param('i', $categoryId);
$productsQuery->execute();
$productsResult = $productsQuery->get_result();
$products = [];
while ($row = $productsResult->fetch_assoc()) {
    $products[] = $row;
}
$productsQuery->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($category['ptc-Category']) ?> Products · CakeLab POS</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
    <style>
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 16px;
        }
        .product-card {
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border: 1px solid var(--cl-border);
            border-radius: var(--cl-radius-lg);
            background: var(--cl-surface);
            color: inherit;
            text-decoration: none;
            box-shadow: var(--cl-shadow-sm);
            transition: border-color .15s ease, box-shadow .15s ease, transform .15s ease;
        }
        .product-card:hover, .product-card:focus-visible {
            border-color: rgba(var(--cl-accent-rgb), .45);
            box-shadow: var(--cl-shadow);
            transform: translateY(-2px);
            color: inherit;
        }
        .product-photo {
            display: grid;
            place-items: center;
            width: 100%;
            aspect-ratio: 4 / 3;
            object-fit: cover;
            background: var(--cl-surface-2);
            color: var(--cl-faint);
        }
        .product-photo .cl-icon { width: 34px; height: 34px; }
        span.product-photo { aspect-ratio: auto; height: 88px; background: linear-gradient(135deg, var(--cl-accent-soft), var(--cl-surface-2)); color: var(--cl-accent); }
        span.product-photo .cl-icon { width: 28px; height: 28px; opacity: .6; }
        .product-details { display: flex; flex-direction: column; gap: 2px; padding: 14px 16px 16px; }
        .product-details h3 { margin: 0; overflow-wrap: anywhere; }
        .product-variant { margin: 0; color: var(--cl-muted); font-size: .88rem; }
        .product-price { margin: 6px 0 0; color: var(--cl-ink); font-weight: 700; font-variant-numeric: tabular-nums; }
        .product-empty { padding: 36px 16px; }
        .choice-list { display: grid; gap: 8px; margin: 0 0 16px; }
        .choice {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            border: 1px solid var(--cl-border-strong);
            border-radius: var(--cl-radius);
            font-weight: 600;
            cursor: pointer;
        }
        .choice:hover { border-color: var(--cl-border-hover); background: var(--cl-surface-2); }
        .choice:has(input:checked) { border-color: var(--cl-accent); background: var(--cl-accent-soft); }
        .field-group { display: flex; flex-direction: column; gap: 14px; margin-bottom: 14px; }
        .field-group .cl-field { margin: 0; }
    </style>
</head>
<body<?= $embedded ? ' class="cl-embedded"' : '' ?>>
    <?php if (!$embedded): ?>
        <?php include __DIR__ . '/pos_nav.php'; ?>
    <?php endif; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <?= clCrumbs($inventoryMode
                    ? [['Product categories', 'pcat.php?view=inventory' . ($embedded ? '&embedded=1' : '')], [$category['ptc-Category']]]
                    : [['Settings', '/cl-test/postest/settings.php'], ['Product categories', '/cl-test/postest/pcat.php'], [$category['ptc-Category']]]) ?>
                <h1 class="cl-title"><?= e($category['ptc-Category']) ?></h1>
                <p class="cl-subtitle"><?= $inventoryMode ? 'Choose a product to see its stock on hand.' : 'Choose a product to edit its price or details.' ?></p>
            </div>
            <?php if (!$inventoryMode): ?>
                <div class="cl-page-actions">
                    <button class="cl-btn cl-btn-primary" id="open-product-form" type="button"><?= clIcon('plus') ?>Add product</button>
                </div>
            <?php endif; ?>
        </header>

        <?php if ($error !== ''): ?>
            <p class="cl-alert cl-alert-danger" role="alert"><?= e($error) ?></p>
        <?php endif; ?>
        <?php if ($success !== ''): ?>
            <p class="cl-alert cl-alert-success" role="status"><?= e($success) ?></p>
        <?php endif; ?>

        <?php if ($products): ?>
            <div class="product-grid">
                <?php foreach ($products as $product): ?>
                    <a
                        href="<?= $inventoryMode
                            ? 'pinfo.php?pti-Id=' . rawurlencode((string)$product['pti-Id']) . '&amp;ptc-Id=' . rawurlencode((string)$categoryId) . ($embedded ? '&amp;embedded=1' : '')
                            : '#edit-product-dialog' ?>"
                        class="product-card"
                        data-product-id="<?= e($product['pti-Id']) ?>"
                        data-product-name="<?= e($product['pti-Name']) ?>"
                        data-product-variant="<?= e($product['pti-Variant'] ?? '') ?>"
                        data-product-price="<?= e($product['pti-Price']) ?>"
                        data-is-external="<?= $product['is_external'] ? '1' : '0' ?>"
                    >
                        <?php $productPhoto = clPhotoUrl($product['pti-Photo'] ?? null); ?>
                        <?php if ($productPhoto !== ''): ?>
                            <img class="product-photo" src="<?= e($productPhoto) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <span class="product-photo" aria-hidden="true"><?= clIcon('box') ?></span>
                        <?php endif; ?>
                        <div class="product-details">
                            <h3><?= e($product['pti-Name']) ?></h3>
                            <?php if ($product['pti-Variant'] !== null && $product['pti-Variant'] !== ''): ?>
                                <p class="product-variant"><?= e($product['pti-Variant']) ?></p>
                            <?php endif; ?>
                            <p class="product-price">₱<?= e(number_format((float)$product['pti-Price'], 2)) ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="cl-card cl-empty product-empty"><strong>No products yet</strong>No products have been added to this category yet.</div>
        <?php endif; ?>
    </main>

    <?php if (!$inventoryMode): ?>
    <dialog class="cl-dialog" id="product-dialog" aria-labelledby="dialog-title">
        <form method="post">
            <input type="hidden" name="action" value="add_product">
            <input type="hidden" name="ptc-Id" value="<?= e($categoryId) ?>">
            <h2 id="dialog-title">Add product</h2>
            <div class="choice-list">
                <label class="choice">
                    <input type="radio" name="product-source" value="bakeshop" required <?= $selectedSource === 'bakeshop' ? 'checked' : '' ?>>
                    From Bakeshop
                </label>
                <label class="choice">
                    <input type="radio" name="product-source" value="external" required <?= $selectedSource === 'external' ? 'checked' : '' ?>>
                    New external product
                </label>
            </div>

            <div class="field-group" id="bakeshop-fields" hidden>
                <div class="cl-field">
                    <label for="rec-Id">Product name</label>
                    <select id="rec-Id" name="rec-Id" disabled>
                        <option value="">Choose a product</option>
                        <?php foreach ($recipes as $recipe): ?>
                            <option value="<?= e($recipe['rec-Id']) ?>" <?= $selectedRecipeId === $recipe['rec-Id'] ? 'selected' : '' ?>>
                                <?= e($recipe['rec-Name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cl-field">
                    <label for="recvar-Id">Product variant</label>
                    <select id="recvar-Id" name="recvar-Id" disabled>
                        <option value="">Choose a variant</option>
                    </select>
                </div>
            </div>
            <div class="field-group" id="external-fields" hidden>
                <div class="cl-field">
                    <label for="product-name">Product name</label>
                    <input id="product-name" name="product-name" type="text" maxlength="50" value="<?= e($externalName) ?>" disabled>
                </div>
                <div class="cl-field">
                    <label for="product-variant">Product variant (optional)</label>
                    <input id="product-variant" name="product-variant" type="text" maxlength="50" value="<?= e($externalVariant) ?>" disabled>
                </div>
            </div>
            <div class="cl-field">
                <label for="price">Set price</label>
                <input id="price" name="price" type="number" min="0" max="99999999.99" step="0.01" value="<?= e($productPrice) ?>" required>
            </div>

            <div class="cl-dialog-actions">
                <button class="cl-btn cl-btn-secondary" id="cancel-product-form" type="button">Cancel</button>
                <button class="cl-btn cl-btn-primary" type="submit">Save</button>
            </div>
        </form>
    </dialog>

    <dialog class="cl-dialog" id="edit-product-dialog" aria-labelledby="edit-dialog-title">
        <form method="post">
            <input type="hidden" name="action" value="edit_product">
            <input type="hidden" name="ptc-Id" value="<?= e($categoryId) ?>">
            <input type="hidden" id="edit-product-id" name="pti-Id" value="<?= e($editProductId) ?>">
            <h2 id="edit-dialog-title">Edit product</h2>
            <div class="cl-field">
                <label for="edit-product-name">Product name</label>
                <input
                    id="edit-product-name"
                    name="product-name"
                    type="text"
                    maxlength="50"
                    value="<?= e($editProductName) ?>"
                    <?= $editIsExternal ? 'required' : 'readonly' ?>
                >
            </div>
            <div class="cl-field">
                <label for="edit-product-variant">Product variant (optional)</label>
                <input
                    id="edit-product-variant"
                    name="product-variant"
                    type="text"
                    maxlength="50"
                    value="<?= e($editProductVariant) ?>"
                    <?= $editIsExternal ? '' : 'readonly' ?>
                >
            </div>
            <div class="cl-field">
                <label for="edit-product-price">Set price</label>
                <input
                    id="edit-product-price"
                    name="price"
                    type="number"
                    min="0"
                    max="99999999.99"
                    step="0.01"
                    value="<?= e($productPrice) ?>"
                    required
                >
            </div>
            <div class="cl-dialog-actions">
                <button class="cl-btn cl-btn-secondary" id="cancel-edit-product" type="button">Cancel</button>
                <button class="cl-btn cl-btn-primary" type="submit">Save</button>
            </div>
        </form>
    </dialog>

    <script>
        const dialog = document.getElementById('product-dialog');
        const editDialog = document.getElementById('edit-product-dialog');
        const bakeshopFields = document.getElementById('bakeshop-fields');
        const externalFields = document.getElementById('external-fields');
        const recipeSelect = document.getElementById('rec-Id');
        const variantSelect = document.getElementById('recvar-Id');
        const externalNameInput = document.getElementById('product-name');
        const externalVariantInput = document.getElementById('product-variant');
        const variants = <?= json_encode($variants, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const selectedVariantId = <?= json_encode($selectedVariantId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        function updateVariants() {
            const recipeId = recipeSelect.value;
            const matchingVariants = variants.filter((variant) => variant['rec-Id'] === recipeId);
            variantSelect.replaceChildren(new Option('Choose a variant', ''));
            matchingVariants.forEach((variant) => {
                variantSelect.add(new Option(variant['recvar-Type'] || 'Variant', variant['recvar-Id']));
            });
            variantSelect.disabled = recipeSelect.disabled || recipeId === '';
            variantSelect.required = matchingVariants.length > 0;
            if (matchingVariants.some((variant) => variant['recvar-Id'] === selectedVariantId)) {
                variantSelect.value = selectedVariantId;
            }
        }

        function updateSourceFields(source) {
            const fromBakeshop = source === 'bakeshop';
            bakeshopFields.hidden = !fromBakeshop;
            externalFields.hidden = fromBakeshop;
            recipeSelect.disabled = !fromBakeshop;
            externalNameInput.disabled = fromBakeshop;
            externalVariantInput.disabled = fromBakeshop;
            externalNameInput.required = !fromBakeshop;
            updateVariants();
        }

        const inventoryMode = <?= json_encode($inventoryMode) ?>;
        if (!inventoryMode) {
            document.getElementById('open-product-form').addEventListener('click', () => dialog.showModal());
            document.getElementById('cancel-product-form').addEventListener('click', () => dialog.close());
            document.getElementById('cancel-edit-product').addEventListener('click', () => editDialog.close());
            document.querySelectorAll('.product-card').forEach((card) => {
                card.addEventListener('click', (event) => {
                    event.preventDefault();
                    document.getElementById('edit-product-id').value = card.dataset.productId;
                    document.getElementById('edit-product-name').value = card.dataset.productName;
                    document.getElementById('edit-product-variant').value = card.dataset.productVariant;
                    document.getElementById('edit-product-price').value = card.dataset.productPrice;
                    const isExternal = card.dataset.isExternal === '1';
                    document.getElementById('edit-product-name').readOnly = !isExternal;
                    document.getElementById('edit-product-variant').readOnly = !isExternal;
                    editDialog.showModal();
                });
            });
            recipeSelect.addEventListener('change', updateVariants);
            document.querySelectorAll('input[name="product-source"]').forEach((choice) => {
                choice.addEventListener('change', () => updateSourceFields(choice.value));
            });

            updateVariants();
            const checkedSource = document.querySelector('input[name="product-source"]:checked');
            if (checkedSource) {
                updateSourceFields(checkedSource.value);
            }
        }
        <?php if ($error !== ''): ?>
        <?php if ($editingProduct): ?>
        editDialog.showModal();
        <?php else: ?>
        dialog.showModal();
        <?php endif; ?>
        <?php endif; ?>
    </script>
    <?php endif; ?>
</body>
</html>