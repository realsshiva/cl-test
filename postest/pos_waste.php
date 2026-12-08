<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();
require_once __DIR__ . '/product_stock_helpers.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function wasteMoney($amount): string
{
	return '₱' . number_format((float)$amount, 2);
}

$embedded = ($_GET['embedded'] ?? '') === '1';
$error = '';
$today = new DateTimeImmutable('today');

try {
	$databaseDateResult = $conn->query('SELECT CURDATE() AS `today`');
	$databaseDate = $databaseDateResult->fetch_assoc();
	if (!$databaseDate || !isset($databaseDate['today'])) {
		throw new RuntimeException('The database did not return its current date.');
	}
	$today = new DateTimeImmutable((string)$databaseDate['today']);
	recordExpiredProductStock($conn);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Product waste processing error: ' . $exception->getMessage());
	http_response_code(500);
	$error = 'Expired stock could not be processed. Please try again.';
}

$rangeInput = $_GET['range'] ?? 'today';
$range = is_string($rangeInput) ? $rangeInput : 'today';
$dateInput = $_GET['date'] ?? '';
$selectedDate = is_string($dateInput) ? $dateInput : '';
$dateError = '';

if ($range === 'day' && $selectedDate !== '') {
	$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate);
	$dateProblems = DateTimeImmutable::getLastErrors();
	if (!$parsedDate || ($dateProblems !== false && ($dateProblems['warning_count'] > 0 || $dateProblems['error_count'] > 0))
		|| $parsedDate->format('Y-m-d') !== $selectedDate) {
		$dateError = 'Choose a valid date.';
		$range = 'today';
		$selectedDate = '';
	} else {
		$selectedDate = $parsedDate->format('Y-m-d');
	}
}

if (!in_array($range, ['today', 'week', 'month', 'day'], true)) {
	$range = 'today';
}

if ($range === 'week') {
	$startDate = $today->modify('monday this week');
	$endDate = $startDate->modify('+1 week');
	$periodLabel = 'This Week';
} elseif ($range === 'month') {
	$startDate = $today->modify('first day of this month');
	$endDate = $startDate->modify('+1 month');
	$periodLabel = 'This Month';
} elseif ($range === 'day' && $selectedDate !== '') {
	$startDate = new DateTimeImmutable($selectedDate);
	$endDate = $startDate->modify('+1 day');
	$periodLabel = $startDate->format('F j, Y');
} else {
	$range = 'today';
	$startDate = $today;
	$endDate = $today->modify('+1 day');
	$periodLabel = 'Today';
}

$startDateTime = $startDate->format('Y-m-d 00:00:00');
$endDateTime = $endDate->format('Y-m-d 00:00:00');
$wasteRows = [];
$totalWasteCost = null;

