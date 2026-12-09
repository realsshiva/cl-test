<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';

// Accept category id as string (ingcat-Id is varchar in your schema)
$categoryId = isset($_GET['ingcat-Id']) ? $_GET['ingcat-Id'] : '';
$canManageInventory = invtestCanManageInventory();

function itemUnitFactor(string $unit): float
{
    return in_array(strtolower(trim($unit)), ['kg', 'l'], true) ? 1000.0 : 1.0;
}

// Handle form submission to add a new item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_item') {
    invtestRequireStaff();
    $newId = isset($_POST['ingmaster-Id']) ? trim($_POST['ingmaster-Id']) : '';
    $newCat = isset($_POST['ingcat-Id']) ? trim($_POST['ingcat-Id']) : '';
    $newName = isset($_POST['ingmaster-Name']) ? trim($_POST['ingmaster-Name']) : '';
    $newUnit = isset($_POST['ingmaster-UnitType']) ? trim($_POST['ingmaster-UnitType']) : '';
    $newThreshold = isset($_POST['ingmaster-Threshold']) ? trim($_POST['ingmaster-Threshold']) : '';

    if ($newId !== '' && $newCat !== '' && $newName !== '') {
        $ins = $conn->prepare('INSERT INTO `m11-ingredient_master` (`ingmaster-Id`,`ingcat-Id`,`ingmaster-Name`,`ingmaster-UnitType`,`ingmaster-Threshold`) VALUES (?,?,?,?,?)');
        $ins->bind_param('sssss', $newId, $newCat, $newName, $newUnit, $newThreshold);
        $ins->execute();
        $ins->close();

        // Redirect to avoid resubmission and keep URL with category
        $redirect = '/cl-test/invtest/item.php';
        if ($newCat !== '') {
            $redirect .= '?ingcat-Id=' . urlencode($newCat);
        }
        header('Location: ' . $redirect);
        exit;
    }
}

$categoryName = '';
if ($categoryId !== '') {
    $stmt = $conn->prepare('SELECT `ingcat-Name` FROM `m1-ingredient_category` WHERE `ingcat-Id` = ? LIMIT 1');
    $stmt->bind_param('s', $categoryId);
    $stmt->execute();
    $stmt->bind_result($categoryName);
    $stmt->fetch();
    $stmt->close();
}

