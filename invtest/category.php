<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';

function categoryUnitFactor(string $unit): float
{
    $factors = [
        'mg' => 0.001, 'g' => 1.0, 'kg' => 1000.0, 'lb' => 453.592, 'oz' => 28.3495,
        'ml' => 1.0, 'l' => 1000.0, 'cup' => 240.0, 'tbsp' => 15.0, 'tsp' => 5.0,
        'fl oz' => 29.5735, 'pcs' => 1.0,
    ];
    return $factors[strtolower(trim($unit))] ?? 1.0;
}

$categories = [];

try {
    $categoryResult = $conn->query(
        'SELECT `ingcat-Id` AS category_id, `ingcat-Name` AS category_name
         FROM `m1-ingredient_category`
         ORDER BY `ingcat-Name` ASC'
    );
    while ($row = $categoryResult->fetch_assoc()) {
        $categoryId = (string)$row['category_id'];
        $categories[$categoryId] = [
            'id' => $categoryId,
            'name' => (string)$row['category_name'],
            'items' => [],
        ];
    }

    $ingredientResult = $conn->query(
        'SELECT im.`ingmaster-Id` AS ingredient_id, im.`ingcat-Id` AS category_id,
                im.`ingmaster-Name` AS ingredient_name, im.`ingmaster-UnitType` AS master_unit,
                im.`ingmaster-Threshold` AS threshold, ii.`ing-StockQty` AS stock_quantity,
                ii.`ing-UnitType` AS stock_unit
         FROM `m11-ingredient_master` im
         LEFT JOIN `m111-ingredient_item` ii
                ON ii.`ingmaster-Id` = im.`ingmaster-Id`
               AND ii.`ing-StockQty` > 0
               AND ii.`ing-ExpiryDate` > CURDATE()
         ORDER BY im.`ingmaster-Name` ASC'
    );
    while ($row = $ingredientResult->fetch_assoc()) {
        $categoryId = (string)$row['category_id'];
        $ingredientId = (string)$row['ingredient_id'];
        if (!isset($categories[$categoryId])) {
            continue;
        }

        if (!isset($categories[$categoryId]['items'][$ingredientId])) {
            $categories[$categoryId]['items'][$ingredientId] = [
                'threshold' => (float)$row['threshold'],
                'master_unit' => (string)$row['master_unit'],
                'stock' => 0.0,
            ];
        }

        if ($row['stock_quantity'] !== null) {
            $categories[$categoryId]['items'][$ingredientId]['stock'] +=
                (float)$row['stock_quantity'] * categoryUnitFactor((string)$row['stock_unit']);
        }
    }
} catch (mysqli_sql_exception $exception) {
    http_response_code(500);
    die('Category data could not be loaded: ' . htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8'));
}

foreach ($categories as &$category) {
    $category['item_count'] = count($category['items']);
    $category['low_count'] = 0;
    $category['out_count'] = 0;
    foreach ($category['items'] as $item) {
        $threshold = $item['threshold'] * categoryUnitFactor($item['master_unit']);
        if ($item['stock'] <= 0.0) {
            $category['out_count']++;
        } elseif ($item['stock'] <= $threshold) {
            $category['low_count']++;
        }
    }
    unset($category['items']);
}
unset($category);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Raw Ingredients · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .category-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; }
        .cl-card.category-card { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; min-height: 120px; }
        .category-card .card-content { min-width: 0; }
        .category-card h2 { margin: 0 0 4px; font-size: 1.1rem; overflow-wrap: anywhere; }
        .category-card .card-count { margin: 0 0 12px; color: var(--cl-muted); font-size: .88rem; }
        .category-card .card-stats { display: flex; flex-wrap: wrap; gap: 6px; }
        .category-card .card-icon { display: grid; flex: 0 0 44px; place-items: center; width: 44px; height: 44px; border-radius: 12px; background: var(--cl-accent-soft); color: var(--cl-accent); }
        .category-card .card-icon .cl-icon { width: 22px; height: 22px; }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <p class="cl-eyebrow">Inventory</p>
                <h1 class="cl-title">Raw Ingredients</h1>
                <p class="cl-subtitle">Pick a category to see its ingredients and stock.</p>
            </div>
        </header>
        <?php if ($categories): ?>
            <div class="category-grid">
                <?php foreach ($categories as $category): ?>
                    <a class="cl-card category-card" href="/cl-test/invtest/item.php?ingcat-Id=<?= rawurlencode($category['id']) ?>">
                        <span class="card-content">
                            <h2><?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                            <p class="card-count"><?= $category['item_count'] ?> <?= $category['item_count'] === 1 ? 'item' : 'items' ?></p>
                            <span class="card-stats">
                                <?php if ($category['item_count'] === 0): ?>
                                    <span class="cl-tag cl-tag-neutral">No items yet</span>
                                <?php elseif ($category['low_count'] === 0 && $category['out_count'] === 0): ?>
                                    <span class="cl-tag cl-tag-success">All in stock</span>
                                <?php else: ?>
                                    <?php if ($category['low_count'] > 0): ?>
                                        <span class="cl-tag cl-tag-warning"><?= $category['low_count'] ?> low stock</span>
                                    <?php endif; ?>
                                    <?php if ($category['out_count'] > 0): ?>
                                        <span class="cl-tag cl-tag-danger"><?= $category['out_count'] ?> out of stock</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </span>
                        </span>
                        <span class="card-icon" aria-hidden="true"><?= clIcon('box') ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="cl-card cl-empty"><strong>No categories found</strong>There are no ingredient categories yet.</div>
        <?php endif; ?>
    </main>
</body>
</html>
