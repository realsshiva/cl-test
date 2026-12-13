<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/history_log.php';

$ingmasterId = isset($_GET['ingmaster-Id']) ? $_GET['ingmaster-Id'] : '';
$canManageInventory = invtestCanManageInventory();

function toBaseQuantity(float $quantity, string $unit): float
{
    switch ($unit) {
        case 'kg': return $quantity * 1000.0;
        case 'g': return $quantity;
        case 'L': return $quantity * 1000.0;
        case 'mL': return $quantity;
        case 'pcs': return $quantity;
    }
    return $quantity;
}

function formatPeso(float $amount): string
{
    if ($amount > 0 && $amount < 1) {
        // Very small unit prices (₱0.2194 per mL) keep up to 4 decimals, at least 2.
        $text = rtrim(number_format($amount, 4), '0');
        return '₱' . (strlen(substr(strrchr($text, '.'), 1)) < 2 ? number_format($amount, 2) : $text);
    }
    return '₱' . number_format($amount, 2);
}

function formatQuantity($quantity): string
{
    return rtrim(rtrim(number_format((float)$quantity, 2, '.', ','), '0'), '.');
}

function formatStock(float $baseQuantity, string $unitType): string
{
    if ($unitType === 'g' || $unitType === 'kg') {
        if ($baseQuantity >= 1000.0) {
            return round($baseQuantity / 1000.0, 2) . ' kg';
        }
        return round($baseQuantity, 2) . ' g';
    }

    if ($unitType === 'mL' || $unitType === 'L') {
        if ($baseQuantity >= 1000.0) {
            return round($baseQuantity / 1000.0, 2) . ' L';
        }
        return round($baseQuantity, 2) . ' mL';
    }

    if ($unitType === 'pcs') {
        $count = round($baseQuantity);
        return $count === 1 ? '1 pc' : $count . ' pcs';
    }

    return round($baseQuantity, 2) . ' ' . $unitType;
}

function thresholdBase(float $threshold, string $unitType): float
{
    switch ($unitType) {
        case 'kg': return $threshold * 1000.0;
        case 'g': return $threshold;
        case 'L': return $threshold * 1000.0;
        case 'mL': return $threshold;
        case 'pcs': return $threshold;
    }
    return $threshold;
}

function convertQuantityToBatchUnit(float $quantity, string $fromUnit, string $batchUnit): float
{
    if ($fromUnit === $batchUnit) {
        return $quantity;
    }

    $massUnits = ['g', 'kg'];
    $volumeUnits = ['mL', 'L'];

    if (in_array($fromUnit, $massUnits, true) && in_array($batchUnit, $massUnits, true)) {
        if ($fromUnit === 'kg') {
            $quantity *= 1000.0;
        }
        if ($batchUnit === 'kg') {
            $quantity /= 1000.0;
        }
        return $quantity;
    }

    if (in_array($fromUnit, $volumeUnits, true) && in_array($batchUnit, $volumeUnits, true)) {
        if ($fromUnit === 'L') {
            $quantity *= 1000.0;
        }
        if ($batchUnit === 'L') {
            $quantity /= 1000.0;
        }
        return $quantity;
    }

    return $quantity;
}

function unitsAreConvertible(string $fromUnit, string $toUnit): bool
{
    foreach ([['g', 'kg'], ['mL', 'L'], ['pcs']] as $family) {
        if (in_array($fromUnit, $family, true) && in_array($toUnit, $family, true)) {
            return true;
        }
    }
    return false;
}

