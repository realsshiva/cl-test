<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function ingredientBaseQuantity(float $quantity, string $unit): float
{
    return in_array($unit, ['kg', 'L'], true) ? $quantity * 1000.0 : $quantity;
}

function ingredientThresholdBase(float $threshold, string $unit): float
{
    return in_array($unit, ['kg', 'L'], true) ? $threshold * 1000.0 : $threshold;
}

$rawIngredients = [
    'low' => [],
    'out' => [],
    'expiring' => [],
];

try {
    $ingredientResult = $conn->query(
        'SELECT im.`ingmaster-Id` AS ingredient_id, im.`ingmaster-Name` AS ingredient_name,
                im.`ingmaster-UnitType` AS master_unit, im.`ingmaster-Threshold` AS threshold,
                c.`ingcat-Name` AS category_name, ii.`ing-Id` AS batch_id,
                ii.`ing-StockQty` AS stock_qty, ii.`ing-UnitType` AS stock_unit,
                CASE WHEN DATEDIFF(ii.`ing-ExpiryDate`, CURDATE()) BETWEEN 1 AND 3
                     THEN 1 ELSE 0 END AS expiring_soon
         FROM `m11-ingredient_master` im
         LEFT JOIN `m1-ingredient_category` c ON c.`ingcat-Id` = im.`ingcat-Id`
         LEFT JOIN `m111-ingredient_item` ii
                ON ii.`ingmaster-Id` = im.`ingmaster-Id`
               AND ii.`ing-StockQty` > 0
               AND ii.`ing-ExpiryDate` > CURDATE()
         ORDER BY c.`ingcat-Name` ASC, im.`ingmaster-Name` ASC, ii.`ing-ExpiryDate` ASC'
    );

    $ingredients = [];
    while ($row = $ingredientResult->fetch_assoc()) {
        $ingredientId = (string)$row['ingredient_id'];
        if (!isset($ingredients[$ingredientId])) {
            $ingredients[$ingredientId] = [
                'name' => (string)$row['ingredient_name'],
                'category' => (string)($row['category_name'] ?? 'Uncategorized'),
                'unit' => (string)$row['master_unit'],
                'threshold' => (float)$row['threshold'],
                'total' => 0.0,
                'expiring' => false,
            ];
        }

        if ($row['batch_id'] !== null) {
            $ingredients[$ingredientId]['total'] += ingredientBaseQuantity(
                (float)$row['stock_qty'],
                (string)$row['stock_unit']
            );
            if ((int)$row['expiring_soon'] === 1) {
                $ingredients[$ingredientId]['expiring'] = true;
            }
        }
    }

    foreach ($ingredients as $ingredient) {
        $category = $ingredient['category'] !== '' ? $ingredient['category'] : 'Uncategorized';
        $statusTotal = $ingredient['total'];
        $threshold = ingredientThresholdBase($ingredient['threshold'], $ingredient['unit']);

        if ($statusTotal <= 0.0) {
            $rawIngredients['out'][$category][] = $ingredient['name'];
        } elseif ($statusTotal <= $threshold) {
            $rawIngredients['low'][$category][] = $ingredient['name'];
        }

        if ($ingredient['expiring']) {
            $rawIngredients['expiring'][$category][] = $ingredient['name'];
        }
    }

    $finishedGoodsResult = $conn->query(
        'SELECT COUNT(*) AS stored,
                COALESCE(SUM(CASE
                    WHEN `fgm-ExpiryDate` <= DATE_ADD(CURDATE(), INTERVAL 3 DAY) THEN 1
                    ELSE 0
                END), 0) AS expiring
         FROM `m4-finishedgoods_master`
         WHERE `fgm-QtyStock` > 0 AND `fgm-ExpiryDate` > CURDATE()'
    );
    $finishedGoods = $finishedGoodsResult->fetch_assoc();

    $pendingResult = $conn->query(
        'SELECT COUNT(*) AS pending
         FROM `m3-production_batch`
         WHERE `prodbatch-Status` = \'Pending\''
    );
    $pending = $pendingResult->fetch_assoc();

    $productionResult = $conn->query(
        'SELECT COALESCE(SUM(`prodlog-QtySuccess`), 0) AS success,
                COALESCE(SUM(`prodlog-QtyError`), 0) AS errors
         FROM `m33-production_log`
         WHERE DATE(`prodlog-Timestamp`) = CURDATE()'
    );
    $production = $productionResult->fetch_assoc();
} catch (mysqli_sql_exception $exception) {
    http_response_code(500);
    die('Dashboard data could not be loaded: ' . e($exception->getMessage()));
}

