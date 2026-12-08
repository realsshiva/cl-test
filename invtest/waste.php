<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';
$canManageInventory = invtestCanManageInventory();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function ensureWasteRecord(
	mysqli $conn,
	string $sourceColumn,
	int $sourceId,
	int $quantity,
	float $unitCost,
	float $totalCost,
	string $reason
): void {
	$allowedColumns = ['fgm-Id', 'prodlog-Id', 'ing-Id'];
	if (!in_array($sourceColumn, $allowedColumns, true)) {
		throw new InvalidArgumentException('Unsupported waste source.');
	}

	$lookup = $conn->prepare("SELECT `waste-Id` FROM `m5-waste_log` WHERE `$sourceColumn` = ? LIMIT 1 FOR UPDATE");
	$lookup->bind_param('i', $sourceId);
	$lookup->execute();
	$existing = $lookup->get_result()->fetch_assoc();
	$lookup->close();
	if ($existing) return;

	$insert = $conn->prepare(
		"INSERT INTO `m5-waste_log`
		 (`$sourceColumn`, `waste-Qty`, `waste-UnitCost`, `waste-TotalCost`, `waste-Reason`)
		 VALUES (?, ?, ?, ?, ?)"
	);
	$insert->bind_param('iidds', $sourceId, $quantity, $unitCost, $totalCost, $reason);
	$insert->execute();
	$insert->close();
}

$error = '';
$today = new DateTimeImmutable('today');
$selectedDate = trim((string)($_GET['date'] ?? $today->format('Y-m-d')));
$period = trim((string)($_GET['period'] ?? 'day'));
$dateHasExpectedFormat = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $selectedDate) === 1;
$date = $dateHasExpectedFormat ? DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate) : false;
$dateErrors = $date !== false ? DateTimeImmutable::getLastErrors() : false;
$dateIsValid = $dateHasExpectedFormat
	&& $date !== false
	&& $date->format('Y-m-d') === $selectedDate
	&& ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));

if (!$dateIsValid) {
	$error = 'Choose a valid date for the waste-log filter.';
	$date = $today;
	$selectedDate = $today->format('Y-m-d');
}
if (!in_array($period, ['day', 'week', 'month', 'year'], true)) {
	$error = 'Choose a valid waste-log timeframe.';
	$period = 'day';
}

switch ($period) {
	case 'week':
		$rangeStart = $date->modify('monday this week');
		$rangeEnd = $rangeStart->modify('+1 week');
		break;
	case 'month':
		$rangeStart = $date->modify('first day of this month');
		$rangeEnd = $rangeStart->modify('+1 month');
		break;
	case 'year':
		$rangeStart = $date->setDate((int)$date->format('Y'), 1, 1);
		$rangeEnd = $rangeStart->modify('+1 year');
		break;
	default:
		$rangeStart = $date;
		$rangeEnd = $date->modify('+1 day');
}
$rangeStartValue = $rangeStart->format('Y-m-d 00:00:00');
$rangeEndValue = $rangeEnd->format('Y-m-d 00:00:00');
$rowsPerPage = 15;
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
if ($page === false || $page < 1) {
	$page = 1;
}

