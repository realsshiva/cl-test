<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = '';
$success = '';
$inventoryMode = ($_GET['view'] ?? '') === 'inventory';
$embedded = $inventoryMode && ($_GET['embedded'] ?? '') === '1';
$categorySource = '';
$recipeCategoryId = '';
$externalCategory = '';

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (posIsManager() && $requestMethod === 'POST') {
    http_response_code(403);
    exit('Retail Managers cannot add or edit product categories.');
}
if (posIsManager() && !$inventoryMode) {
    header('Location: /cl-test/postest/inventory.php');
    exit;
}
if ($requestMethod === 'POST') {
    $categorySource = $_POST['category-source'] ?? '';

    if ($categorySource === 'bakeshop') {
        $recipeCategoryId = trim($_POST['reccat-Id'] ?? '');
        if ($recipeCategoryId === '') {
            $error = 'Choose a Bakeshop category.';
        } else {
            $categoryQuery = $conn->prepare(
                'SELECT `reccat-Name` FROM `m2-recipe_category` WHERE `reccat-Id` = ? LIMIT 1'
            );
            $categoryQuery->bind_param('s', $recipeCategoryId);
            $categoryQuery->execute();
            $categoryResult = $categoryQuery->get_result();
            $recipeCategory = $categoryResult->fetch_assoc();

            if (!$recipeCategory) {
                $error = 'The selected Bakeshop category does not exist.';
            } else {
                $categoryName = $recipeCategory['reccat-Name'];
                $insert = $conn->prepare(
                    'INSERT INTO `m10-product_category` (`reccat-Id`, `ptc-Category`) VALUES (?, ?)'
                );
                $insert->bind_param('ss', $recipeCategoryId, $categoryName);
                $insert->execute();
                $success = 'Product category added.';
            }
        }
    } elseif ($categorySource === 'external') {
        $externalCategory = trim($_POST['category'] ?? '');
        if ($externalCategory === '') {
            $error = 'Enter a category name.';
        } else {
            $insert = $conn->prepare(
                'INSERT INTO `m10-product_category` (`reccat-Id`, `ptc-Category`) VALUES (NULL, ?)'
            );
            $insert->bind_param('s', $externalCategory);
            $insert->execute();
            $success = 'Product category added.';
        }
    } else {
        $error = 'Choose a category type.';
    }
}

$recipeCategories = [];
$result = $conn->query(
    'SELECT `reccat-Id`, `reccat-Name` FROM `m2-recipe_category` ORDER BY `reccat-Name`'
);
while ($row = $result->fetch_assoc()) {
    $recipeCategories[] = $row;
}

