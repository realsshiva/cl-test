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

$categoryId = trim((string) ($_GET['cfc-Id'] ?? 'Classic'));
$allowedCategories = ['Classic', 'Premium', 'Chicago'];
$categoryName = '';
$items = [];
$loadError = '';
$categories = [];

if (!in_array($categoryId, $allowedCategories, true)) {
    http_response_code(400);
    exit('A valid cake category is required.');
}

try {
    $categoryStatement = $conn->prepare(
        'SELECT `cfc-Name`
         FROM `m13-cakefamily_category`
         WHERE `cfc-Id` = ?
         LIMIT 1'
    );
    $categoryStatement->bind_param('s', $categoryId);
    $categoryStatement->execute();
    $categoryResult = $categoryStatement->get_result();
    $category = $categoryResult->fetch_assoc();
    $categoryStatement->close();

    if (!$category) {
        http_response_code(404);
        exit('Cake category not found.');
    }

    $categoryName = (string) $category['cfc-Name'];

    $categoryList = $conn->query(
        "SELECT `cfc-Id`, `cfc-Name`
         FROM `m13-cakefamily_category`
         WHERE `cfc-Id` IN ('Classic', 'Premium', 'Chicago')"
    );
    $categoriesById = [];
    while ($categoryRow = $categoryList->fetch_assoc()) {
        $categoriesById[(string) $categoryRow['cfc-Id']] = $categoryRow;
    }
    foreach ($allowedCategories as $allowedCategoryId) {
        if (isset($categoriesById[$allowedCategoryId])) {
            $categories[] = $categoriesById[$allowedCategoryId];
        }
    }

    $itemStatement = $conn->prepare(
        'SELECT i.`cfi-Id`, i.`rec-Id`, i.`cfi-Photopath`,
                r.`rec-Name`,
                MIN(v.`cfv-Price`) AS `min_price`,
                MAX(v.`cfv-Price`) AS `max_price`
         FROM `m13.2-cakefamily_item` i
         INNER JOIN `m22-recipe_master` r ON r.`rec-Id` = i.`rec-Id`
         LEFT JOIN `m13.3-cakefamily_variant` v ON v.`cfi-Id` = i.`cfi-Id`
         WHERE i.`cfc-Id` = ?
         GROUP BY i.`cfi-Id`, i.`rec-Id`, i.`cfi-Photopath`, r.`rec-Name`
         ORDER BY i.`cfi-Id`'
    );
    $itemStatement->bind_param('s', $categoryId);
    $itemStatement->execute();
    $itemResult = $itemStatement->get_result();

    while ($row = $itemResult->fetch_assoc()) {
        $items[] = $row;
    }

    $itemStatement->close();
} catch (mysqli_sql_exception | RuntimeException $exception) {
    error_log('Cake family item load error: ' . $exception->getMessage());
    $loadError = 'Cake items could not be loaded.';
}

function moneyRange(array $item): string
{
    $minimum = $item['min_price'] === null ? null : (float) $item['min_price'];
    $maximum = $item['max_price'] === null ? null : (float) $item['max_price'];

    if ($minimum === null || $maximum === null) {
        return 'Price unavailable';
    }

    if ($minimum === $maximum) {
        return '₱' . number_format($minimum, 2);
    }

    return '₱' . number_format($minimum, 2) . ' - ₱' . number_format($maximum, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | <?= esc($categoryName) ?></title>
    <link rel="stylesheet" href="../assets/kiosk.css?v=9">
    <?php require_once __DIR__ . '/../../assets/brand_head.php'; clBrandHead('kiosk'); ?>
</head>
<body>
    <main class="cake-switch-page">
        <nav class="cake-category-nav cake-switch-page__nav" aria-label="Cake family categories">
            <div class="cake-category-nav__head">
                <a class="cake-category-nav__back" href="../4cards.php" aria-label="Back to the menu">&larr;</a>
                <span class="cake-category-nav__title">Standard Cakes</span>
            </div>
            <?php foreach ($categories as $switchCategory): ?>
                <?php $switchId = (string) $switchCategory['cfc-Id']; ?>
                <a
                    class="cake-category-nav__card<?= $switchId === $categoryId ? ' is-selected' : '' ?>"
                    href="scitem.php?cfc-Id=<?= rawurlencode($switchId) ?>"
                >
                    <span><?= esc((string) $switchCategory['cfc-Name']) ?></span>
                    <span class="cake-category-nav__arrow" aria-hidden="true">&rsaquo;</span>
                </a>
            <?php endforeach; ?>
        </nav>

        <section class="cake-item-page">
            <header class="cake-item-header">
                <h1><?= esc($categoryName) ?></h1>
            </header>

            <?php if ($loadError !== ''): ?>
                <p class="cake-item-page__message" role="alert"><?= esc($loadError) ?></p>
            <?php elseif ($items === []): ?>
                <p class="cake-item-page__message">No items available.</p>
            <?php else: ?>
                <section class="cake-item-grid" aria-label="<?= esc($categoryName) ?> items">
                <?php foreach ($items as $item): ?>
                    <?php
                    $itemId = (int) $item['cfi-Id'];
                    $recipeId = (string) $item['rec-Id'];
                    $itemName = (string) $item['rec-Name'];
                    ?>
                    <a
                        class="cake-item-card"
                        href="scinfo.php?cfi-Id=<?= rawurlencode((string) $itemId) ?>&rec-Id=<?= rawurlencode($recipeId) ?>&cfc-Id=<?= rawurlencode($categoryId) ?>"
                    >
                        <div class="cake-item-card__photo" aria-hidden="true">
                            <?php $itemPhoto = clPhotoUrl($item['cfi-Photopath'] ?? null); ?>
                            <?php if ($itemPhoto !== ''): ?>
                                <img src="<?= esc($itemPhoto) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <span></span>
                            <?php endif; ?>
                        </div>
                        <div class="cake-item-card__copy">
                            <h2><?= esc($itemName) ?></h2>
                            <p><?= esc(moneyRange($item)) ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </section>
    </main>
    <?php include __DIR__ . '/../cart_footer.php'; ?>
    <script src="../assets/idle.js?v=1"></script>
</body>
</html>