$transactionStarted = false;
try {
	if ($canManageInventory) {
		$conn->begin_transaction();
		$transactionStarted = true;

	$productionErrors = $conn->query(
		'SELECT pl.`prodlog-Id`, pl.`prodlog-QtyError`, pl.`prodlog-Reason`, v.`recvar-RecCost`
		 FROM `m33-production_log` pl
		 JOIN `m3-production_batch` b ON b.`prodbatch-Id` = pl.`prodbatch-Id`
		 JOIN `m222-recipe_variant` v ON v.`recvar-Id` = b.`recvar-Id`
		 WHERE pl.`prodlog-QtyError` > 0
		 ORDER BY pl.`prodlog-Id` ASC
		 FOR UPDATE'
	);
	while ($productionError = $productionErrors->fetch_assoc()) {
		$quantity = (int)$productionError['prodlog-QtyError'];
		$unitCost = (float)($productionError['recvar-RecCost'] ?? 0);
		$totalCost = $unitCost * $quantity;
		$reason = trim((string)($productionError['prodlog-Reason'] ?? ''));
		if ($reason === '') $reason = 'Production error';
		ensureWasteRecord(
			$conn,
			'prodlog-Id',
			(int)$productionError['prodlog-Id'],
			$quantity,
			$unitCost,
			$totalCost,
			$reason
		);
	}
	$productionErrors->free();

	$conn->query(
		'UPDATE `m4-finishedgoods_master`
		 SET `fgm-Status` = \'Expired\'
		 WHERE `fgm-QtyStock` > 0 AND `fgm-ExpiryDate` <= CURDATE() AND `fgm-Status` <> \'Dispatched\''
	);
	$expiredGoods = $conn->query(
		'SELECT fg.`fgm-Id`, fg.`fgm-QtyStock`, COALESCE(v.`recvar-RecCost`, 0) AS `recipe-cost`
		 FROM `m4-finishedgoods_master` fg
		 JOIN `m33-production_log` pl ON pl.`prodlog-Id` = fg.`prodlog-Id`
		 JOIN `m3-production_batch` b ON b.`prodbatch-Id` = pl.`prodbatch-Id`
		 JOIN `m222-recipe_variant` v ON v.`recvar-Id` = b.`recvar-Id`
		 WHERE fg.`fgm-QtyStock` > 0 AND fg.`fgm-ExpiryDate` <= CURDATE() AND fg.`fgm-Status` <> \'Dispatched\'
		 ORDER BY fg.`fgm-Id` ASC
		 FOR UPDATE'
	);
	while ($finishedGood = $expiredGoods->fetch_assoc()) {
		$quantity = (int)$finishedGood['fgm-QtyStock'];
		$totalCost = (float)$finishedGood['recipe-cost'];
		$unitCost = $quantity > 0 ? $totalCost / $quantity : 0.0;
		ensureWasteRecord(
			$conn,
			'fgm-Id',
			(int)$finishedGood['fgm-Id'],
			$quantity,
			$unitCost,
			$totalCost,
			'Expired'
		);
	}
	$expiredGoods->free();

	$expiredIngredients = $conn->query(
		'SELECT `ing-Id`, `ing-StockQty`, `ing-OriginalQty`, `ing-Price`
		 FROM `m111-ingredient_item`
		 WHERE `ing-StockQty` > 0 AND `Ing-ExpiryDate` <= CURDATE()
		 ORDER BY `ing-Id` ASC
		 FOR UPDATE'
	);
	while ($ingredient = $expiredIngredients->fetch_assoc()) {
		$originalQuantity = (float)$ingredient['ing-OriginalQty'];
		$unitCost = $originalQuantity > 0 ? (float)$ingredient['ing-Price'] / $originalQuantity : 0.0;
		$totalCost = $unitCost * (float)$ingredient['ing-StockQty'];
		ensureWasteRecord(
			$conn,
			'ing-Id',
			(int)$ingredient['ing-Id'],
			1,
			$unitCost,
			$totalCost,
			'Expired'
		);
	}
	$expiredIngredients->free();

		$conn->commit();
		$transactionStarted = false;
	}

	$summaryQuery = $conn->prepare(
		'SELECT COUNT(*) AS `record-count`,
		        COALESCE(SUM(CASE WHEN w.`ing-Id` IS NOT NULL THEN 1 ELSE w.`waste-Qty` END), 0) AS `total-items`,
		        COALESCE(SUM(w.`waste-TotalCost`), 0) AS `total-loss`
		 FROM `m5-waste_log` w
		 WHERE w.`waste-Timestamp` >= ? AND w.`waste-Timestamp` < ?'
	);
	$summaryQuery->bind_param('ss', $rangeStartValue, $rangeEndValue);
	$summaryQuery->execute();
	$summary = $summaryQuery->get_result()->fetch_assoc();
	$summaryQuery->close();

	$totalRecords = (int)$summary['record-count'];
	$totalItems = (int)$summary['total-items'];
	$totalLoss = (float)$summary['total-loss'];
	$totalPages = max(1, (int)ceil($totalRecords / $rowsPerPage));
	$page = min($page, $totalPages);
	$offset = ($page - 1) * $rowsPerPage;

	$recordsQuery = $conn->prepare(
		'SELECT w.`waste-Id`, w.`waste-Timestamp`, w.`waste-Qty`, w.`waste-UnitCost`, w.`waste-TotalCost`, w.`waste-Reason`,
		        CASE
		            WHEN w.`fgm-Id` IS NOT NULL THEN \'Finished Goods\'
		            WHEN w.`ing-Id` IS NOT NULL THEN \'Raw Ingredients\'
		            ELSE \'Waste Log\'
		        END AS `source`,
		        CASE
		            WHEN w.`fgm-Id` IS NOT NULL THEN finished_batch.`prodbatch-Name`
		            WHEN w.`ing-Id` IS NOT NULL THEN ing.`ing-Brand`
		            ELSE error_batch.`prodbatch-Name`
		        END AS `item`,
		        CASE WHEN w.`ing-Id` IS NOT NULL THEN 1 ELSE w.`waste-Qty` END AS `quantity`,
		        CASE WHEN w.`prodlog-Id` IS NOT NULL THEN w.`waste-Reason` ELSE \'Expired\' END AS `outcome`
		 FROM `m5-waste_log` w
		 LEFT JOIN `m4-finishedgoods_master` fg ON fg.`fgm-Id` = w.`fgm-Id`
		 LEFT JOIN `m33-production_log` finished_log ON finished_log.`prodlog-Id` = fg.`prodlog-Id`
		 LEFT JOIN `m3-production_batch` finished_batch ON finished_batch.`prodbatch-Id` = finished_log.`prodbatch-Id`
		 LEFT JOIN `m111-ingredient_item` ing ON ing.`ing-Id` = w.`ing-Id`
		 LEFT JOIN `m33-production_log` error_log ON error_log.`prodlog-Id` = w.`prodlog-Id`
		 LEFT JOIN `m3-production_batch` error_batch ON error_batch.`prodbatch-Id` = error_log.`prodbatch-Id`
		 WHERE w.`waste-Timestamp` >= ? AND w.`waste-Timestamp` < ?
		 ORDER BY w.`waste-Timestamp` DESC, w.`waste-Id` DESC
		 LIMIT ? OFFSET ?'
	);
	$recordsQuery->bind_param('ssii', $rangeStartValue, $rangeEndValue, $rowsPerPage, $offset);
	$recordsQuery->execute();
	$records = $recordsQuery->get_result();
} catch (mysqli_sql_exception $exception) {
	if ($transactionStarted) {
		$conn->rollback();
	}
	http_response_code(500);
	die('Waste log could not be loaded: ' . e($exception->getMessage()));
}