$productCategories = [];
$result = $conn->query(
    'SELECT `ptc-Id`, `ptc-Category` FROM `m10-product_category` ORDER BY `ptc-Category`'
);
while ($row = $result->fetch_assoc()) {
    $productCategories[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $inventoryMode ? 'Inventory' : 'Product Categories' ?> · CakeLab POS</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
    <style>
        .category-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 16px;
        }
        a.category-card { display: flex; align-items: center; gap: 14px; min-height: 80px; padding: 18px 20px; }
        a.category-card:hover { transform: translateY(-2px); }
        .category-card-icon {
            display: grid;
            place-items: center;
            flex: 0 0 40px;
            width: 40px;
            height: 40px;
            border-radius: var(--cl-radius);
            background: var(--cl-accent-soft);
            color: var(--cl-accent);
        }
        .category-card h3 { margin: 0; overflow-wrap: anywhere; }
        .category-card-arrow { margin-left: auto; color: var(--cl-faint); }
        .category-empty { grid-column: 1 / -1; }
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
    </style>
</head>
<body<?= $embedded ? ' class="cl-embedded"' : '' ?>>
    <?php if (!$embedded): ?>
        <?php include __DIR__ . '/pos_nav.php'; ?>
    <?php endif; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <?php if ($inventoryMode): ?>
                    <p class="cl-eyebrow">Supply</p>
                <?php else: ?>
                    <?= clCrumbs([['Settings', '/cl-test/postest/settings.php'], ['Product categories']]) ?>
                <?php endif; ?>
                <h1 class="cl-title">Product Category</h1>
                <p class="cl-subtitle"><?= $inventoryMode ? 'Choose a category to see its products and stock on hand.' : 'Choose a category to manage its products.' ?></p>
            </div>
            <?php if (!posIsManager()): ?>
                <div class="cl-page-actions">
                    <button class="cl-btn cl-btn-primary" id="open-category-form" type="button"><?= clIcon('plus') ?>Add product category</button>
                </div>
            <?php endif; ?>
        </header>

        <?php if ($error !== ''): ?>
            <p class="cl-alert cl-alert-danger" role="alert"><?= e($error) ?></p>
        <?php endif; ?>
        <?php if ($success !== ''): ?>
            <p class="cl-alert cl-alert-success" role="status"><?= e($success) ?></p>
        <?php endif; ?>

        <div class="category-cards">
            <?php foreach ($productCategories as $category): ?>
                <a class="category-card cl-card" href="/cl-test/postest/pmaster.php?ptc-Id=<?= rawurlencode((string)$category['ptc-Id']) ?><?= $inventoryMode ? '&amp;view=inventory' . ($embedded ? '&amp;embedded=1' : '') : '' ?>">
                    <span class="category-card-icon"><?= clIcon('box') ?></span>
                    <h3><?= e($category['ptc-Category']) ?></h3>
                    <?= clIcon('arrow-right', 'cl-icon category-card-arrow') ?>
                </a>
            <?php endforeach; ?>
            <?php if (!$productCategories): ?>
                <div class="category-empty cl-card cl-empty"><strong>No product categories yet</strong><?= posIsManager() ? 'Categories added by the owner or a cashier will appear here.' : 'Add a product category to start listing products.' ?></div>
            <?php endif; ?>
        </div>
    </main>

    <?php if (!posIsManager()): ?>
    <dialog class="cl-dialog" id="category-dialog" aria-labelledby="dialog-title">
        <form method="post">
            <h2 id="dialog-title">Add product category</h2>
            <div class="choice-list">
                <label class="choice">
                    <input type="radio" name="category-source" value="bakeshop" required>
                    From Bakeshop
                </label>
                <label class="choice">
                    <input type="radio" name="category-source" value="external" required>
                    New external category
                </label>
            </div>

            <div class="cl-field" id="bakeshop-field" hidden>
                <label for="reccat-Id">Bakeshop category</label>
                <select id="reccat-Id" name="reccat-Id" disabled>
                    <option value="">Choose a category</option>
                    <?php foreach ($recipeCategories as $category): ?>
                        <option value="<?= e($category['reccat-Id']) ?>"><?= e($category['reccat-Name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cl-field" id="external-field" hidden>
                <label for="category">Category</label>
                <input id="category" name="category" type="text" maxlength="30" disabled>
            </div>

            <div class="cl-dialog-actions">
                <button class="cl-btn cl-btn-secondary" id="cancel-category-form" type="button">Cancel</button>
                <button class="cl-btn cl-btn-primary" type="submit">Save</button>
            </div>
        </form>
    </dialog>

    <script>
        const dialog = document.getElementById('category-dialog');
        const bakeshopField = document.getElementById('bakeshop-field');
        const externalField = document.getElementById('external-field');
        const bakeshopSelect = document.getElementById('reccat-Id');
        const externalInput = document.getElementById('category');

        document.getElementById('open-category-form').addEventListener('click', () => dialog.showModal());
        document.getElementById('cancel-category-form').addEventListener('click', () => dialog.close());
        document.querySelectorAll('input[name="category-source"]').forEach((choice) => {
            choice.addEventListener('change', () => {
                const fromBakeshop = choice.value === 'bakeshop' && choice.checked;
                bakeshopField.hidden = !fromBakeshop;
                bakeshopSelect.disabled = !fromBakeshop;
                bakeshopSelect.required = fromBakeshop;
                externalField.hidden = fromBakeshop;
                externalInput.disabled = fromBakeshop;
                externalInput.required = !fromBakeshop;
            });
        });
    </script>
    <?php endif; ?>
</body>
</html>