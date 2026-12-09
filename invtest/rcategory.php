<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recipes · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .category-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 16px; }
        .cl-card.category-card { display: flex; align-items: center; gap: 14px; }
        .category-card .card-icon { display: grid; flex: 0 0 44px; place-items: center; width: 44px; height: 44px; border-radius: 12px; background: var(--cl-accent-soft); color: var(--cl-accent); }
        .category-card .card-icon .cl-icon { width: 22px; height: 22px; }
        .category-card .card-info { min-width: 0; }
        .category-card h2 { margin: 0 0 2px; font-size: 1.05rem; overflow-wrap: anywhere; }
        .category-card .card-count { color: var(--cl-muted); font-size: .88rem; }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <p class="cl-eyebrow">Operations</p>
                <h1 class="cl-title">Recipe Categories</h1>
                <p class="cl-subtitle">Pick a category to see its recipes.</p>
            </div>
        </header>
        <?php
        $sql = "SELECT c.`reccat-Id` AS id, c.`reccat-Name` AS name,
                       COUNT(r.`rec-Id`) AS item_count
                FROM `m2-recipe_category` c
                LEFT JOIN `m22-recipe_master` r ON r.`reccat-Id` = c.`reccat-Id`
                GROUP BY c.`reccat-Id`, c.`reccat-Name`
                ORDER BY c.`reccat-Name` ASC";
        $result = $conn->query($sql);

        if ($result && $result->num_rows > 0) {
            echo '<div class="category-grid">';
            while ($row = $result->fetch_assoc()) {
                echo '<a class="cl-card category-card" href="/cl-test/invtest/ritem.php?reccat-Id=' . rawurlencode($row['id']) . '">';
                echo '<span class="card-icon" aria-hidden="true">' . clIcon('whisk') . '</span>';
                echo '<div class="card-info">';
                echo '<h2>' . htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') . '</h2>';
                $itemCount = (int)$row['item_count'];
                echo '<span class="card-count">' . $itemCount . ' ' . ($itemCount === 1 ? 'item' : 'items') . '</span>';
                echo '</div>';
                echo '</a>';
            }
            echo '</div>';
        } else {
            echo '<div class="cl-card cl-empty"><strong>No categories found</strong>There are no recipe categories yet.</div>';
        }
        ?>
    </main>
</body>
</html>