$items = [];
if ($categoryId !== '') {
    $q = $conn->prepare(
        'SELECT im.`ingmaster-Id` AS id, im.`ingmaster-Name` AS name,
                im.`ingmaster-UnitType` AS master_unit, im.`ingmaster-Threshold` AS threshold,
                ii.`ing-StockQty` AS stock_quantity, ii.`ing-UnitType` AS stock_unit
         FROM `m11-ingredient_master` im
         LEFT JOIN `m111-ingredient_item` ii
                ON ii.`ingmaster-Id` = im.`ingmaster-Id`
               AND ii.`ing-StockQty` > 0
               AND ii.`ing-ExpiryDate` > CURDATE()
         WHERE im.`ingcat-Id` = ?
         ORDER BY im.`ingmaster-Name` ASC'
    );
    $q->bind_param('s', $categoryId);
    $q->execute();
    $res = $q->get_result();

    while ($row = $res->fetch_assoc()) {
        $id = (string)$row['id'];
        if (!isset($items[$id])) {
            $items[$id] = [
                'id' => $id,
                'name' => (string)$row['name'],
                'master_unit' => (string)$row['master_unit'],
                'threshold' => (float)$row['threshold'],
                'stock' => 0.0,
            ];
        }
        if ($row['stock_quantity'] !== null) {
            $items[$id]['stock'] += (float)$row['stock_quantity'] * itemUnitFactor((string)$row['stock_unit']);
        }
    }
    $q->close();

    foreach ($items as &$item) {
        $threshold = $item['threshold'] * itemUnitFactor($item['master_unit']);
        $item['status'] = $item['stock'] <= 0.0
            ? 'Out of stock'
            : ($item['stock'] <= $threshold ? 'Low' : 'OK');
    }
    unset($item);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($categoryName ?: 'Items', ENT_QUOTES, 'UTF-8'); ?> · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .item-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px; }
        .cl-card.item-card { display: flex; flex-direction: column; gap: 12px; min-height: 112px; padding: 16px 18px; }
        .item-card .card-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .item-card .card-icon { display: grid; flex: 0 0 38px; place-items: center; width: 38px; height: 38px; border-radius: 10px; background: var(--cl-accent-soft); color: var(--cl-accent); }
        .item-card h3 { margin: 0; font-size: 1.02rem; overflow-wrap: anywhere; }
        button.add-card { align-items: stretch; justify-content: flex-start; height: auto; border: 1px dashed var(--cl-border-strong); background: var(--cl-surface-2); box-shadow: none; color: var(--cl-text-2); font-weight: 600; text-align: left; white-space: normal; }
        button.add-card:hover:not(:disabled) { border-color: var(--cl-accent); background: var(--cl-accent-soft); color: var(--cl-accent-dark); }
        .add-card .card-icon { background: var(--cl-surface); }
        .add-card h3 { color: inherit; }
        .dialog-title { margin: 0 0 16px; }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <?= clCrumbs([['Raw Ingredients', '/cl-test/invtest/category.php'], [$categoryName ?: 'Items']]) ?>
                <h1 class="cl-title"><?php echo htmlspecialchars($categoryName ?: 'Items', ENT_QUOTES, 'UTF-8'); ?></h1>
                <p class="cl-subtitle">Pick an ingredient to see its stock batches.</p>
            </div>
        </header>

        <?php if ($categoryId !== ''): ?>
            <?php if (!$items): ?>
                <p class="cl-alert cl-alert-info">No items found for this category.</p>
            <?php endif; ?>
            <div class="item-grid">
                <?php foreach ($items as $item): ?>
                    <?php $statusClass = $item['status'] === 'OK' ? 'cl-tag-success' : ($item['status'] === 'Low' ? 'cl-tag-warning' : 'cl-tag-danger'); ?>
                    <a class="cl-card item-card" href="/cl-test/invtest/master.php?ingmaster-Id=<?= rawurlencode($item['id']) ?>">
                        <span class="card-top">
                            <span class="card-icon" aria-hidden="true"><?= clIcon('box') ?></span>
                            <span class="cl-tag <?= $statusClass ?>"><?= htmlspecialchars($item['status'], ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                        <h3><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                    </a>
                <?php endforeach; ?>
                <button id="addBtn" class="cl-card item-card add-card" type="button" <?= $canManageInventory ? '' : 'disabled title="Only owners and admins can add ingredients."' ?>>
                    <span class="card-top">
                        <span class="card-icon" aria-hidden="true"><?= clIcon('plus') ?></span>
                    </span>
                    <h3>Add item</h3>
                </button>
            </div>
        <?php else: ?>
            <p class="cl-alert cl-alert-danger">Invalid category.</p>
        <?php endif; ?>
    </main>

    <dialog id="modal" class="cl-dialog" aria-labelledby="modal-title">
        <h2 id="modal-title" class="dialog-title">Add item</h2>
        <form method="post" action="/cl-test/invtest/item.php">
            <input type="hidden" name="action" value="add_item">
            <div class="cl-field">
                <label for="ingmaster-Id">Item ID</label>
                <input type="text" id="ingmaster-Id" name="ingmaster-Id" required>
            </div>
            <div class="cl-field">
                <label for="ingcat-Id">Category</label>
                <select id="ingcat-Id" name="ingcat-Id" required>
                    <?php
                    // populate categories for dropdown
                    $cats = $conn->query('SELECT `ingcat-Id` AS id, `ingcat-Name` AS name FROM `m1-ingredient_category`');
                    if ($cats) {
                        while ($c = $cats->fetch_assoc()) {
                            $sel = ($c['id'] === $categoryId) ? ' selected' : '';
                            echo '<option value="' . htmlspecialchars($c['id'], ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') . '</option>';
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="cl-field">
                <label for="ingmaster-Name">Name</label>
                <input type="text" id="ingmaster-Name" name="ingmaster-Name" required>
            </div>
            <div class="cl-field">
                <label for="ingmaster-UnitType">Unit type</label>
                <select id="ingmaster-UnitType" name="ingmaster-UnitType">
                    <option value="g">g</option>
                    <option value="kg">kg</option>
                    <option value="mL">mL</option>
                    <option value="L">L</option>
                    <option value="pcs">pcs</option>
                </select>
            </div>
            <div class="cl-field">
                <label for="ingmaster-Threshold">Threshold</label>
                <input type="text" id="ingmaster-Threshold" name="ingmaster-Threshold">
            </div>
            <div class="cl-dialog-actions">
                <button type="button" id="cancelBtn" class="cl-btn cl-btn-secondary">Cancel</button>
                <button type="submit" class="cl-btn cl-btn-primary" <?= $canManageInventory ? '' : 'disabled' ?>>Save</button>
            </div>
        </form>
    </dialog>

    <script>
        const addBtn = document.getElementById('addBtn');
        const modal = document.getElementById('modal');
        const cancelBtn = document.getElementById('cancelBtn');
        if (addBtn) addBtn.addEventListener('click', () => modal.showModal());
        cancelBtn.addEventListener('click', () => modal.close());
        // Clicking the backdrop (outside the dialog box) closes it, as the old overlay did.
        modal.addEventListener('click', (e) => {
            const box = modal.getBoundingClientRect();
            const outside = e.clientX < box.left || e.clientX > box.right || e.clientY < box.top || e.clientY > box.bottom;
            if (e.target === modal && outside) modal.close();
        });
    </script>
</body>
</html>
