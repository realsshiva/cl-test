<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../../invtest/db.php';

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$categories = [];
$loadError = '';

try {
    $allowedIds = ['Classic', 'Premium', 'Chicago'];
    $placeholders = implode(', ', array_fill(0, count($allowedIds), '?'));
    $statement = $conn->prepare(
        'SELECT `cfc-Id`, `cfc-Name`
         FROM `m13-cakefamily_category`
         WHERE `cfc-Id` IN (' . $placeholders . ')'
    );

    $types = str_repeat('s', count($allowedIds));
    $statement->bind_param($types, ...$allowedIds);
    $statement->execute();
    $result = $statement->get_result();

    $rowsById = [];
    while ($row = $result->fetch_assoc()) {
        $rowsById[(string) $row['cfc-Id']] = $row;
    }

    foreach ($allowedIds as $categoryId) {
        if (isset($rowsById[$categoryId])) {
            $categories[] = $rowsById[$categoryId];
        }
    }

    $statement->close();
} catch (mysqli_sql_exception | RuntimeException $exception) {
    error_log('Cake family category load error: ' . $exception->getMessage());
    $loadError = 'Categories could not be loaded.';
}

// The menu opens the first category's cakes directly (scitem.php lists every category beside them),
// so this screen is only shown when there are no categories to open.
if ($loadError === '' && $categories !== []) {
    header('Location: scitem.php?cfc-Id=' . rawurlencode((string) $categories[0]['cfc-Id']));
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | Standard Cakes</title>
    <link rel="stylesheet" href="../assets/kiosk.css?v=8">
    <?php require_once __DIR__ . '/../../assets/brand_head.php'; clBrandHead('kiosk'); ?>
</head>
<body>
    <main class="cake-category-page">
        <nav class="cake-category-nav" aria-label="Cake family categories">
            <div class="cake-category-nav__head">
                <a class="cake-category-nav__back" href="../4cards.php" aria-label="Back to categories">&larr;</a>
                <span class="cake-category-nav__title">Standard Cakes</span>
            </div>

            <?php if ($loadError !== ''): ?>
                <p class="cake-category-nav__error" role="alert"><?= esc($loadError) ?></p>
            <?php elseif ($categories === []): ?>
                <p class="cake-category-nav__error">No categories available.</p>
            <?php else: ?>
                <?php foreach ($categories as $category): ?>
                    <?php
                    $categoryId = (string) $category['cfc-Id'];
                    $categoryName = (string) $category['cfc-Name'];
                    ?>
                    <a
                        class="cake-category-nav__card"
                        href="scitem.php?<?= rawurlencode('cfc-Id') ?>=<?= rawurlencode($categoryId) ?>"
                    >
                        <span><?= esc($categoryName) ?></span>
                        <span class="cake-category-nav__arrow" aria-hidden="true">&rsaquo;</span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </nav>

        <section class="cake-category-stage" aria-label="Choose a cake family">
            <div class="cake-category-stage__mark">CakeLab</div>
        </section>
    </main>
    <?php include __DIR__ . '/../cart_footer.php'; ?>
    <script src="../assets/idle.js?v=1"></script>
</body>
</html>