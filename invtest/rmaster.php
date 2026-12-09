<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/history_log.php';

$recipeId = trim($_GET['rec-Id'] ?? $_POST['rec-Id'] ?? '');
$canManageInventory = invtestCanManageInventory();
$selectedVariantId = trim($_GET['recvar-Id'] ?? $_POST['recvar-Id'] ?? '');
$error = '';
$unitGroups = [
    'Weight' => ['g', 'kg', 'mg', 'lb', 'oz'],
    'Volume' => ['ml', 'L', 'cup', 'tbsp', 'tsp', 'fl oz'],
    'Count' => ['pcs'],
];
$allowedUnits = array_merge(...array_values($unitGroups));

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectToRecipe(string $recipeId, string $variantId = ''): void
{
    $url = '/cl-test/invtest/rmaster.php?rec-Id=' . rawurlencode($recipeId);
    if ($variantId !== '') {
        $url .= '&recvar-Id=' . rawurlencode($variantId);
    }
    header('Location: ' . $url);
    exit;
}

function ingredientIdByName(mysqli $conn, string $name): string
{
    $query = $conn->prepare('SELECT `ingmaster-Id` FROM `m11-ingredient_master` WHERE LOWER(`ingmaster-Name`) = LOWER(?) LIMIT 1');
    $query->bind_param('s', $name);
    $query->execute();
    $query->bind_result($ingredientId);
    $found = $query->fetch() ? (string)$ingredientId : '';
    $query->close();
    return $found;
}

function convertToBaseUnit(float $quantity, string $unit): ?float
{
    $unit = strtolower(trim($unit)) === 'ml' ? 'ml' : trim($unit);
    $factors = [
        'g' => 1.0, 'kg' => 1000.0, 'mg' => 0.001, 'lb' => 453.592, 'oz' => 28.3495,
        'ml' => 1.0, 'L' => 1000.0, 'cup' => 240.0, 'tbsp' => 15.0, 'tsp' => 5.0, 'fl oz' => 29.5735,
        'pcs' => 1.0,
    ];
    return array_key_exists($unit, $factors) ? $quantity * $factors[$unit] : null;
}

function unitFamily(string $unit): ?string
{
    $unit = strtolower(trim($unit)) === 'ml' ? 'ml' : trim($unit);
    if (in_array($unit, ['g', 'kg', 'mg', 'lb', 'oz'], true)) {
        return 'weight';
    }
    if (in_array($unit, ['ml', 'L', 'cup', 'tbsp', 'tsp', 'fl oz'], true)) {
        return 'volume';
    }
    return $unit === 'pcs' ? 'count' : null;
}

function renderUnitOptions(array $unitGroups, string $selected = ''): void
{
    foreach ($unitGroups as $group => $units) {
        echo '<optgroup label="' . e($group) . '">';
        foreach ($units as $unit) {
            $isSelected = $unit === $selected ? ' selected' : '';
            echo '<option value="' . e($unit) . '"' . $isSelected . '>' . e($unit) . '</option>';
        }
        echo '</optgroup>';
    }
}

function fifoCostPerRecipe(mysqli $conn, string $ingredientId, float $recipeQuantity, string $recipeUnit): ?float
{
    $recipeBaseQuantity = convertToBaseUnit($recipeQuantity, $recipeUnit);
    $recipeFamily = unitFamily($recipeUnit);
    if ($recipeBaseQuantity === null || $recipeBaseQuantity <= 0 || $recipeFamily === null) {
        return null;
    }

    $stock = $conn->prepare(
        'SELECT `ing-OriginalQty`, `ing-StockQty`, `ing-Price`, `ing-UnitType`
         FROM `m111-ingredient_item`
         WHERE `ingmaster-Id` = ? AND `ing-StockQty` > 0 AND `Ing-ExpiryDate` > CURDATE()
         ORDER BY `Ing-ExpiryDate` ASC, `ing-Id` ASC'
    );
    $stock->bind_param('s', $ingredientId);
    $stock->execute();
    $stock->bind_result($originalQuantity, $stockQuantity, $price, $stockUnit);
    $remainingQuantity = $recipeBaseQuantity;
    $totalCost = 0.0;
    while ($stock->fetch()) {
        if (unitFamily((string)$stockUnit) !== $recipeFamily) {
            continue;
        }

        $originalBaseQuantity = convertToBaseUnit((float)$originalQuantity, (string)$stockUnit);
        $availableBaseQuantity = convertToBaseUnit((float)$stockQuantity, (string)$stockUnit);
        if ($originalBaseQuantity === null || $originalBaseQuantity <= 0 || $availableBaseQuantity === null) {
            continue;
        }

        $usedQuantity = min($remainingQuantity, $availableBaseQuantity);
        $totalCost += $usedQuantity * ((float)$price / $originalBaseQuantity);
        $remainingQuantity -= $usedQuantity;
        if ($remainingQuantity <= 0.000001) {
            break;
        }
    }
    $stock->close();
    return $remainingQuantity <= 0.000001 ? $totalCost : null;
}