// Reasons offered in the Edit stock dialog, by direction of the change.
function editStockReasons(): array
{
    return [
        'add' => ['Recount', 'Wrong entry', 'Returned to stock'],
        'less' => ['Recount', 'Wrong entry', 'Spoiled/Damaged'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    invtestRequireStaff();
    if ($_POST['action'] === 'stock_in' && $ingmasterId !== '') {
        $brand = trim($_POST['ing-Brand'] ?? '');
        $unit = trim($_POST['ing-UnitType'] ?? '');
        $qty = trim($_POST['ing-StockQty'] ?? '');
        $price = trim($_POST['ing-Price'] ?? '');
        $expiry = trim($_POST['ing-ExpiryDate'] ?? '');

        if ($brand !== '' && $unit !== '' && $qty !== '' && $expiry !== '') {
            $insert = $conn->prepare('INSERT INTO `m111-ingredient_item` (`ingmaster-Id`,`ing-Brand`,`ing-UnitType`,`ing-OriginalQty`,`ing-StockQty`,`ing-Price`,`ing-ExpiryDate`) VALUES (?,?,?,?,?,?,?)');
            $insert->bind_param('sssddds', $ingmasterId, $brand, $unit, $qty, $qty, $price, $expiry);
            $insert->execute();
            recordHistory($conn, (int)$conn->insert_id, null, null, null, 'Stock In Ingredients', 'Raw Ingredients');
            $insert->close();
        }
    }

    if ($_POST['action'] === 'stock_out' && !empty($_POST['ing-Id'])) {
        $stockId = trim($_POST['ing-Id']);
        $removeQty = floatval($_POST['outQty'] ?? 0);
        $removeUnit = trim($_POST['outUnit'] ?? '');
        if ($removeQty > 0 && $removeUnit !== '') {
            $stmt = $conn->prepare('SELECT `ing-StockQty`,`ing-UnitType` FROM `m111-ingredient_item` WHERE `ing-Id` = ? LIMIT 1');
            $stmt->bind_param('i', $stockId);
            $stmt->execute();
            $stmt->bind_result($currentQty, $batchUnit);
            if ($stmt->fetch()) {
                $stmt->close();
                $qtyToRemove = convertQuantityToBatchUnit($removeQty, $removeUnit, $batchUnit);
                $updatedQty = max(0.0, $currentQty - $qtyToRemove);

                $update = $conn->prepare('UPDATE `m111-ingredient_item` SET `ing-StockQty` = ? WHERE `ing-Id` = ?');
                $update->bind_param('di', $updatedQty, $stockId);
                $update->execute();
                if ($update->affected_rows > 0) {
                    recordHistory($conn, (int)$stockId, null, null, null, 'Stock Out Ingredients', 'Raw Ingredients');
                }
                $update->close();

                // Future feature: insert waste log here when the item is removed from stock
                // INSERT INTO waste_log (ing-Id, reason, qty, date) VALUES (?, ?, ?, ?);
            } else {
                $stmt->close();
            }
        }
    }

    // Edit stock: correct one stock entry up or down, with the reason kept in History.
    if ($_POST['action'] === 'edit_stock' && $ingmasterId !== '' && !empty($_POST['ing-Id'])) {
        $stockId = (int)$_POST['ing-Id'];
        $direction = $_POST['editDirection'] ?? '';
        $changeQty = floatval($_POST['editQty'] ?? 0);
        $changeUnit = trim($_POST['editUnit'] ?? '');
        $reason = trim($_POST['editReason'] ?? '');
        $reasons = editStockReasons();

        if ($changeQty > 0 && isset($reasons[$direction]) && in_array($reason, $reasons[$direction], true)) {
            $stmt = $conn->prepare('SELECT `ing-StockQty`,`ing-UnitType` FROM `m111-ingredient_item` WHERE `ing-Id` = ? AND `ingmaster-Id` = ? LIMIT 1');
            $stmt->bind_param('is', $stockId, $ingmasterId);
            $stmt->execute();
            $stmt->bind_result($currentQty, $batchUnit);
            $found = $stmt->fetch();
            $stmt->close();

            if ($found && unitsAreConvertible($changeUnit, $batchUnit)) {
                $currentQty = (float)$currentQty;
                $change = round(convertQuantityToBatchUnit($changeQty, $changeUnit, $batchUnit), 2);
                $updatedQty = $direction === 'add'
                    ? round($currentQty + $change, 2)
                    : max(0.0, round($currentQty - $change, 2));
                $applied = round(abs($updatedQty - $currentQty), 2);

                // ing-StockQty is decimal(10,2).
                if ($applied > 0 && $updatedQty <= 99999999.99) {
                    $update = $conn->prepare('UPDATE `m111-ingredient_item` SET `ing-StockQty` = ? WHERE `ing-Id` = ?');
                    $update->bind_param('di', $updatedQty, $stockId);
                    $update->execute();
                    if ($update->affected_rows > 0) {
                        $historyAction = sprintf(
                            'Edit Stock Ingredients (%s%s %s, %s)',
                            $direction === 'add' ? '+' : '-',
                            formatQuantity($applied),
                            $batchUnit,
                            $reason
                        );
                        recordHistory($conn, $stockId, null, null, null, $historyAction, 'Raw Ingredients');
                    }
                    $update->close();
                }
            }
        }
    }

    $redirect = '/cl-test/invtest/master.php';
    if ($ingmasterId !== '') {
        $redirect .= '?ingmaster-Id=' . urlencode($ingmasterId);
        $returnPage = filter_var($_GET['page'] ?? null, FILTER_VALIDATE_INT);
        if ($returnPage !== false && $returnPage !== null && $returnPage > 1) {
            $redirect .= '&page=' . $returnPage;
        }
    }
    header('Location: ' . $redirect);
    exit;
}

$masterName = '';
$masterUnitType = '';
$masterThreshold = 0.0;
$masterCategory = '';

if ($ingmasterId !== '') {
    $stmt = $conn->prepare('SELECT `ingmaster-Name`,`ingmaster-UnitType`,`ingmaster-Threshold`,`ingcat-Id` FROM `m11-ingredient_master` WHERE `ingmaster-Id` = ? LIMIT 1');
    $stmt->bind_param('s', $ingmasterId);
    $stmt->execute();
    $stmt->bind_result($masterName, $masterUnitType, $masterThreshold, $masterCategory);
    $stmt->fetch();
    $stmt->close();
}

// Category name for the breadcrumb trail.
$masterCategoryName = '';
if ($masterCategory !== '' && $masterCategory !== null) {
    $stmt = $conn->prepare('SELECT `ingcat-Name` FROM `m1-ingredient_category` WHERE `ingcat-Id` = ? LIMIT 1');
    $stmt->bind_param('s', $masterCategory);
    $stmt->execute();
    $stmt->bind_result($masterCategoryName);
    $stmt->fetch();
    $stmt->close();
}

$activeItems = [];
$totalBase = 0.0;
$status = 'Out Of Stock';
$summaryUnit = $masterUnitType ?: 'pcs';
$summaryTotal = '0';

if ($ingmasterId !== '' && $masterName !== '') {
    $today = new DateTimeImmutable('today');
    $query = $conn->prepare('SELECT `ing-Id`,`ing-Brand`,`ing-UnitType`,`ing-OriginalQty`,`ing-StockQty`,`ing-Price`,`ing-ExpiryDate` FROM `m111-ingredient_item` WHERE `ingmaster-Id` = ? AND `ing-StockQty` > 0 AND `ing-ExpiryDate` > CURDATE() ORDER BY `ing-ExpiryDate` ASC');
    $query->bind_param('s', $ingmasterId);
    $query->execute();
    $result = $query->get_result();

    while ($row = $result->fetch_assoc()) {
        $expiry = DateTimeImmutable::createFromFormat('Y-m-d', $row['ing-ExpiryDate']);
        $days = $expiry && $expiry >= $today ? (int)$today->diff($expiry)->format('%a') : -1;
        $condition = 'good';
        if ($days <= 0) {
            continue; // hide expired and same-day expiry
        }
        if ($days <= 7) {
            $condition = 'near-expiry';
        }

        $baseQty = toBaseQuantity((float)$row['ing-StockQty'], $row['ing-UnitType']);
        if (in_array($row['ing-UnitType'], ['g', 'kg', 'mL', 'L', 'pcs'], true)) {
            $totalBase += $baseQty;
        }

        // ing-Price is the total paid for the whole batch (ing-OriginalQty), as the recipe costs use it.
        $originalQty = (float)$row['ing-OriginalQty'];
        $unitPrice = $originalQty > 0 ? (float)$row['ing-Price'] / $originalQty : null;

        $activeItems[] = [
            'id' => $row['ing-Id'],
            'brand' => $row['ing-Brand'],
            'unit' => $row['ing-UnitType'],
            'qty' => $row['ing-StockQty'],
            'original' => $row['ing-OriginalQty'],
            'price' => $row['ing-Price'],
            'unitPrice' => $unitPrice,
            'valueLeft' => $unitPrice === null ? null : $unitPrice * (float)$row['ing-StockQty'],
            'expiry' => $row['ing-ExpiryDate'],
            'condition' => $condition,
        ];
    }
    $query->close();

    $baseThreshold = thresholdBase((float)$masterThreshold, $masterUnitType);
    $summaryTotal = formatStock($totalBase, $masterUnitType);

    if ($totalBase <= 0.0) {
        $status = 'Out Of Stock';
    } elseif ($totalBase <= $baseThreshold) {
        $status = 'Low';
    } else {
        $status = 'OK';
    }
}

$rowsPerPage = 10;
$requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$currentPage = $requestedPage !== false && $requestedPage > 0 ? $requestedPage : 1;
$totalRows = count($activeItems);
$totalPages = max(1, (int)ceil($totalRows / $rowsPerPage));
$currentPage = min($currentPage, $totalPages);
$pageItems = array_slice($activeItems, ($currentPage - 1) * $rowsPerPage, $rowsPerPage);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($masterName ?: 'ingmaster-Id', ENT_QUOTES, 'UTF-8'); ?> · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .cl-table .cl-num { text-align: right; }
        .summary { margin-bottom: 24px; }
        .summary .cl-kpi-value { font-size: 1.5rem; }
        .summary .cl-kpi-value .cl-tag { font-size: .9rem; padding: 5px 12px; letter-spacing: 0; }
        .pagination { display: flex; justify-content: center; align-items: center; gap: 14px; padding: 12px 16px; border-top: 1px solid var(--cl-border); color: var(--cl-muted); font-size: .9rem; }
        .dialog-title { margin: 0 0 16px; }
        .batch-note { display: block; margin-top: 2px; color: var(--cl-muted); font-size: .8rem; font-weight: 400; }
        #stockPriceHint { margin-top: 6px; }
        .available-value { min-height: 38px; padding: 8px 11px; border: 1px solid var(--cl-border); border-radius: 10px; background: var(--cl-surface-2); color: var(--cl-text-2); }
        .edit-direction { align-self: flex-start; }
        .edit-amount { display: grid; grid-template-columns: minmax(0, 1fr) 120px; gap: 10px; }
        .edit-amount .cl-field { margin-bottom: 6px; }
        #editPreview { margin-bottom: 14px; min-height: 1.2em; }
        #editPreview strong { color: var(--cl-ink); }
    </style>
</head>
<body>
    <?php include 'nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <?= clCrumbs([
                    ['Raw Ingredients', '/cl-test/invtest/category.php'],
                    [$masterCategoryName ?: (string) $masterCategory, '/cl-test/invtest/item.php?ingcat-Id=' . urlencode((string) $masterCategory)],
                    [$masterName ?: 'Master Item'],
                ]) ?>
                <h1 class="cl-title"><?php echo htmlspecialchars($masterName ?: 'Master Item', ENT_QUOTES, 'UTF-8'); ?></h1>
                <p class="cl-subtitle">Stock batches of this ingredient by brand, with price and expiry.</p>
            </div>
        </header>

        <?php $statusTone = ['OK' => 'cl-tag-success', 'Low' => 'cl-tag-warning'][$status] ?? 'cl-tag-danger'; ?>
        <div class="summary cl-grid cl-grid-3">
            <div class="cl-kpi">
                <p class="cl-kpi-label">Total stock</p>
                <p class="cl-kpi-value"><?php echo htmlspecialchars($summaryTotal, ENT_QUOTES, 'UTF-8'); ?></p>
                <span class="cl-kpi-icon"><?= clIcon('box') ?></span>
            </div>
            <div class="cl-kpi">
                <p class="cl-kpi-label">Unit type</p>
                <p class="cl-kpi-value"><?php echo htmlspecialchars($masterUnitType ?: '-', ENT_QUOTES, 'UTF-8'); ?></p>
                <span class="cl-kpi-icon"><?= clIcon('switch') ?></span>
            </div>
            <div class="cl-kpi">
                <p class="cl-kpi-label">Status</p>
                <p class="cl-kpi-value"><span class="cl-tag <?= $statusTone ?>"><?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?></span></p>
                <span class="cl-kpi-icon"><?= clIcon('chart') ?></span>
            </div>
        </div>

        <section class="cl-card cl-card-flush">
            <div class="cl-card-header">
                <h2 class="cl-card-title">Product stock list</h2>
                <div class="cl-row">
                    <button class="cl-btn cl-btn-primary" type="button" id="openStockIn" <?= $canManageInventory ? '' : 'disabled title="Only owners and admins can stock in ingredients."' ?>><?= clIcon('plus') ?> Stock in</button>
                    <button class="cl-btn cl-btn-secondary" type="button" id="openStockOut" <?= $canManageInventory ? '' : 'disabled title="Only owners and admins can stock out ingredients."' ?>>Stock out</button>
                </div>
            </div>

            <?php if ($ingmasterId === '' || $masterName === ''): ?>
                <div class="cl-card-body"><p class="cl-alert cl-alert-danger" style="margin:0">Invalid item selected.</p></div>
            <?php else: ?>
                <div class="cl-table-wrap">
                    <table class="cl-table">
                        <thead>
                            <tr>
                                <th>Brand</th>
                                <th class="cl-num">Qty</th>
                                <th class="cl-num">Unit price</th>
                                <th class="cl-num">Value left</th>
                                <th>Expiry</th>
                                <th>Condition</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($activeItems) === 0): ?>
                                <tr><td colspan="7" class="cl-empty"><strong>No active stock</strong>No active stock for this item.</td></tr>
                            <?php else: ?>
                                <?php foreach ($pageItems as $item): ?>
                                    <tr>
                                        <td class="cl-strong"><?php echo htmlspecialchars($item['brand'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="cl-num"><?php echo htmlspecialchars($item['qty'] . ' ' . $item['unit'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="cl-num"><?php echo $item['unitPrice'] === null ? '-' : htmlspecialchars(formatPeso($item['unitPrice']) . ' / ' . $item['unit'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="cl-num">
                                            <?php echo $item['valueLeft'] === null ? '-' : htmlspecialchars(formatPeso($item['valueLeft']), ENT_QUOTES, 'UTF-8'); ?>
                                            <span class="batch-note"><?php echo htmlspecialchars('Bought ' . formatQuantity($item['original']) . ' ' . $item['unit'] . ' for ' . formatPeso((float)$item['price']), ENT_QUOTES, 'UTF-8'); ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($item['expiry'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <span class="cl-tag <?php echo $item['condition'] === 'near-expiry' ? 'cl-tag-warning' : 'cl-tag-success'; ?>"><?php echo htmlspecialchars($item['condition'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        </td>
                                        <td>
                                            <button class="cl-btn cl-btn-secondary cl-btn-sm edit-row" type="button"
                                                <?= $canManageInventory ? '' : 'disabled title="Only owners and admins can edit ingredient stock."' ?>
                                                data-stock-id="<?php echo (int)$item['id']; ?>"
                                                data-brand="<?php echo htmlspecialchars($item['brand'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-qty="<?php echo htmlspecialchars($item['qty'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-unit="<?php echo htmlspecialchars($item['unit'], ENT_QUOTES, 'UTF-8'); ?>"
                                            >Edit</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($totalPages > 1): ?>
                    <nav class="pagination" aria-label="Stock list pagination">
                        <?php if ($currentPage > 1): ?>
                            <a class="cl-btn cl-btn-secondary cl-btn-sm" href="/cl-test/invtest/master.php?ingmaster-Id=<?= rawurlencode($ingmasterId) ?>&amp;page=<?= $currentPage - 1 ?>">Previous</a>
                        <?php endif; ?>
                        <span>Page <?= $currentPage ?> of <?= $totalPages ?></span>
                        <?php if ($currentPage < $totalPages): ?>
                            <a class="cl-btn cl-btn-secondary cl-btn-sm" href="/cl-test/invtest/master.php?ingmaster-Id=<?= rawurlencode($ingmasterId) ?>&amp;page=<?= $currentPage + 1 ?>">Next</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <dialog id="stockInModal" class="cl-dialog" aria-labelledby="stockInTitle">
        <h2 id="stockInTitle" class="dialog-title">Stock in</h2>
        <form method="post" action="/cl-test/invtest/master.php?ingmaster-Id=<?php echo urlencode($ingmasterId); ?>">
            <input type="hidden" name="action" value="stock_in">
            <div class="cl-field"><label for="stockBrand">Brand</label><input id="stockBrand" name="ing-Brand" type="text" required></div>
            <div class="cl-field"><label for="stockUnit">Unit type</label><select id="stockUnit" name="ing-UnitType" required><option value="g">g</option><option value="kg">kg</option><option value="mL">mL</option><option value="L">L</option><option value="pcs">pcs</option></select></div>
            <div class="cl-field"><label for="stockQty">Quantity</label><input id="stockQty" name="ing-StockQty" type="number" min="0.01" step="0.01" required></div>
            <div class="cl-field">
                <label for="stockPrice">Total price paid (₱)</label>
                <input id="stockPrice" name="ing-Price" type="number" min="0" step="0.01" required aria-describedby="stockPriceHint">
                <p class="cl-hint" id="stockPriceHint" aria-live="polite">The whole amount on the receipt for this quantity, not the price per unit.</p>
            </div>
            <div class="cl-field"><label for="stockExpiry">Expiry date</label><input id="stockExpiry" name="ing-ExpiryDate" type="date" required></div>
            <div class="cl-dialog-actions"><button type="button" class="cl-btn cl-btn-secondary" data-close="stockInModal">Cancel</button><button type="submit" class="cl-btn cl-btn-primary" <?= $canManageInventory ? '' : 'disabled' ?>>Add</button></div>
        </form>
    </dialog>

    <dialog id="stockOutModal" class="cl-dialog" aria-labelledby="stockOutTitle">
        <h2 id="stockOutTitle" class="dialog-title">Stock out</h2>
        <form method="post" action="/cl-test/invtest/master.php?ingmaster-Id=<?php echo urlencode($ingmasterId); ?>">
            <input type="hidden" name="action" value="stock_out">
            <input type="hidden" id="outStockId" name="ing-Id" value="">
            <div class="cl-field"><label for="outBrand">Brand</label><select id="outBrand" name="outBrand" required><option value="">Select brand</option></select></div>
            <div class="cl-field"><label for="outBatch">Stock entry</label><select id="outBatch" name="outBatch" required><option value="">Select stock entry</option></select></div>
            <div class="cl-field"><span class="cl-label">Available</span><div id="outAvailable" class="available-value"></div></div>
            <div class="cl-field"><label for="outQty">Quantity</label><input id="outQty" name="outQty" type="number" step="0.01" required></div>
            <div class="cl-field"><label for="outUnit">Unit</label><select id="outUnit" name="outUnit" required><option value="g">g</option><option value="kg">kg</option><option value="mL">mL</option><option value="L">L</option><option value="pcs">pcs</option></select></div>
            <div class="cl-field"><label for="outDate">Date</label><input id="outDate" name="outDate" type="date" required></div>
            <div class="cl-field"><label for="outReason">Reason</label><select id="outReason" name="outReason" required>
                <option value="">Select reason</option>
                <option value="Event Order">Event Order</option>
                <option value="Error/Burned">Error/Burned</option>
                <option value="Adjustment">Adjustment</option>
            </select></div>
            <div class="cl-dialog-actions"><button type="button" class="cl-btn cl-btn-secondary" data-close="stockOutModal">Cancel</button><button type="submit" class="cl-btn cl-btn-primary" <?= $canManageInventory ? '' : 'disabled' ?>>Update</button></div>
        </form>
    </dialog>

    <dialog id="editStockModal" class="cl-dialog" aria-labelledby="editStockTitle">
        <h2 id="editStockTitle" class="dialog-title">Edit stock</h2>
        <form method="post" action="/cl-test/invtest/master.php?ingmaster-Id=<?php echo urlencode($ingmasterId); ?>&amp;page=<?= $currentPage ?>">
            <input type="hidden" name="action" value="edit_stock">
            <input type="hidden" id="editStockId" name="ing-Id" value="">
            <input type="hidden" id="editDirection" name="editDirection" value="add">
            <div class="cl-field"><span class="cl-label">Stock entry</span><div id="editBatch" class="available-value"></div></div>
            <div class="cl-field"><span class="cl-label">Current quantity</span><div id="editCurrent" class="available-value"></div></div>
            <div class="cl-field">
                <span class="cl-label" id="editDirectionLabel">Change</span>
                <div class="cl-tabs edit-direction" role="group" aria-labelledby="editDirectionLabel">
                    <button type="button" data-direction="add" aria-pressed="true">Add</button>
                    <button type="button" data-direction="less" aria-pressed="false">Less</button>
                </div>
            </div>
            <div class="edit-amount">
                <div class="cl-field"><label for="editQty" id="editQtyLabel">Quantity to add</label><input id="editQty" name="editQty" type="number" min="0.01" step="0.01" required aria-describedby="editPreview"></div>
                <div class="cl-field"><label for="editUnit">Unit</label><select id="editUnit" name="editUnit" required></select></div>
            </div>
            <p class="cl-hint" id="editPreview" aria-live="polite"></p>
            <div class="cl-field"><label for="editReason">Reason</label><select id="editReason" name="editReason" required></select></div>
            <div class="cl-dialog-actions"><button type="button" class="cl-btn cl-btn-secondary" data-close="editStockModal">Cancel</button><button type="submit" class="cl-btn cl-btn-primary" <?= $canManageInventory ? '' : 'disabled' ?>>Save</button></div>
        </form>
    </dialog>

    <script>
        const stockItems = <?php echo json_encode($activeItems, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        const openStockIn = document.getElementById('openStockIn');
        const openStockOut = document.getElementById('openStockOut');
        const stockInModal = document.getElementById('stockInModal');
        const stockOutModal = document.getElementById('stockOutModal');
        const closeButtons = document.querySelectorAll('[data-close]');
        const outBrand = document.getElementById('outBrand');
        const outBatch = document.getElementById('outBatch');
        const outAvailable = document.getElementById('outAvailable');
        const outQty = document.getElementById('outQty');
        const outUnit = document.getElementById('outUnit');
        const outStockId = document.getElementById('outStockId');
        const outDate = document.getElementById('outDate');

        function populateStockOutOptions() {
            outBrand.innerHTML = '<option value="">Select brand</option>';
            outBatch.innerHTML = '<option value="">Select stock entry</option>';

            const uniqueBrands = new Set();
            stockItems.forEach(item => {
                if (!uniqueBrands.has(item.brand)) {
                    uniqueBrands.add(item.brand);
                    const opt = document.createElement('option');
                    opt.value = item.brand;
                    opt.textContent = item.brand;
                    outBrand.appendChild(opt);
                }
            });

            stockItems.forEach(item => {
                const opt = document.createElement('option');
                opt.value = item.id;
                opt.textContent = item.brand + ' (' + item.qty + ' ' + item.unit + ', expires ' + item.expiry + ')';
                opt.dataset.brand = item.brand;
                opt.dataset.qty = item.qty;
                opt.dataset.unit = item.unit;
                outBatch.appendChild(opt);
            });
        }

        function updateStockOutDisplay() {
            const selectedBatchId = outBatch.value;
            const selected = stockItems.find(i => String(i.id) === String(selectedBatchId));
            if (selected) {
                outStockId.value = selected.id;
                outBrand.value = selected.brand;
                outAvailable.textContent = selected.qty + ' ' + selected.unit;
                outUnit.value = selected.unit;
            } else {
                outStockId.value = '';
                outAvailable.textContent = '';
                outUnit.value = '';
            }
        }

        function filterBatchesByBrand(brandValue) {
            Array.from(outBatch.options).forEach(option => {
                if (!option.dataset.brand) {
                    option.style.display = 'block';
                    return;
                }
                option.style.display = brandValue === '' || option.dataset.brand === brandValue ? 'block' : 'none';
            });
            const visible = Array.from(outBatch.options).filter(option => option.style.display === 'block');
            if (visible.length > 1) {
                outBatch.value = visible[1].value;
            } else if (visible.length === 1) {
                outBatch.value = visible[0].value;
            } else {
                outBatch.value = '';
            }
            updateStockOutDisplay();
        }

        openStockIn.addEventListener('click', () => stockInModal.showModal());

        // Show what the total works out to per unit while it is typed in.
        const stockQty = document.getElementById('stockQty');
        const stockUnit = document.getElementById('stockUnit');
        const stockPrice = document.getElementById('stockPrice');
        const stockPriceHint = document.getElementById('stockPriceHint');
        const priceHintDefault = stockPriceHint.textContent;
        function updatePriceHint() {
            const qty = parseFloat(stockQty.value);
            const total = parseFloat(stockPrice.value);
            if (!(qty > 0) || !(total >= 0) || stockPrice.value === '') {
                stockPriceHint.textContent = priceHintDefault;
                return;
            }
            const perUnit = total / qty;
            const digits = perUnit > 0 && perUnit < 1 ? 4 : 2;
            stockPriceHint.textContent = '= ₱' + perUnit.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: digits })
                + ' per ' + stockUnit.value;
        }
        [stockQty, stockUnit, stockPrice].forEach(field => field.addEventListener('input', updatePriceHint));
        openStockOut.addEventListener('click', () => {
            stockOutModal.showModal();
            populateStockOutOptions();
            outBrand.value = '';
            outBatch.value = '';
            outAvailable.textContent = '';
            outUnit.value = '';
            outQty.value = '';
            outDate.value = new Date().toISOString().split('T')[0];
        });
        closeButtons.forEach(btn => btn.addEventListener('click', () => document.getElementById(btn.dataset.close).close()));
        // Clicking the backdrop (outside the dialog box) closes it, as the old overlay did.
        const editStockModal = document.getElementById('editStockModal');
        [stockInModal, stockOutModal, editStockModal].forEach(dialog => dialog.addEventListener('click', (event) => {
            const box = dialog.getBoundingClientRect();
            const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
            if (event.target === dialog && outside) dialog.close();
        }));

        outBatch.addEventListener('change', () => {
            updateStockOutDisplay();
        });

        outBrand.addEventListener('change', () => {
            filterBatchesByBrand(outBrand.value);
        });

        // Edit stock: correct one stock entry up (Add) or down (Less), with a reason.
        const editReasons = <?php echo json_encode(editStockReasons(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        const unitFamilies = [['g', 'kg'], ['mL', 'L'], ['pcs']];
        const unitFactor = { g: 1, kg: 1000, mL: 1, L: 1000, pcs: 1 };
        const editStockId = document.getElementById('editStockId');
        const editDirection = document.getElementById('editDirection');
        const editDirectionButtons = editStockModal.querySelectorAll('[data-direction]');
        const editBatch = document.getElementById('editBatch');
        const editCurrent = document.getElementById('editCurrent');
        const editQty = document.getElementById('editQty');
        const editQtyLabel = document.getElementById('editQtyLabel');
        const editUnit = document.getElementById('editUnit');
        const editPreview = document.getElementById('editPreview');
        const editReason = document.getElementById('editReason');
        let editItem = null;

        const formatQty = value => value.toLocaleString('en-PH', { maximumFractionDigits: 2 });

        function fillSelect(select, values, placeholder) {
            select.innerHTML = '';
            if (placeholder) {
                const first = document.createElement('option');
                first.value = '';
                first.textContent = placeholder;
                select.appendChild(first);
            }
            values.forEach(value => {
                const opt = document.createElement('option');
                opt.value = value;
                opt.textContent = value;
                select.appendChild(opt);
            });
        }

        function setEditDirection(direction) {
            editDirection.value = direction;
            editDirectionButtons.forEach(btn => btn.setAttribute('aria-pressed', String(btn.dataset.direction === direction)));
            editQtyLabel.textContent = direction === 'add' ? 'Quantity to add' : 'Quantity to take off';
            fillSelect(editReason, editReasons[direction], 'Select reason');
            updateEditPreview();
        }

        function updateEditPreview() {
            editQty.setCustomValidity('');
            editPreview.textContent = '';
            if (!editItem) return;

            const typed = parseFloat(editQty.value);
            if (!(typed > 0)) return;

            const current = parseFloat(editItem.qty);
            // The entry is kept in its own unit to 2 decimals, as the server stores it.
            const change = Math.round(typed * unitFactor[editUnit.value] / unitFactor[editItem.unit] * 100) / 100;
            if (!(change > 0)) {
                const message = 'Too small to record for an entry kept in ' + editItem.unit + '.';
                editQty.setCustomValidity(message);
                editPreview.textContent = message;
                return;
            }

            const adding = editDirection.value === 'add';
            if (!adding && change > current) {
                const message = 'Only ' + formatQty(current) + ' ' + editItem.unit + ' is left in this entry.';
                editQty.setCustomValidity(message);
                editPreview.textContent = message;
                return;
            }

            const updated = Math.round((adding ? current + change : current - change) * 100) / 100;
            const strong = document.createElement('strong');
            strong.textContent = formatQty(updated) + ' ' + editItem.unit;
            editPreview.append('New quantity: ', strong);
            if (updated <= 0) {
                editPreview.append(' — this entry will leave the stock list.');
            }
        }

        editDirectionButtons.forEach(btn => btn.addEventListener('click', () => setEditDirection(btn.dataset.direction)));
        [editQty, editUnit].forEach(field => field.addEventListener('input', updateEditPreview));

        document.querySelectorAll('.edit-row').forEach(button => {
            button.addEventListener('click', () => {
                editItem = stockItems.find(item => String(item.id) === String(button.dataset.stockId)) || null;
                if (!editItem) return;

                editStockId.value = editItem.id;
                editBatch.textContent = editItem.brand + ' · expires ' + editItem.expiry;
                editCurrent.textContent = formatQty(parseFloat(editItem.qty)) + ' ' + editItem.unit;
                fillSelect(editUnit, unitFamilies.find(family => family.includes(editItem.unit)) || [editItem.unit]);
                editUnit.value = editItem.unit;
                editQty.value = '';
                setEditDirection('add');
                editStockModal.showModal();
                editQty.focus();
            });
        });
    </script>
</body>
</html>
