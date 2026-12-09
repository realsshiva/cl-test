<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function toBaseQuantity(float $quantity, string $unit): float
{
    return $quantity * unitFactor($unit);
}

function unitFactor(string $unit): float
{
    $units = [
        'mg' => 0.001, 'g' => 1.0, 'kg' => 1000.0, 'lb' => 453.592, 'oz' => 28.3495,
        'ml' => 1.0, 'l' => 1000.0, 'cup' => 240.0, 'tbsp' => 15.0, 'tsp' => 5.0,
        'fl oz' => 29.5735, 'pcs' => 1.0,
    ];
    return $units[strtolower(trim($unit))] ?? 1.0;
}

function unitFamily(string $unit): string
{
    $unit = strtolower(trim($unit));
    if (in_array($unit, ['mg', 'g', 'kg', 'lb', 'oz'], true)) {
        return 'weight';
    }
    if (in_array($unit, ['ml', 'l', 'cup', 'tbsp', 'tsp', 'fl oz'], true)) {
        return 'volume';
    }
    return $unit === 'pcs' ? 'count' : 'other:' . $unit;
}

function formatQuantity(float $quantity, string $unit): string
{
    $value = round($quantity, 2);
    return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . ' ' . $unit;
}

function fromBaseQuantity(float $quantity, string $unit): float
{
    return $quantity / unitFactor($unit);
}

$categoryId = trim($_GET['reccat-Id'] ?? '');
$recipeId = trim($_GET['rec-Id'] ?? '');
$variantId = trim($_GET['recvar-Id'] ?? '');
$batchQuantity = filter_var($_GET['batch-quantity'] ?? '', FILTER_VALIDATE_INT);
$batchQuantity = $batchQuantity !== false && $batchQuantity > 0 ? $batchQuantity : 0;
$isLoaded = ($_GET['action'] ?? '') === 'load';
$error = '';

$categories = [];
$result = $conn->query('SELECT `reccat-Id`, `reccat-Name` FROM `m2-recipe_category` ORDER BY `reccat-Name`');
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $categories[] = $row;
    }
}

$recipes = [];
$result = $conn->query('SELECT `rec-Id`, `rec-Name`, `reccat-Id`, `rec-PhotoPath` FROM `m22-recipe_master` ORDER BY `rec-Name`');
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $recipes[] = $row;
    }
}

$variants = [];
$result = $conn->query('SELECT `recvar-Id`, `rec-Id`, `recvar-Type` FROM `m222-recipe_variant3` ORDER BY `recvar-Type`, `recvar-Id`');
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $variants[] = $row;
    }
}

$categoryName = '';
$recipeName = '';
$variantName = '';
foreach ($categories as $category) {
    if ($category['reccat-Id'] === $categoryId) {
        $categoryName = $category['reccat-Name'];
        break;
    }
}
foreach ($recipes as $recipe) {
    if ($recipe['rec-Id'] === $recipeId) {
        $recipeName = $recipe['rec-Name'];
        break;
    }
}
foreach ($variants as $variant) {
    if ($variant['recvar-Id'] === $variantId) {
        $variantName = $variant['recvar-Type'];
        break;
    }
}