function refreshVariantCost(mysqli $conn, string $variantId, bool $persist = true): ?float
{
    $ingredients = $conn->prepare('SELECT `ingmaster-Id`, `recing-QtyNeed`, `recing-UnitType` FROM `m2222-recipe_ingredient` WHERE `recvar-Id` = ?');
    $ingredients->bind_param('s', $variantId);
    $ingredients->execute();
    $result = $ingredients->get_result();
    $total = 0.0;
    $hasIngredients = false;
    $complete = true;
    while ($row = $result->fetch_assoc()) {
        $hasIngredients = true;
        $lineCost = fifoCostPerRecipe($conn, $row['ingmaster-Id'], (float)$row['recing-QtyNeed'], $row['recing-UnitType']);
        if ($lineCost === null) {
            $complete = false;
            break;
        }
        $total += $lineCost;
    }
    $ingredients->close();

    $recipeCost = $hasIngredients && $complete ? $total : null;
    if ($persist) {
        if ($recipeCost === null) {
            $update = $conn->prepare('UPDATE `m222-recipe_variant3` SET `recvar-RecCost` = NULL WHERE `recvar-Id` = ?');
            $update->bind_param('s', $variantId);
        } else {
            $update = $conn->prepare('UPDATE `m222-recipe_variant3` SET `recvar-RecCost` = ? WHERE `recvar-Id` = ?');
            $update->bind_param('ds', $recipeCost, $variantId);
        }
        $update->execute();
        $update->close();
    }

    return $recipeCost;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    invtestRequireStaff();
    $action = $_POST['action'] ?? '';

    // A new photo for the recipe (owners and admins). Saved in assets/img/recipes/ as
    // "<rec-Id>-<time>.<ext>"; the recipe's previous uploaded photo is removed.
    if ($action === 'upload_photo' && $recipeId !== '') {
        $token = $_POST['csrf_token'] ?? '';
        $upload = $_FILES['photo'] ?? null;
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$canManageInventory) {
            $error = 'Only owners and admins can change recipe photos.';
        } elseif (!is_string($token) || !hash_equals(invtestCsrfToken(), $token)) {
            $error = 'This form expired. Reload the page and try again.';
        } elseif (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$upload['tmp_name'])) {
            $error = 'Choose a photo to upload (JPG, PNG or WebP, up to 3 MB).';
        } elseif ((int)$upload['size'] > 3 * 1024 * 1024) {
            $error = 'The photo is larger than 3 MB.';
        } else {
            $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file((string)$upload['tmp_name']);
            $size = @getimagesize((string)$upload['tmp_name']);
            if (!isset($types[$mime]) || $size === false || ($size['mime'] ?? '') !== $mime || $size[0] < 1 || $size[1] < 1 || $size[0] > 8000 || $size[1] > 8000) {
                $error = 'The photo must be a JPG, PNG or WebP picture.';
            } else {
                $query = $conn->prepare('SELECT `rec-PhotoPath` FROM `m22-recipe_master` WHERE `rec-Id` = ? LIMIT 1');
                $query->bind_param('s', $recipeId);
                $query->execute();
                $found = $query->get_result()->fetch_row();
                $query->close();
                if ($found === null) {
                    $error = 'Invalid recipe selected.';
                } else {
                    $safeId = preg_replace('/[^A-Za-z0-9_-]/', '', $recipeId);
                    $relative = 'assets/img/recipes/' . $safeId . '-' . time() . '.' . $types[$mime];
                    $folder = dirname(__DIR__) . '/assets/img/recipes';
                    if (!is_dir($folder)) {
                        mkdir($folder, 0775, true);
                    }
                    if (!move_uploaded_file((string)$upload['tmp_name'], dirname(__DIR__) . '/' . $relative)) {
                        $error = 'The photo could not be saved.';
                    } else {
                        $update = $conn->prepare('UPDATE `m22-recipe_master` SET `rec-PhotoPath` = ? WHERE `rec-Id` = ?');
                        $update->bind_param('ss', $relative, $recipeId);
                        $update->execute();
                        $update->close();
                        // Remove the photo it replaces when that was an earlier upload of this recipe.
                        $old = (string)($found[0] ?? '');
                        if (preg_match('#^assets/img/recipes/' . preg_quote($safeId, '#') . '-\d+\.(jpg|png|webp)$#', $old) && is_file(dirname(__DIR__) . '/' . $old)) {
                            unlink(dirname(__DIR__) . '/' . $old);
                        }
                        redirectToRecipe($recipeId, $selectedVariantId);
                    }
                }
            }
        }
    }

    if ($action === 'add_variant' && $recipeId !== '') {
        $variantId = trim($_POST['recvar-Id'] ?? '');
        $servings = (int)($_POST['recvar-SvgPerBatch'] ?? 0);
        $type = trim($_POST['recvar-Type'] ?? '');
        $names = $_POST['ingredient-name'] ?? [];
        $quantities = $_POST['recing-QtyNeed'] ?? [];
        $units = $_POST['recing-UnitType'] ?? [];
        $rows = [];

        foreach ($names as $index => $name) {
            $name = trim((string)$name);
            $quantity = (float)($quantities[$index] ?? 0);
            $unit = trim((string)($units[$index] ?? ''));
            if ($name !== '' || $quantity > 0) {
                $ingredientId = ingredientIdByName($conn, $name);
                if ($ingredientId === '') {
                    $error = 'Ingredient "' . $name . '" does not exist in the ingredient master.';
                    break;
                }
                if ($quantity <= 0 || !in_array($unit, $allowedUnits, true)) {
                    $error = 'Every ingredient row must have a valid quantity and unit.';
                    break;
                }
                $rows[] = ['id' => $ingredientId, 'quantity' => $quantity, 'unit' => $unit];
            }
        }

        // Only trigger this generic error if an error hasn't already been set
        if ($error === '' && ($variantId === '' || strlen($variantId) > 15 || $servings <= 0 || $type === '' || count($rows) === 0)) {
            $error = 'Enter a unique Recipe Variant ID, servings, type, and at least one ingredient.';
        }

        if ($error === '') {
            $exists = $conn->prepare('SELECT 1 FROM `m222-recipe_variant3` WHERE `recvar-Id` = ? LIMIT 1');
            $exists->bind_param('s', $variantId);
            $exists->execute();
            if ($exists->get_result()->num_rows > 0) {
                $error = 'That Recipe ID already belongs to a variant.';
            }
            $exists->close();
        }

        if ($error === '') {
            $conn->begin_transaction();
            try {
                $insertVariant = $conn->prepare(
                    'INSERT INTO `m222-recipe_variant3` (`recvar-Id`, `rec-Id`, `recvar-Type`, `recvar-SvgPerBatch`, `recvar-RecCost`) VALUES (?, ?, ?, ?, 0)'
                );
                $insertVariant->bind_param('sssi', $variantId, $recipeId, $type, $servings);
                $insertVariant->execute();
                $insertVariant->close();

                $insertIngredient = $conn->prepare('INSERT INTO `m2222-recipe_ingredient` (`recvar-Id`, `ingmaster-Id`, `recing-QtyNeed`, `recing-UnitType`) VALUES (?, ?, ?, ?)');
                foreach ($rows as $row) {
                    $insertIngredient->bind_param('ssds', $variantId, $row['id'], $row['quantity'], $row['unit']);
                    $insertIngredient->execute();
                    recordHistory($conn, null, (int)$conn->insert_id, null, null, 'Added Recipe Ingredient', 'Recipe Ingredient Table');
                }
                $insertIngredient->close();
                refreshVariantCost($conn, $variantId);
                $conn->commit();
                redirectToRecipe($recipeId, $variantId);
            } catch (Throwable $exception) {
                $conn->rollback();
                $error = 'The variant could not be saved. Check the database constraints.';
            }
        }
    }

    if ($action === 'save_ingredient' || $action === 'delete_ingredient') {
        $variantId = trim($_POST['recvar-Id'] ?? '');
        $ingredientRowId = (int)($_POST['recing-Id'] ?? 0);
        if ($action === 'delete_ingredient') {
            $delete = $conn->prepare('DELETE FROM `m2222-recipe_ingredient` WHERE `recing-Id` = ? AND `recvar-Id` = ?');
            $delete->bind_param('is', $ingredientRowId, $variantId);
            $delete->execute();
            $delete->close();
        } else {
            $name = trim($_POST['ingredient-name'] ?? '');
            $quantity = (float)($_POST['recing-QtyNeed'] ?? 0);
            $unit = trim($_POST['recing-UnitType'] ?? '');
            $ingredientId = ingredientIdByName($conn, $name);
            if ($ingredientId === '' || $quantity <= 0 || !in_array($unit, $allowedUnits, true) || $variantId === '') {
                $error = 'Choose an existing ingredient and enter a valid quantity and unit.';
            } elseif ($ingredientRowId <= 0) {
                $insert = $conn->prepare('INSERT INTO `m2222-recipe_ingredient` (`recvar-Id`, `ingmaster-Id`, `recing-QtyNeed`, `recing-UnitType`) VALUES (?, ?, ?, ?)');
                $insert->bind_param('ssds', $variantId, $ingredientId, $quantity, $unit);
                $insert->execute();
                recordHistory($conn, null, (int)$conn->insert_id, null, null, 'Added Recipe Ingredient', 'Recipe Ingredient Table');
                $insert->close();
            } else {
                $update = $conn->prepare('UPDATE `m2222-recipe_ingredient` SET `ingmaster-Id` = ?, `recing-QtyNeed` = ?, `recing-UnitType` = ? WHERE `recing-Id` = ? AND `recvar-Id` = ?');
                $update->bind_param('sdsis', $ingredientId, $quantity, $unit, $ingredientRowId, $variantId);
                $update->execute();
                $edited = $update->affected_rows > 0;
                if (!$edited) {
                    $check = $conn->prepare('SELECT 1 FROM `m2222-recipe_ingredient` WHERE `recing-Id` = ? AND `recvar-Id` = ? LIMIT 1');
                    $check->bind_param('is', $ingredientRowId, $variantId);
                    $check->execute();
                    $edited = $check->get_result()->num_rows > 0;
                    $check->close();
                }
                if ($edited) {
                    recordHistory($conn, null, $ingredientRowId, null, null, 'Edited Recipe Ingredient', 'Recipe Ingredient Table');
                }
                $update->close();
            }
        }
        if ($error === '') {
            refreshVariantCost($conn, $variantId);
            redirectToRecipe($recipeId, $variantId);
        }
    }
}