if ($error === '') {
	try {
		$wasteQuery = $conn->prepare(
			'SELECT w.`ptw-Timestamp`, w.`ptw-WastedQty`, w.`ptw-TotalCost`,
			        w.`ptw-WasteType`, p.`pti-Name`, p.`pti-Variant`
			 FROM `m10.3-product_waste` w
			 JOIN `m10.2-product_stock` s ON s.`pts-Id` = w.`pts-Id`
			 JOIN `m10.1-product_information` p ON p.`pti-Id` = s.`pti-Id`
			 WHERE w.`ptw-Timestamp` >= ? AND w.`ptw-Timestamp` < ?
			 ORDER BY w.`ptw-Timestamp` DESC, w.`ptw-Id` DESC'
		);
		$wasteQuery->bind_param('ss', $startDateTime, $endDateTime);
		$wasteQuery->execute();
		$wasteResult = $wasteQuery->get_result();
		while ($waste = $wasteResult->fetch_assoc()) {
			$wasteRows[] = $waste;
		}
		$wasteQuery->close();

		$totalQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`ptw-TotalCost`), 0) AS `totalWasteCost`
			 FROM `m10.3-product_waste`
			 WHERE `ptw-Timestamp` >= ? AND `ptw-Timestamp` < ?'
		);
		$totalQuery->bind_param('ss', $startDateTime, $endDateTime);
		$totalQuery->execute();
		$totalResult = $totalQuery->get_result()->fetch_assoc();
		$totalQuery->close();
		if (!$totalResult || !isset($totalResult['totalWasteCost'])) {
			throw new RuntimeException('The database did not return the total waste cost.');
		}
		$totalWasteCost = (float)$totalResult['totalWasteCost'];
	} catch (mysqli_sql_exception | RuntimeException $exception) {
		error_log('Product waste query error: ' . $exception->getMessage());
		http_response_code(500);
		$error = 'Product waste could not be loaded. Please try again.';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Product Waste · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.date-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-filter .cl-field { margin: 0; min-width: 170px; }
		.period-label { margin: 0 0 10px; color: var(--cl-muted); font-size: .9rem; }
		.cl-table .cl-num { text-align: right; }
		.totals { margin-top: 16px; }
	</style>
</head>
<body<?= $embedded ? ' class="cl-embedded"' : '' ?>>
	<?php if (!$embedded): ?>
		<?php include __DIR__ . '/pos_nav.php'; ?>
	<?php endif; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Records</p>
				<h1 class="cl-title">Product Waste</h1>
				<p class="cl-subtitle">Products written off as waste, with their cost and reason.</p>
			</div>
		</header>
		<div class="cl-toolbar">
			<nav class="cl-tabs" aria-label="Filter product waste">
				<a href="pos_waste.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=today" <?= $range === 'today' ? 'aria-current="page"' : '' ?>>Today</a>
				<a href="pos_waste.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=week" <?= $range === 'week' ? 'aria-current="page"' : '' ?>>This week</a>
				<a href="pos_waste.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=month" <?= $range === 'month' ? 'aria-current="page"' : '' ?>>This month</a>
			</nav>
			<form class="date-filter" method="get" action="pos_waste.php">
				<?php if ($embedded): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
				<input type="hidden" name="range" value="day">
				<div class="cl-field">
					<label for="waste-date">Specific date</label>
					<input id="waste-date" name="date" type="date" value="<?= e($range === 'day' ? $selectedDate : '') ?>" required>
				</div>
				<button class="cl-btn cl-btn-secondary" type="submit">Show date</button>
			</form>
		</div>
		<?php if ($dateError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= e($dateError) ?></p><?php endif; ?>
		<?php if ($error !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= e($error) ?></p><?php endif; ?>
		<p class="period-label">Showing: <strong><?= e($periodLabel) ?></strong></p>
		<div class="cl-table-wrap">
			<table class="cl-table">
				<thead>
					<tr>
						<th scope="col">Timestamp</th>
						<th scope="col">Product name</th>
						<th scope="col">Product variant</th>
						<th scope="col" class="cl-num">Wasted quantity</th>
						<th scope="col" class="cl-num">Total cost</th>
						<th scope="col">Reason</th>
					</tr>
				</thead>
				<tbody>
					<?php if ($error !== ''): ?>
						<tr><td colspan="6" class="cl-empty"><strong>Product waste is unavailable</strong>Please try again.</td></tr>
					<?php elseif (!$wasteRows): ?>
						<tr><td colspan="6" class="cl-empty"><strong>No product waste</strong>There are no product waste records for this period.</td></tr>
					<?php else: ?>
						<?php foreach ($wasteRows as $waste): ?>
							<tr>
								<td class="cl-muted"><?= e(date('M j, Y g:i A', strtotime((string)$waste['ptw-Timestamp']))) ?></td>
								<td class="cl-strong"><?= e($waste['pti-Name']) ?></td>
								<td><?= e($waste['pti-Variant'] ?? '—') ?></td>
								<td class="cl-num"><?= e($waste['ptw-WastedQty']) ?></td>
								<td class="cl-num"><?= e(wasteMoney($waste['ptw-TotalCost'])) ?></td>
								<td><?= e($waste['ptw-WasteType']) ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php if ($error === ''): ?>
			<div class="cl-grid cl-grid-2 totals">
				<article class="cl-kpi cl-kpi-danger">
					<h2 class="cl-kpi-label">Total waste cost</h2>
					<p class="cl-kpi-value"><?= e(wasteMoney($totalWasteCost ?? 0)) ?></p>
					<p class="cl-kpi-note"><?= e($periodLabel) ?></p>
					<span class="cl-kpi-icon"><?= clIcon('box') ?></span>
				</article>
			</div>
		<?php endif; ?>
	</main>
</body>
</html>