$ingredients = [];
if ($isLoaded) {
    if ($categoryId === '' || $recipeId === '' || $variantId === '' || $batchQuantity <= 0) {
        $error = 'Choose a category, product, variant, and enter a batch quantity greater than zero.';
    } else {
        $query = $conn->prepare(
            'SELECT ri.`recing-QtyNeed`, ri.`recing-UnitType`, ri.`ingmaster-Id`, im.`ingmaster-Name`, im.`ingmaster-UnitType`
             FROM `m2222-recipe_ingredient` ri
             JOIN `m11-ingredient_master` im ON im.`ingmaster-Id` = ri.`ingmaster-Id`
             WHERE ri.`recvar-Id` = ? ORDER BY ri.`recing-Id`'
        );
        $query->bind_param('s', $variantId);
        $query->execute();
        $result = $query->get_result();
        while ($row = $result->fetch_assoc()) {
            $stock = $conn->prepare(
                'SELECT `ing-StockQty`, `ing-UnitType`
                 FROM `m111-ingredient_item`
                 WHERE `ingmaster-Id` = ? AND `ing-StockQty` > 0 AND `ing-ExpiryDate` > CURDATE()'
            );
            $stock->bind_param('s', $row['ingmaster-Id']);
            $stock->execute();
            $stock->bind_result($stockQuantity, $stockUnit);
            $currentStock = 0.0;
            while ($stock->fetch()) {
                if (unitFamily((string)$stockUnit) === unitFamily((string)$row['ingmaster-UnitType'])) {
                    $currentStock += toBaseQuantity((float)$stockQuantity, (string)$stockUnit);
                }
            }
            $stock->close();

            $ingredients[] = [
                'name' => $row['ingmaster-Name'],
                'required' => (float)$row['recing-QtyNeed'] * $batchQuantity,
                'requiredUnit' => $row['recing-UnitType'],
                'stock' => fromBaseQuantity($currentStock, $row['ingmaster-UnitType']),
                'stockUnit' => $row['ingmaster-UnitType'],
            ];
        }
        $query->close();
        if (count($ingredients) === 0) {
            $error = 'The selected recipe variant has no ingredients.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Production Form · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .cl-main { max-width: 1100px; }
        .cl-table .cl-num { text-align: right; }
        .selection-section { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 24px; }
        .selection-image { display: grid; place-items: center; min-height: 260px; border-radius: var(--cl-radius); background: linear-gradient(135deg, var(--cl-accent-soft), var(--cl-surface-2)); color: var(--cl-accent); }
        .selection-image { overflow: hidden; }
        .selection-image .cl-icon { width: 40px; height: 40px; opacity: .5; }
        .selection-image img { display: block; width: 100%; height: 100%; object-fit: cover; }
        .selection-content { min-width: 0; }
        .selection-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 16px; }
        .selection-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px; }
        .selection-actions form { margin: 0; }
        #production-notice:empty { display: none; }
        #production-notice .cl-alert { margin-bottom: 18px; }
        .recipe-section { margin-top: 24px; }
        .preview-hint { display: none; }
        .cl-table-wrap:has(#ingredient-preview:empty) .preview-hint { display: block; padding: 32px 16px; }
        @media (max-width: 700px) {
            .selection-section { grid-template-columns: 1fr; }
            .selection-image { min-height: 140px; }
            .selection-fields { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <p class="cl-eyebrow">Operations</p>
                <h1 class="cl-title">Production selection</h1>
                <p class="cl-subtitle">Pick a product and batch size to see the ingredients it needs.</p>
            </div>
            <nav class="cl-tabs" aria-label="Production pages">
                <a href="prodform.php" aria-current="page">Production form</a>
                <a href="prodqueue.php">Production queue</a>
            </nav>
        </header>
        <div id="production-notice" aria-live="polite"><?php if ($error !== ''): ?><div class="cl-alert cl-alert-warning"><?php echo e($error); ?></div><?php endif; ?></div>

        <section class="cl-card selection-section" aria-label="Production selection">
            <?php
            // The chosen product's photo (the recipe's photo), changed by the script below.
            $selectedPhoto = '';
            foreach ($recipes as $recipe) {
                if ($recipe['rec-Id'] === $recipeId) {
                    $selectedPhoto = invtestRecipePhotoUrl($recipe['rec-PhotoPath'] ?? null);
                }
            }
            ?>
            <div class="selection-image" id="selection-image" aria-hidden="true"><img src="<?php echo e($selectedPhoto); ?>" alt=""<?php echo $selectedPhoto === '' ? ' hidden' : ''; ?>><span<?php echo $selectedPhoto !== '' ? ' hidden' : ''; ?>><?= clIcon('whisk') ?></span></div>
            <div class="selection-content">
                <form id="selection-form" method="get" action="prodform.php">
                    <input type="hidden" name="action" value="load">
                    <div class="selection-fields">
                        <div class="cl-field field">
                            <label for="category">Category</label>
                            <select id="category" name="reccat-Id" required>
                                <option value="">Select category</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo e($category['reccat-Id']); ?>" <?php echo $categoryId === $category['reccat-Id'] ? 'selected' : ''; ?>><?php echo e($category['reccat-Name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cl-field field">
                            <label for="recipe">Product name</label>
                            <select id="recipe" name="rec-Id" required>
                                <option value="">Select product</option>
                                <?php foreach ($recipes as $recipe): ?>
                                    <option value="<?php echo e($recipe['rec-Id']); ?>" data-category="<?php echo e($recipe['reccat-Id']); ?>" data-photo="<?php echo e(invtestRecipePhotoUrl($recipe['rec-PhotoPath'] ?? null)); ?>" <?php echo $recipeId === $recipe['rec-Id'] ? 'selected' : ''; ?>><?php echo e($recipe['rec-Name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cl-field field">
                            <label for="variant">Variant</label>
                            <select id="variant" name="recvar-Id" required>
                                <option value="">Select variant</option>
                                <?php foreach ($variants as $variant): ?>
                                    <option value="<?php echo e($variant['recvar-Id']); ?>" data-recipe="<?php echo e($variant['rec-Id']); ?>" <?php echo $variantId === $variant['recvar-Id'] ? 'selected' : ''; ?>><?php echo e($variant['recvar-Type']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cl-field field">
                            <label for="batch-quantity">Batch quantity</label>
                            <input id="batch-quantity" name="batch-quantity" type="number" min="1" step="1" value="<?php echo $batchQuantity > 0 ? e($batchQuantity) : ''; ?>" required>
                        </div>
                    </div>
                </form>
                <div class="selection-actions">
                    <form id="confirm-form" method="post" action="prodqueue.php">
                        <input type="hidden" name="action" value="confirm_production">
                        <input type="hidden" name="reccat-Id" value="<?php echo e($categoryId); ?>">
                        <input type="hidden" name="rec-Id" value="<?php echo e($recipeId); ?>">
                        <input type="hidden" name="recvar-Id" value="<?php echo e($variantId); ?>">
                        <input type="hidden" name="batch-quantity" value="<?php echo e($batchQuantity); ?>">
                        <button class="cl-btn cl-btn-primary" id="confirm-production" type="submit" <?php echo $isLoaded && $error === '' ? '' : 'disabled'; ?>>Confirm</button>
                    </form>
                    <a class="cl-btn cl-btn-secondary" href="prodform.php">Clear</a>
                </div>
            </div>
        </section>

        <section class="cl-card cl-card-flush recipe-section" aria-labelledby="ingredients-heading">
            <div class="cl-card-header">
                <h2 class="cl-card-title" id="ingredients-heading">Ingredients needed</h2>
            </div>
            <div class="cl-table-wrap">
                <table class="cl-table">
                    <thead><tr><th>Ingredients needed</th><th class="cl-num">Batch quantity</th><th class="cl-num">Current stock</th></tr></thead>
                    <tbody id="ingredient-preview"><?php if ($isLoaded && $error === ''): ?><?php foreach ($ingredients as $ingredient): ?>
                        <tr>
                            <td class="cl-strong"><?php echo e($ingredient['name']); ?></td>
                            <td class="cl-num"><?php echo e(formatQuantity($ingredient['required'], $ingredient['requiredUnit'])); ?></td>
                            <td class="cl-num"><?php echo e(formatQuantity($ingredient['stock'], $ingredient['stockUnit'])); ?></td>
                        </tr>
                    <?php endforeach; ?><?php endif; ?></tbody>
                </table>
                <p class="cl-empty preview-hint"><strong>No ingredients to show</strong>Choose a category, product, variant and batch quantity to load them.</p>
            </div>
        </section>
    </main>
    <script>
        const category = document.getElementById('category');
        const recipe = document.getElementById('recipe');
        const variant = document.getElementById('variant');
        const batchQuantity = document.getElementById('batch-quantity');
        const selectionForm = document.getElementById('selection-form');
        const confirmButton = document.getElementById('confirm-production');
        const ingredientPreview = document.getElementById('ingredient-preview');
        const noticeArea = document.getElementById('production-notice');
        const confirmForm = document.getElementById('confirm-form');
        let pendingRequest = null;
        let inputTimer = null;

        function filterOptions(select, attribute, value) {
            Array.from(select.options).forEach((option, index) => {
                option.hidden = index > 0 && option.dataset[attribute] !== value;
            });
            if (select.selectedOptions[0] && select.selectedOptions[0].hidden) select.value = '';
        }

        // When a product has exactly one variant, pick it so the ingredients load straight away.
        function selectOnlyVariant() {
            if (variant.value) return;
            const visible = Array.from(variant.options).filter((option, index) => index > 0 && !option.hidden);
            if (visible.length === 1) variant.value = visible[0].value;
        }

        function clearResults() {
            confirmButton.disabled = true;
            ingredientPreview.replaceChildren();
            noticeArea.replaceChildren();
        }

        // Loads the ingredients for the current selection in place (same page, same server logic),
        // so the form keeps focus. Falls back to a normal submit if the request fails.
        function reloadWhenComplete() {
            clearResults();
            if (!(category.value && recipe.value && variant.value)) return;
            if (!batchQuantity.value) batchQuantity.value = '1';
            if (!selectionForm.checkValidity()) return;

            const url = 'prodform.php?' + new URLSearchParams(new FormData(selectionForm)).toString();
            if (pendingRequest) pendingRequest.abort();
            pendingRequest = new AbortController();

            fetch(url, { signal: pendingRequest.signal, credentials: 'same-origin' })
                .then((response) => {
                    if (!response.ok || response.redirected) throw new Error('Request failed');
                    return response.text();
                })
                .then((html) => {
                    const page = new DOMParser().parseFromString(html, 'text/html');
                    const newPreview = page.getElementById('ingredient-preview');
                    const newNotice = page.getElementById('production-notice');
                    const newConfirmForm = page.getElementById('confirm-form');
                    if (!newPreview || !newNotice || !newConfirmForm) throw new Error('Unexpected response');

                    ingredientPreview.replaceChildren(...Array.from(newPreview.childNodes));
                    noticeArea.replaceChildren(...Array.from(newNotice.childNodes));
                    newConfirmForm.querySelectorAll('input[type="hidden"]').forEach((input) => {
                        const target = confirmForm.querySelector('input[name="' + input.name + '"]');
                        if (target) target.value = input.value;
                    });
                    confirmButton.disabled = page.getElementById('confirm-production').disabled;
                    history.replaceState(null, '', url);
                })
                .catch((error) => {
                    if (error.name !== 'AbortError') selectionForm.submit();
                });
        }

        category.addEventListener('change', () => {
            filterOptions(recipe, 'category', category.value);
            filterOptions(variant, 'recipe', recipe.value);
            selectOnlyVariant();
            reloadWhenComplete();
        });
        // The picture beside the form follows the chosen product.
        const selectionImage = document.getElementById('selection-image');
        function showRecipePhoto() {
            const photo = recipe.selectedOptions[0]?.dataset.photo || '';
            const img = selectionImage.querySelector('img');
            if (photo) img.src = photo;
            img.hidden = !photo;
            selectionImage.querySelector('span').hidden = !!photo;
        }
        category.addEventListener('change', showRecipePhoto);
        recipe.addEventListener('change', () => {
            showRecipePhoto();
            filterOptions(variant, 'recipe', recipe.value);
            selectOnlyVariant();
            reloadWhenComplete();
        });
        variant.addEventListener('change', reloadWhenComplete);
        batchQuantity.addEventListener('input', () => {
            clearResults();
            clearTimeout(inputTimer);
            if (batchQuantity.value) inputTimer = setTimeout(reloadWhenComplete, 350);
        });
        batchQuantity.addEventListener('change', () => {
            clearTimeout(inputTimer);
            reloadWhenComplete();
        });
        filterOptions(recipe, 'category', category.value);
        filterOptions(variant, 'recipe', recipe.value);
    </script>
</body>
</html>