$recipe = null;
if ($recipeId !== '') {
    $query = $conn->prepare('SELECT `rec-Name`, `rec-PhotoPath`, `reccat-Id` FROM `m22-recipe_master` WHERE `rec-Id` = ? LIMIT 1');
    $query->bind_param('s', $recipeId);
    $query->execute();
    $recipe = $query->get_result()->fetch_assoc();
    $query->close();
}

// Category name for the breadcrumb trail.
$recipeCategoryName = '';
if ($recipe && ($recipe['reccat-Id'] ?? '') !== '') {
    $query = $conn->prepare('SELECT `reccat-Name` FROM `m2-recipe_category` WHERE `reccat-Id` = ? LIMIT 1');
    $query->bind_param('s', $recipe['reccat-Id']);
    $query->execute();
    $recipeCategoryName = (string) ($query->get_result()->fetch_column() ?? '');
    $query->close();
}

$variants = [];
if ($recipe) {
    $query = $conn->prepare('SELECT `recvar-Id`, `recvar-Type`, `recvar-SvgPerBatch`, `recvar-RecCost` FROM `m222-recipe_variant3` WHERE `rec-Id` = ? ORDER BY `recvar-Type`, `recvar-Id`');
    $query->bind_param('s', $recipeId);
    $query->execute();
    $result = $query->get_result();
    while ($row = $result->fetch_assoc()) {
        $variants[] = $row;
    }
    $query->close();
}