$countFor = static function (array $categories): int {
    $count = 0;
    foreach ($categories as $names) {
        $count += count($names);
    }
    return $count;
};

$rawCounts = [
    'low' => $countFor($rawIngredients['low']),
    'out' => $countFor($rawIngredients['out']),
    'expiring' => $countFor($rawIngredients['expiring']),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .cl-kpi.metric-card { display: block; padding: 0; }
        .metric-card > summary { list-style: none; cursor: pointer; border-radius: inherit; }
        .metric-card > summary::-webkit-details-marker { display: none; }
        .metric-card > summary .cl-kpi-note::after { content: " · Show list"; color: var(--cl-accent); font-weight: 600; }
        .metric-card[open] > summary .cl-kpi-note::after { content: " · Hide list"; }
        .metric-card > summary:hover { background: var(--cl-surface-2); }
        .metric-card .metric-summary { position: relative; display: flex; flex-direction: column; gap: 4px; padding: 18px 70px 18px 20px; }
        .metric-content { padding: 14px 20px 18px; border-top: 1px solid var(--cl-border); }
        .category-list + .category-list { margin-top: 12px; }
        .category-list h3 { margin: 0 0 6px; color: var(--cl-muted); font-size: .75rem; letter-spacing: .07em; text-transform: uppercase; }
        .category-list ul { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 0; list-style: none; }
        .category-list li { padding: 3px 10px; border-radius: 999px; background: var(--cl-track); font-size: .85rem; }
        .section-icon { display: inline-grid; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: var(--cl-surface); box-shadow: var(--cl-shadow-sm); }
        .section-icon img { width: 24px; height: 24px; }
        .cl-section-title h2 { display: flex; align-items: center; gap: 10px; }
        .dashboard-section:first-of-type .cl-section-title { margin-top: 0; }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <p class="cl-eyebrow">Inventory dashboard</p>
                <h1 class="cl-title">Welcome, <?php echo e($_SESSION['invtest_user_name'] ?? 'User'); ?>!</h1>
                <p class="cl-subtitle">Stock, finished goods and production at a glance.</p>
            </div>
        </header>

        <?php $icon = static fn(string $file): string => '/cl-test/assets/icons/dashboard-tinted/' . $file; ?>
        <section class="dashboard-section" aria-labelledby="raw-ingredients-heading">
            <div class="cl-section-title">
                <h2 id="raw-ingredients-heading"><span class="section-icon"><img src="<?php echo $icon('rawIngIcon.svg'); ?>" alt=""></span>Raw Ingredients</h2>
                <a class="cl-btn cl-btn-sm cl-btn-ghost" href="/cl-test/invtest/category.php">View ingredients <?php echo clIcon('arrow-right'); ?></a>
            </div>
            <div class="cl-grid cl-grid-3">
                <?php
                $rawCards = [
                    ['key' => 'low', 'label' => 'Low stock', 'icon' => 'lowStockIcon.svg', 'tone' => 'cl-kpi-warning'],
                    ['key' => 'out', 'label' => 'Out of stock', 'icon' => 'outofStockIcon.svg', 'tone' => 'cl-kpi-danger'],
                    ['key' => 'expiring', 'label' => 'Expiring within 3 days', 'icon' => 'expiringIngStockIcon.svg', 'tone' => 'cl-kpi-warning'],
                ];
                foreach ($rawCards as $card):
                    $key = $card['key'];
                ?>
                    <details class="cl-kpi metric-card <?php echo $card['tone']; ?>">
                        <summary>
                            <span class="metric-summary">
                                <span class="cl-kpi-label"><?php echo e($card['label']); ?></span>
                                <span class="cl-kpi-value"><?php echo $rawCounts[$key]; ?></span>
                                <span class="cl-kpi-note"><?php echo $rawCounts[$key] === 1 ? 'ingredient' : 'ingredients'; ?></span>
                                <span class="cl-kpi-icon"><img src="<?php echo $icon($card['icon']); ?>" alt=""></span>
                            </span>
                        </summary>
                        <div class="metric-content">
                            <?php if ($rawIngredients[$key] === []): ?>
                                <p class="cl-muted" style="margin:0">No ingredients to show.</p>
                            <?php else: ?>
                                <?php foreach ($rawIngredients[$key] as $category => $names): ?>
                                    <div class="category-list">
                                        <h3><?php echo e($category); ?></h3>
                                        <ul>
                                            <?php foreach ($names as $name): ?>
                                                <li><?php echo e($name); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="dashboard-section" aria-labelledby="finished-goods-heading">
            <div class="cl-section-title">
                <h2 id="finished-goods-heading"><span class="section-icon"><img src="<?php echo $icon('finishedGIcon.svg'); ?>" alt=""></span>Finished Goods</h2>
                <a class="cl-btn cl-btn-sm cl-btn-ghost" href="/cl-test/invtest/finishg.php">View finished goods <?php echo clIcon('arrow-right'); ?></a>
            </div>
            <div class="cl-grid cl-grid-3">
                <div class="cl-kpi">
                    <p class="cl-kpi-label">Stored</p>
                    <p class="cl-kpi-value"><?php echo (int)$finishedGoods['stored']; ?></p>
                    <p class="cl-kpi-note">batches in stock</p>
                    <span class="cl-kpi-icon"><img src="<?php echo $icon('storedIcon.svg'); ?>" alt=""></span>
                </div>
                <div class="cl-kpi">
                    <p class="cl-kpi-label">Dispatched</p>
                    <p class="cl-kpi-value">0</p>
                    <p class="cl-kpi-note">batches sent out</p>
                    <span class="cl-kpi-icon"><img src="<?php echo $icon('dispatchIcon.svg'); ?>" alt=""></span>
                </div>
                <div class="cl-kpi cl-kpi-warning">
                    <p class="cl-kpi-label">Expiring within 3 days</p>
                    <p class="cl-kpi-value"><?php echo (int)$finishedGoods['expiring']; ?></p>
                    <p class="cl-kpi-note">batches</p>
                    <span class="cl-kpi-icon"><img src="<?php echo $icon('expiringFGIcon.svg'); ?>" alt=""></span>
                </div>
            </div>
        </section>

        <section class="dashboard-section" aria-labelledby="production-heading">
            <div class="cl-section-title">
                <h2 id="production-heading"><span class="section-icon"><img src="<?php echo $icon('productionIcon.svg'); ?>" alt=""></span>Production</h2>
                <a class="cl-btn cl-btn-sm cl-btn-ghost" href="/cl-test/invtest/prodqueue.php">Open production queue <?php echo clIcon('arrow-right'); ?></a>
            </div>
            <div class="cl-grid cl-grid-3">
                <div class="cl-kpi">
                    <p class="cl-kpi-label">Pending</p>
                    <p class="cl-kpi-value"><?php echo (int)$pending['pending']; ?></p>
                    <p class="cl-kpi-note">batches in the queue</p>
                    <span class="cl-kpi-icon"><img src="<?php echo $icon('pendingIcon.svg'); ?>" alt=""></span>
                </div>
                <div class="cl-kpi cl-kpi-success">
                    <p class="cl-kpi-label">Successful today</p>
                    <p class="cl-kpi-value"><?php echo (int)$production['success']; ?></p>
                    <p class="cl-kpi-note">units produced</p>
                    <span class="cl-kpi-icon"><img src="<?php echo $icon('successIcon.svg'); ?>" alt=""></span>
                </div>
                <div class="cl-kpi cl-kpi-danger">
                    <p class="cl-kpi-label">Errors today</p>
                    <p class="cl-kpi-value"><?php echo (int)$production['errors']; ?></p>
                    <p class="cl-kpi-note">units lost</p>
                    <span class="cl-kpi-icon"><img src="<?php echo $icon('errorIcon.svg'); ?>" alt=""></span>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
