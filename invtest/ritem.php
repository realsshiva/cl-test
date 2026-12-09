<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';

// Accept category id as string (reccat-Id is varchar in your schema)
$rcategoryId = isset($_GET['reccat-Id']) ? $_GET['reccat-Id'] : '';
$canManageInventory = invtestCanManageInventory();

// Handle form submission to add a new item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_item') {
    invtestRequireStaff();
    $newrId = isset($_POST['rec-Id']) ? trim($_POST['rec-Id']) : '';
    $newrCat = isset($_POST['reccat-Id']) ? trim($_POST['reccat-Id']) : '';
    $newrName = isset($_POST['rec-Name']) ? trim($_POST['rec-Name']) : '';

    if ($newrId !== '' && $newrCat !== '' && $newrName !== '') {
        $ins = $conn->prepare('INSERT INTO `m22-recipe_master` (`rec-Id`,`reccat-Id`,`rec-Name`) VALUES (?,?,?)');
        $ins->bind_param('sss', $newrId, $newrCat, $newrName);
        $ins->execute();
        $ins->close();

        // Redirect to avoid resubmission and keep URL with category
        $redirect = '/cl-test/invtest/ritem.php';
        if ($newrCat !== '') {
            $redirect .= '?reccat-Id=' . urlencode($newrCat);
        }
        header('Location: ' . $redirect);
        exit;
    }
}

$rcategoryName = '';
if ($rcategoryId !== '') {
    $stmt = $conn->prepare('SELECT `reccat-Name` FROM `m2-recipe_category` WHERE `reccat-Id` = ? LIMIT 1');
    $stmt->bind_param('s', $rcategoryId);
    $stmt->execute();
    $stmt->bind_result($rcategoryName);
    $stmt->fetch();
    $stmt->close();
}

$recipes = [];
if ($rcategoryId !== '') {
    $q = $conn->prepare('SELECT `rec-Id`,`rec-Name`,`rec-PhotoPath` FROM `m22-recipe_master` WHERE `reccat-Id` = ? ORDER BY `rec-Name` ASC');
    $q->bind_param('s', $rcategoryId);
    $q->execute();
    $res = $q->get_result();
    while ($row = $res->fetch_assoc()) {
        $recipes[] = $row;
    }
    $q->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($rcategoryName ?: 'Items', ENT_QUOTES, 'UTF-8'); ?> · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        /* Photo cards: the recipe's photo on top (a whisk when it has none), its name below. */
        .recipe-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 14px; }
        .cl-card.recipe-card { display: flex; flex-direction: column; align-items: stretch; gap: 0; min-width: 0; padding: 0; overflow: hidden; }
        .recipe-image { display: grid; place-items: center; aspect-ratio: 4 / 3; background: var(--cl-accent-soft); color: var(--cl-accent); }
        .recipe-image img { display: block; width: 100%; height: 100%; object-fit: cover; }
        .recipe-image .cl-icon { width: 34px; height: 34px; opacity: .6; }
        .recipe-name { min-width: 0; padding: 12px 14px 14px; color: var(--cl-ink); font-weight: 600; line-height: 1.3; overflow-wrap: anywhere; }
        button.add-card { height: auto; border: 1px dashed var(--cl-border-strong); background: var(--cl-surface-2); box-shadow: none; font-weight: 600; text-align: left; white-space: normal; }
        button.add-card:hover:not(:disabled) { border-color: var(--cl-accent); background: var(--cl-accent-soft); }
        .add-card .recipe-image { background: var(--cl-surface); border-bottom: 1px dashed var(--cl-border-strong); }
        .add-card .recipe-name { color: var(--cl-text-2); }
        .dialog-title { margin: 0 0 16px; }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <?= clCrumbs([['Recipes', '/cl-test/invtest/rcategory.php'], [$rcategoryName ?: 'Items']]) ?>
                <h1 class="cl-title"><?php echo htmlspecialchars($rcategoryName ?: 'Items', ENT_QUOTES, 'UTF-8'); ?></h1>
                <p class="cl-subtitle">Pick a recipe to see its variants and ingredients.</p>
            </div>
        </header>

        <?php if ($rcategoryId !== ''): ?>
            <?php if (!$recipes): ?><p class="cl-alert cl-alert-info">No items found for this category.</p><?php endif; ?>
            <div class="recipe-grid">
                <?php foreach ($recipes as $recipe): ?>
                    <a class="cl-card recipe-card" href="/cl-test/invtest/rmaster.php?rec-Id=<?= rawurlencode($recipe['rec-Id']) ?>">
                        <?php $photoUrl = invtestRecipePhotoUrl($recipe['rec-PhotoPath'] ?? null); ?>
                        <span class="recipe-image" aria-hidden="true"><?php if ($photoUrl !== ''): ?><img src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy"><?php else: ?><?= clIcon('whisk') ?><?php endif; ?></span>
                        <span class="recipe-name"><?= htmlspecialchars($recipe['rec-Name'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                <?php endforeach; ?>
                <button id="addBtn" class="cl-card recipe-card add-card" type="button" <?= $canManageInventory ? '' : 'disabled title="Only owners and admins can manage recipes."' ?>>
                    <span class="recipe-image" aria-hidden="true"><?= clIcon('plus') ?></span>
                    <span class="recipe-name">Add recipe</span>
                </button>
            </div>
        <?php else: ?>
            <p class="cl-alert cl-alert-danger">Invalid category.</p>
        <?php endif; ?>
    </main>

    <dialog id="modal" class="cl-dialog" aria-labelledby="modal-title">
        <h2 id="modal-title" class="dialog-title">Add item</h2>
        <form method="post" action="/cl-test/invtest/ritem.php">
            <input type="hidden" name="action" value="add_item">
            <div class="cl-field">
                <label for="rec-Id">Item ID</label>
                <input type="text" id="rec-Id" name="rec-Id" required>
            </div>
            <div class="cl-field">
                <label for="reccat-Id">Category</label>
                <select id="reccat-Id" name="reccat-Id" required>
                    <?php
                    // populate categories for dropdown
                    $rcats = $conn->query('SELECT `reccat-Id` AS id, `reccat-Name` AS name FROM `m2-recipe_category`');
                    if ($rcats) {
                        while ($rc = $rcats->fetch_assoc()) {
                            $sel = ($rcategoryId === $rc['id']) ? ' selected' : '';
                            echo '<option value="' . htmlspecialchars($rc['id'], ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($rc['name'], ENT_QUOTES, 'UTF-8') . '</option>';
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="cl-field">
                <label for="rec-Name">Name</label>
                <input type="text" id="rec-Name" name="rec-Name" required>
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