$selectedVariant = null;
foreach ($variants as $variant) {
    if ($variant['recvar-Id'] === $selectedVariantId) {
        $selectedVariant = $variant;
        break;
    }
}

if ($selectedVariant === null && count($variants) > 0) {
    $selectedVariant = $variants[0];
    $selectedVariantId = $selectedVariant['recvar-Id'];
}

$ingredients = [];
if ($selectedVariant) {
    $selectedVariant['recvar-RecCost'] = refreshVariantCost($conn, $selectedVariantId, $canManageInventory);

    $query = $conn->prepare(
        'SELECT ri.`recing-Id`, ri.`recing-QtyNeed`, ri.`recing-UnitType` AS `recing-UnitType`, ri.`ingmaster-Id`, im.`ingmaster-Name`
         FROM `m2222-recipe_ingredient` ri
         JOIN `m11-ingredient_master` im ON im.`ingmaster-Id` = ri.`ingmaster-Id`
         WHERE ri.`recvar-Id` = ? ORDER BY ri.`recing-Id`'
    );
    $query->bind_param('s', $selectedVariantId);
    $query->execute();
    $result = $query->get_result();
    while ($row = $result->fetch_assoc()) {
        $lineCost = fifoCostPerRecipe($conn, $row['ingmaster-Id'], (float)$row['recing-QtyNeed'], $row['recing-UnitType']);
        $row['cost_per_recipe'] = $lineCost;
        $row['cost_per_unit'] = $lineCost === null || (float)$row['recing-QtyNeed'] <= 0
            ? null
            : $lineCost / (float)$row['recing-QtyNeed'];
        $ingredients[] = $row;
    }
    $query->close();
}