$rows = [];
while ($record = $records->fetch_assoc()) {
	$rows[] = $record;
}
$recordsQuery->close();
$paginationQuery = [
	'date' => $selectedDate,
	'period' => $period,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Waste Log · CakeLab Inventory</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
	<style>
		.cl-main { padding-bottom: 110px; }
		.cl-table .cl-num { text-align: right; }
		.nowrap { white-space: nowrap; }
		.waste-item { min-width: 180px; }
		.filters { align-items: flex-end; gap: 12px 24px; }
		.filters fieldset { margin: 0; padding: 0; border: 0; }
		.filters legend { padding: 0; margin-bottom: 6px; color: var(--cl-text-2); font-size: .85rem; font-weight: 600; }
		.period-options { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 16px; min-height: 40px; }
		.pagination { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 6px; margin: 20px 0 8px; }
		.pagination .cl-btn[aria-disabled="true"] { pointer-events: none; }
		.pagination-summary { width: 100%; margin: 0 0 4px; color: var(--cl-muted); font-size: .9rem; text-align: center; }
		p.pagination-summary { margin-top: 14px; }
		.summary-footer { position: fixed; z-index: 10; right: 0; bottom: 0; left: var(--cl-side-width); display: flex; justify-content: flex-end; gap: 32px; padding: 14px 40px; border-top: 1px solid var(--cl-border); background: var(--cl-surface); box-shadow: var(--cl-shadow); color: var(--cl-muted); }
		.summary-footer strong { margin-left: 6px; color: var(--cl-ink); font-size: 1.1rem; font-variant-numeric: tabular-nums; }
		@media (max-width: 900px) {
			.summary-footer { left: 0; justify-content: space-between; gap: 12px; padding: 12px 18px; }
		}
	</style>
</head>
<body>
<?php include 'nav.php'; ?>
<main class="cl-main">
	<header class="cl-page-header">
		<div>
			<p class="cl-eyebrow">Records</p>
			<h1 class="cl-title">Waste log</h1>
			<p class="cl-subtitle">Expired stock and production errors, with what they cost.</p>
		</div>
	</header>
	<?php if ($error !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
	<form class="cl-toolbar filters" method="get" action="waste.php">
		<div class="cl-field date-field">
			<label for="filter-date">Choose date</label>
			<input id="filter-date" name="date" type="date" value="<?php echo e($selectedDate); ?>" required>
		</div>
		<fieldset>
			<legend>Timeframe</legend>
			<div class="period-options">
				<?php foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year'] as $periodValue => $periodLabel): ?>
					<label class="cl-check"><input type="radio" name="period" value="<?php echo e($periodValue); ?>" <?php echo $period === $periodValue ? 'checked' : ''; ?>> <?php echo e($periodLabel); ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<button class="cl-btn cl-btn-primary" type="submit">Filter</button>
	</form>
	<div class="cl-table-wrap">
		<table class="cl-table">
			<thead><tr><th>Date</th><th>Source</th><th>Item</th><th class="cl-num">Quantity</th><th class="cl-num">Unit cost</th><th class="cl-num">Total cost</th><th>Outcome</th></tr></thead>
			<tbody>
			<?php if (count($rows) === 0): ?>
				<tr><td colspan="7" class="cl-empty"><strong>No waste records</strong>No waste records were found for this timeframe.</td></tr>
			<?php else: ?>
				<?php foreach ($rows as $row): ?>
					<tr>
						<td class="cl-muted nowrap"><?php echo e($row['waste-Timestamp']); ?></td>
						<td><span class="cl-tag cl-tag-neutral cl-tag-plain"><?php echo e($row['source']); ?></span></td>
						<td class="cl-strong waste-item"><?php echo e($row['item'] ?? 'Unknown item'); ?></td>
						<td class="cl-num"><?php echo e($row['quantity']); ?></td>
						<td class="cl-num"><?php echo number_format((float)$row['waste-UnitCost'], 2); ?></td>
						<td class="cl-num"><?php echo number_format((float)$row['waste-TotalCost'], 2); ?></td>
						<td><?php echo e($row['outcome']); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php if ($totalPages > 1): ?>
		<nav class="pagination" aria-label="Waste log pages">
			<div class="pagination-summary">
				Showing <?php echo number_format(($page - 1) * $rowsPerPage + 1); ?>-<?php echo number_format(min($page * $rowsPerPage, $totalRecords)); ?>
				of <?php echo number_format($totalRecords); ?> records
			</div>
			<?php
			$previousPage = $page - 1;
			$nextPage = $page + 1;
			?>
			<a class="cl-btn cl-btn-secondary cl-btn-sm" href="waste.php?<?php echo e(http_build_query($paginationQuery + ['page' => max(1, $previousPage)])); ?>" aria-disabled="<?php echo $page === 1 ? 'true' : 'false'; ?>">Previous</a>
			<?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
				<a class="cl-btn cl-btn-sm <?php echo $pageNumber === $page ? 'cl-btn-primary' : 'cl-btn-secondary'; ?>" href="waste.php?<?php echo e(http_build_query($paginationQuery + ['page' => $pageNumber])); ?>" <?php echo $pageNumber === $page ? 'aria-current="page"' : ''; ?>>
					<?php echo $pageNumber; ?>
				</a>
			<?php endfor; ?>
			<a class="cl-btn cl-btn-secondary cl-btn-sm" href="waste.php?<?php echo e(http_build_query($paginationQuery + ['page' => min($totalPages, $nextPage)])); ?>" aria-disabled="<?php echo $page === $totalPages ? 'true' : 'false'; ?>">Next</a>
		</nav>
	<?php elseif ($totalRecords > 0): ?>
		<p class="pagination-summary">Showing <?php echo number_format($totalRecords); ?> records</p>
	<?php endif; ?>
</main>
<footer class="summary-footer" aria-live="polite">
	<div>Total items <strong><?php echo number_format($totalItems); ?></strong></div>
	<div>Total loss <strong><?php echo number_format($totalLoss, 2); ?></strong></div>
</footer>
</body>
</html>