$options = [];
$result = $conn->query('SELECT `ingmaster-Name` FROM `m11-ingredient_master` ORDER BY `ingmaster-Name`');
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $options[] = $row['ingmaster-Name'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($recipe['rec-Name'] ?? 'Recipe detail'); ?> · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .cl-table .cl-num { text-align: right; }
        .recipe-head { display: flex; align-items: center; gap: 18px; min-width: 0; }
        .recipe-photo { display: grid; flex: 0 0 128px; place-items: center; width: 128px; height: 96px; overflow: hidden; border-radius: var(--cl-radius); background: var(--cl-accent-soft); color: var(--cl-accent); }
        .recipe-photo img { display: block; width: 100%; height: 100%; object-fit: cover; }
        .recipe-photo .cl-icon { width: 30px; height: 30px; opacity: .6; }
        .photo-hint { margin: 0 0 4px; color: var(--cl-muted); font-size: .88rem; }
        @media (max-width: 640px) { .recipe-photo { flex-basis: 88px; width: 88px; height: 66px; } }
        .recipe-figures { margin-bottom: 16px; }
        .recipe-figures .cl-kpi-value { font-size: 1.5rem; }
        .recipe-figures .cl-kpi-value .cl-tag { font-size: .9rem; padding: 5px 12px; letter-spacing: 0; }
        .variant-toolbar { align-items: center; }
        .variant-selector { display: flex; align-items: center; gap: 10px; margin: 0; }
        .variant-selector label { margin: 0; white-space: nowrap; }
        .variant-selector select { width: auto; min-width: 200px; }
        .row-actions { display: flex; flex-wrap: wrap; gap: 6px; }
        .inline-form { display: inline; margin: 0; }
        .dialog-title { margin: 0 0 16px; }
        #variantModal { width: min(760px, calc(100% - 32px)); }
        .variant-fields { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 14px; }
        .variant-ingredients { margin-top: 4px; border: 1px solid var(--cl-border); border-radius: var(--cl-radius); }
        .variant-ingredients th, .variant-ingredients td { padding: 8px 10px; }
        .variant-ingredients input, .variant-ingredients select { width: 100%; }
        .variant-ingredients td:last-child { width: 1%; }
        .add-row-line { margin: 10px 0 0; }
        @media (max-width: 640px) {
            .variant-fields { grid-template-columns: minmax(0, 1fr); }
        }
    </style>
</head>
<body>
<?php include 'nav.php'; ?>
<main class="cl-main">
    <?php $photoUrl = $recipe ? invtestRecipePhotoUrl($recipe['rec-PhotoPath'] ?? null) : ''; ?>
    <header class="cl-page-header">
        <div class="recipe-head">
            <?php if ($recipe): ?>
                <span class="recipe-photo"><?php if ($photoUrl !== ''): ?><img src="<?php echo e($photoUrl); ?>" alt="<?php echo e($recipe['rec-Name']); ?>"><?php else: ?><?= clIcon('whisk') ?><?php endif; ?></span>
            <?php endif; ?>
            <div>
            <?= clCrumbs(array_values(array_filter([
                ['Recipes', '/cl-test/invtest/rcategory.php'],
                $recipe ? [$recipeCategoryName ?: (string) $recipe['reccat-Id'], '/cl-test/invtest/ritem.php?reccat-Id=' . rawurlencode((string) $recipe['reccat-Id'])] : null,
                [$recipe['rec-Name'] ?? 'Recipe not found'],
            ]))) ?>
            <h1 class="cl-title"><?php echo e($recipe['rec-Name'] ?? 'Recipe not found'); ?></h1>
            <p class="cl-subtitle">Variants, ingredients and the FIFO cost of one batch.</p>
            </div>
        </div>
        <?php if ($recipe): ?>
            <div class="cl-page-actions">
                <button class="cl-btn cl-btn-secondary" id="openPhotoModal" type="button" <?php echo $canManageInventory ? '' : 'disabled title="Only owners and admins can manage recipes."'; ?>><?php echo $photoUrl !== '' ? 'Change photo' : 'Add photo'; ?></button>
            </div>
        <?php endif; ?>
    </header>

    <?php if ($error !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
    <?php if (!$recipe): ?>
        <p class="cl-alert cl-alert-danger">Invalid recipe selected. Open this page from a recipe in ritem.php.</p>
    <?php else: ?>
        <section class="cl-grid cl-grid-3 recipe-figures" aria-label="Recipe summary">
            <div class="cl-kpi">
                <p class="cl-kpi-label">Variants</p>
                <p class="cl-kpi-value"><?php echo count($variants); ?></p>
                <span class="cl-kpi-icon"><?= clIcon('whisk') ?></span>
            </div>
            <div class="cl-kpi">
                <p class="cl-kpi-label">Servings per batch</p>
                <p class="cl-kpi-value"><?php echo $selectedVariant ? (int)$selectedVariant['recvar-SvgPerBatch'] : '—'; ?></p>
                <span class="cl-kpi-icon"><?= clIcon('users') ?></span>
            </div>
            <div class="cl-kpi">
                <p class="cl-kpi-label">Recipe cost<?php echo $selectedVariant ? ' · ' . e($selectedVariant['recvar-Type']) : ''; ?></p>
                <p class="cl-kpi-value">
                    <?php if ($selectedVariant && $selectedVariant['recvar-RecCost'] !== null): ?>
                        ₱<?php echo number_format((float)$selectedVariant['recvar-RecCost'], 2); ?>
                    <?php else: ?>
                        <span class="cl-tag cl-tag-neutral">Unavailable</span>
                    <?php endif; ?>
                </p>
                <span class="cl-kpi-icon"><?= clIcon('receipt') ?></span>
            </div>
        </section>

        <section class="cl-toolbar variant-toolbar" aria-label="Recipe variant controls">
            <?php if ($variants): ?>
                <form class="variant-selector" method="get" action="/cl-test/invtest/rmaster.php">
                    <input type="hidden" name="rec-Id" value="<?php echo e($recipeId); ?>">
                    <label class="cl-label" for="variantSelect">Variant</label>
                    <select id="variantSelect" name="recvar-Id">
                        <?php foreach ($variants as $variant): ?><option value="<?php echo e($variant['recvar-Id']); ?>" <?php echo $selectedVariant && $variant['recvar-Id'] === $selectedVariant['recvar-Id'] ? 'selected' : ''; ?>><?php echo e($variant['recvar-Type']); ?></option><?php endforeach; ?>
                    </select>
                </form>
            <?php else: ?>
                <span class="cl-muted">No variants yet</span>
            <?php endif; ?>
            <button class="cl-btn cl-btn-primary" id="openVariantModal" type="button" <?php echo $canManageInventory ? '' : 'disabled title="Only owners and admins can manage recipes."'; ?>><?php echo clIcon('plus'); ?> Add variant</button>
        </section>

        <section class="cl-card cl-card-flush ingredient-section">
            <div class="cl-card-header">
                <h2 class="cl-card-title">Ingredients</h2>
                <?php if ($selectedVariant): ?>
                    <button class="cl-btn cl-btn-secondary cl-btn-sm" id="openIngredientModal" type="button" <?php echo $canManageInventory ? '' : 'disabled title="Only owners and admins can manage recipes."'; ?>><?php echo clIcon('plus'); ?> Add ingredient</button>
                <?php endif; ?>
            </div>
            <?php if ($selectedVariant): ?>
                <div class="cl-table-wrap">
                    <table class="cl-table">
                        <thead><tr><th>Ingredient name</th><th class="cl-num">Quantity needed</th><th class="cl-num">Cost per unit</th><th class="cl-num">Cost per recipe</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php if (!$ingredients): ?>
                            <tr><td colspan="5" class="cl-empty"><strong>No ingredients</strong>No ingredients have been added to this variant.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($ingredients as $ingredient): ?>
                            <?php
                            $quantity = (float)$ingredient['recing-QtyNeed'];
                            $unit = trim((string)$ingredient['recing-UnitType']);
                            $unitLabel = $unit !== '' ? $unit : 'Unit not set';
                            $costUnavailable = $unit === ''
                                ? 'Unit not set'
                                : (unitFamily($unit) === null
                                    ? 'Invalid unit'
                                    : ($quantity <= 0 ? 'Invalid quantity' : 'Insufficient compatible stock'));
                            ?>
                            <tr>
                                <td class="cl-strong"><?php echo e($ingredient['ingmaster-Name']); ?></td>
                                <td class="cl-num"><?php echo number_format($quantity, 2) . ' ' . e($unitLabel); ?></td>
                                <td class="cl-num"><?php echo $ingredient['cost_per_unit'] === null ? '<span class="cl-tag cl-tag-warning">' . e($costUnavailable) . '</span>' : number_format((float)$ingredient['cost_per_unit'], 4) . ' / ' . e($unitLabel); ?></td>
                                <td class="cl-num"><?php echo $ingredient['cost_per_recipe'] === null ? '<span class="cl-tag cl-tag-warning">' . e($costUnavailable) . '</span>' : number_format((float)$ingredient['cost_per_recipe'], 2) . ' for ' . number_format($quantity, 2) . ' ' . e($unitLabel); ?></td>
                                <td>
                                    <div class="row-actions">
                                        <button type="button" class="cl-btn cl-btn-secondary cl-btn-sm edit-ingredient" <?php echo $canManageInventory ? '' : 'disabled title="Only owners and admins can manage recipes."'; ?> data-id="<?php echo (int)$ingredient['recing-Id']; ?>" data-name="<?php echo e($ingredient['ingmaster-Name']); ?>" data-quantity="<?php echo e($ingredient['recing-QtyNeed']); ?>" data-unit="<?php echo e($ingredient['recing-UnitType']); ?>">Edit</button>
                                        <form class="inline-form" method="post">
                                            <input type="hidden" name="action" value="delete_ingredient">
                                            <input type="hidden" name="rec-Id" value="<?php echo e($recipeId); ?>">
                                            <input type="hidden" name="recvar-Id" value="<?php echo e($selectedVariantId); ?>">
                                            <input type="hidden" name="recing-Id" value="<?php echo (int)$ingredient['recing-Id']; ?>">
                                            <button class="cl-btn cl-btn-danger-outline cl-btn-sm" type="submit" <?php echo $canManageInventory ? '' : 'disabled'; ?>>Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="cl-empty"><strong>No variant selected</strong>Select or add a variant to manage its ingredients.</div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<dialog class="cl-dialog modal" id="variantModal" aria-labelledby="variantModalTitle">
    <h2 id="variantModalTitle" class="dialog-title">Add variant</h2>
    <form method="post">
        <input type="hidden" name="action" value="add_variant">
        <input type="hidden" name="rec-Id" value="<?php echo e($recipeId); ?>">
        <div class="variant-fields">
            <div class="cl-field"><label for="variantId">Recipe variant ID</label><input id="variantId" name="recvar-Id" maxlength="15" required></div>
            <div class="cl-field"><label for="variantType">Recipe variant type</label><input id="variantType" name="recvar-Type" required></div>
            <div class="cl-field"><label for="variantServings">Servings per batch</label><input id="variantServings" name="recvar-SvgPerBatch" type="number" min="1" required></div>
        </div>
        <div class="cl-table-wrap variant-ingredients">
            <table class="cl-table">
                <thead><tr><th>Ingredient name</th><th>Quantity needed</th><th>Unit</th><th><span class="cl-sr-only">Remove</span></th></tr></thead>
                <tbody id="ingredientRows"><?php for ($i = 0; $i < 3; $i++): ?><tr><td><input name="ingredient-name[]" list="ingredientOptions" aria-label="Ingredient name"></td><td><input name="recing-QtyNeed[]" type="number" min="0" step="0.01" aria-label="Quantity needed"></td><td><select name="recing-UnitType[]" aria-label="Unit"><option value="">Select unit</option><?php renderUnitOptions($unitGroups); ?></select></td><td><button class="cl-btn cl-btn-ghost cl-btn-sm remove-row" type="button" aria-label="Remove row">X</button></td></tr><?php endfor; ?></tbody>
            </table>
        </div>
        <p class="add-row-line"><button class="cl-btn cl-btn-secondary cl-btn-sm" id="addIngredientRow" type="button">+ Add item</button></p>
        <div class="cl-dialog-actions"><button class="cl-btn cl-btn-secondary cancel-modal" type="button">Cancel</button><button class="cl-btn cl-btn-primary" type="submit" <?php echo $canManageInventory ? '' : 'disabled'; ?>>Save</button></div>
    </form>
</dialog>
<dialog class="cl-dialog modal" id="ingredientModal" aria-labelledby="ingredientModalTitle">
    <h2 id="ingredientModalTitle" class="dialog-title">Add ingredient</h2>
    <form method="post">
        <input type="hidden" name="action" value="save_ingredient">
        <input type="hidden" name="rec-Id" value="<?php echo e($recipeId); ?>">
        <input type="hidden" name="recvar-Id" value="<?php echo e($selectedVariantId); ?>">
        <input type="hidden" id="recingId" name="recing-Id" value="0">
        <div class="cl-field"><label for="ingredientName">Ingredient name</label><input id="ingredientName" name="ingredient-name" list="ingredientOptions" required></div>
        <div class="cl-field"><label for="ingredientQuantity">Quantity needed</label><input id="ingredientQuantity" name="recing-QtyNeed" type="number" min="0" step="0.01" required></div>
        <div class="cl-field"><label for="ingredientUnit">Unit</label><select id="ingredientUnit" name="recing-UnitType" required><option value="">Select unit</option><?php renderUnitOptions($unitGroups); ?></select></div>
        <div class="cl-dialog-actions"><button class="cl-btn cl-btn-secondary cancel-modal" type="button">Cancel</button><button class="cl-btn cl-btn-primary" type="submit" <?php echo $canManageInventory ? '' : 'disabled'; ?>>Save</button></div>
    </form>
</dialog>
<?php if ($recipe): ?>
<dialog class="cl-dialog modal" id="photoModal" aria-labelledby="photoModalTitle">
    <h2 id="photoModalTitle" class="dialog-title"><?php echo $photoUrl !== '' ? 'Change photo' : 'Add photo'; ?></h2>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="action" value="upload_photo">
        <input type="hidden" name="csrf_token" value="<?php echo e(invtestCsrfToken()); ?>">
        <input type="hidden" name="rec-Id" value="<?php echo e($recipeId); ?>">
        <input type="hidden" name="recvar-Id" value="<?php echo e($selectedVariantId); ?>">
        <div class="cl-field"><label for="recipePhoto">Photo</label><input id="recipePhoto" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required></div>
        <p class="photo-hint">JPG, PNG or WebP, up to 3 MB. It is shown on the recipe cards and in Production.</p>
        <div class="cl-dialog-actions"><button class="cl-btn cl-btn-secondary cancel-modal" type="button">Cancel</button><button class="cl-btn cl-btn-primary" type="submit" <?php echo $canManageInventory ? '' : 'disabled'; ?>>Upload</button></div>
    </form>
</dialog>
<?php endif; ?>
<datalist id="ingredientOptions"><?php foreach ($options as $option): ?><option value="<?php echo e($option); ?>"></option><?php endforeach; ?></datalist>
<script>
    const variantModal = document.getElementById('variantModal');
    const ingredientModal = document.getElementById('ingredientModal');
    document.getElementById('openVariantModal')?.addEventListener('click', () => variantModal.showModal());
    document.getElementById('openPhotoModal')?.addEventListener('click', () => document.getElementById('photoModal').showModal());
    document.getElementById('openIngredientModal')?.addEventListener('click', () => { document.getElementById('recingId').value = '0'; document.getElementById('ingredientModalTitle').textContent = 'Add ingredient'; ingredientModal.showModal(); });
    document.querySelectorAll('.edit-ingredient').forEach(button => button.addEventListener('click', () => { document.getElementById('recingId').value = button.dataset.id; document.getElementById('ingredientName').value = button.dataset.name; document.getElementById('ingredientQuantity').value = button.dataset.quantity; document.getElementById('ingredientUnit').value = button.dataset.unit; document.getElementById('ingredientModalTitle').textContent = 'Edit ingredient'; ingredientModal.showModal(); }));
    document.querySelectorAll('.cancel-modal').forEach(button => button.addEventListener('click', () => button.closest('.modal').close()));
    document.getElementById('variantSelect')?.addEventListener('change', () => document.querySelector('.variant-selector').submit());
    document.getElementById('addIngredientRow')?.addEventListener('click', () => { const row = document.querySelector('#ingredientRows tr').cloneNode(true); row.querySelectorAll('input').forEach(input => input.value = ''); row.querySelectorAll('select').forEach(select => select.value = ''); document.getElementById('ingredientRows').appendChild(row); });
    document.getElementById('ingredientRows')?.addEventListener('click', event => { if (event.target.classList.contains('remove-row') && document.querySelectorAll('#ingredientRows tr').length > 1) event.target.closest('tr').remove(); });
    // Clicking the backdrop (outside the dialog box) closes it, as the old overlay did.
    document.querySelectorAll('dialog.modal').forEach(dialog => dialog.addEventListener('click', event => {
        const box = dialog.getBoundingClientRect();
        const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
        if (event.target === dialog && outside) dialog.close();
    }));
</script>
</body>
</html>
