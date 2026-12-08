<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function voidRecordMoney($amount): string
{
	return '₱' . number_format((float)$amount, 2);
}

$embedded = ($_GET['embedded'] ?? '') === '1';
$rangeInput = $_GET['range'] ?? 'today';
$range = is_string($rangeInput) ? $rangeInput : 'today';
$dateInput = $_GET['date'] ?? '';
$selectedDate = is_string($dateInput) ? $dateInput : '';
$loadError = '';
$dateError = '';
$today = new DateTimeImmutable('today');

try {
	$databaseDateResult = $conn->query('SELECT CURDATE() AS `today`');
	$databaseDate = $databaseDateResult->fetch_assoc();
	if (!$databaseDate || !isset($databaseDate['today'])) {
		throw new RuntimeException('The database did not return its current date.');
	}
	$today = new DateTimeImmutable((string)$databaseDate['today']);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Void records date lookup error: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Void records could not be loaded. Please try again.';
}

if ($range === 'day' && $selectedDate !== '') {
	$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate);
	$dateProblems = DateTimeImmutable::getLastErrors();
	if (!$parsedDate
		|| ($dateProblems !== false && ($dateProblems['warning_count'] > 0 || $dateProblems['error_count'] > 0))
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
$voidRecords = [];
$totalVoidedSales = null;

if ($loadError === '') {
	try {
		$recordsQuery = $conn->prepare(
			'SELECT vm.`vm-Id`, vm.`tm-ItemId`, vm.`vm-TransactionDate`,
			        vm.`vm-UnitPrice`, vm.`vm-LineTotal`, vm.`vm-Quantity`,
			        vm.`vm-ProductId`, vm.`vm-ProductName`, vm.`vm-VoidType`,
			        vm.`vm-Reason`, t.`tm-InvoiceNo`,
			        COALESCE(cashier.`ua-fullName`, \'Not recorded\') AS `cashierName`,
			        COALESCE(manager.`ua-fullName`, \'Not recorded\') AS `managerName`
			 FROM `m12-void_master` vm
			 LEFT JOIN `m11.2-order_items2` oi ON oi.`oi-OrderId` = vm.`tm-ItemId`
			 LEFT JOIN `m11.1-transaction_master2` t
			   ON t.`tm-TransactionId` = oi.`tm-TransactionId`
			 LEFT JOIN `m16_shift_xmaster` shift
			   ON shift.`sxm-shiftId` = COALESCE(vm.`sxm-shiftId`, t.`sxm-shiftId`)
			 LEFT JOIN `m15-user_account` cashier ON cashier.`ua-userID` = shift.`ua-userID`
			 LEFT JOIN `m15-user_account` manager ON manager.`ua-userID` = vm.`ua-managerUserId`
			 WHERE vm.`vm-TransactionDate` >= ?
			   AND vm.`vm-TransactionDate` < ?
			 ORDER BY vm.`vm-TransactionDate` DESC, vm.`vm-Id` DESC'
		);
		$recordsQuery->bind_param('ss', $startDateTime, $endDateTime);
		$recordsQuery->execute();
		$recordsResult = $recordsQuery->get_result();
		while ($record = $recordsResult->fetch_assoc()) {
			$voidRecords[] = $record;
		}
		$recordsQuery->close();

		$totalQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`vm-LineTotal`), 0) AS `totalVoidedSales`
			 FROM `m12-void_master`
			 WHERE `vm-TransactionDate` >= ?
			   AND `vm-TransactionDate` < ?
			   AND `vm-VoidType` = ?'
		);
		$postCheckoutType = 'Post-Checkout';
		$totalQuery->bind_param('sss', $startDateTime, $endDateTime, $postCheckoutType);
		$totalQuery->execute();
		$totalResult = $totalQuery->get_result()->fetch_assoc();
		$totalQuery->close();
		if (!$totalResult || !isset($totalResult['totalVoidedSales'])) {
			throw new RuntimeException('The database did not return total voided sales.');
		}
		$totalVoidedSales = (float)$totalResult['totalVoidedSales'];
	} catch (mysqli_sql_exception | RuntimeException $exception) {
		error_log('Void records query error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'Void records could not be loaded. Please try again.';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Void Records · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.date-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-filter .cl-field { margin: 0; min-width: 170px; }
		.period-label { margin: 0 0 10px; color: var(--cl-muted); font-size: .9rem; }
		.cl-table .cl-num { text-align: right; }
		.void-table > thead th { white-space: normal; }
		.void-table { font-size: .9rem; }
		.void-table th, .void-table td { padding: 10px; }
		.date-cell { min-width: 6.8rem; }
		.nowrap { white-space: nowrap; }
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
				<h1 class="cl-title">Void Records</h1>
				<p class="cl-subtitle">Items voided before or after checkout, with who approved them.</p>
			</div>
		</header>
		<div class="cl-toolbar">
			<nav class="cl-tabs" aria-label="Filter void records">
				<a href="voidrecord.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=today" <?= $range === 'today' ? 'aria-current="page"' : '' ?>>Today</a>
				<a href="voidrecord.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=week" <?= $range === 'week' ? 'aria-current="page"' : '' ?>>This week</a>
				<a href="voidrecord.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=month" <?= $range === 'month' ? 'aria-current="page"' : '' ?>>This month</a>
			</nav>
			<form class="date-filter" method="get" action="voidrecord.php">
				<?php if ($embedded): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
				<input type="hidden" name="range" value="day">
				<div class="cl-field">
					<label for="void-date">Specific date</label>
					<input id="void-date" name="date" type="date" value="<?= e($range === 'day' ? $selectedDate : '') ?>" required>
				</div>
				<button class="cl-btn cl-btn-secondary" type="submit">Show date</button>
			</form>
		</div>
		<?php if ($dateError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= e($dateError) ?></p><?php endif; ?>
		<?php if ($loadError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= e($loadError) ?></p><?php endif; ?>
		<p class="period-label">Showing: <strong><?= e($periodLabel) ?></strong></p>
		<div class="cl-table-wrap">
			<table class="cl-table void-table">
				<thead>
					<tr>
						<th scope="col">Timestamp</th>
						<th scope="col">Invoice</th>
						<th scope="col">Item ID</th>
						<th scope="col">Product ID</th>
						<th scope="col">Product name</th>
						<th scope="col" class="cl-num">Unit price</th>
						<th scope="col" class="cl-num">Quantity</th>
						<th scope="col" class="cl-num">Line total</th>
						<th scope="col">Void type</th>
						<th scope="col">Reason</th>
						<th scope="col">Retail cashier</th>
						<th scope="col">Manager accountable</th>
					</tr>
				</thead>
				<tbody>
					<?php if ($loadError !== ''): ?>
						<tr><td colspan="12" class="cl-empty"><strong>Void records are unavailable</strong>Please try again.</td></tr>
					<?php elseif (!$voidRecords): ?>
						<tr><td colspan="12" class="cl-empty"><strong>No void records</strong>There are no void records for this period.</td></tr>
					<?php else: ?>
						<?php foreach ($voidRecords as $record): ?>
							<?php $voidTypeTone = $record['vm-VoidType'] === 'Post-Checkout' ? 'cl-tag-danger' : 'cl-tag-neutral'; ?>
							<tr>
								<td class="cl-muted date-cell"><?= e(date('M j, Y g:i A', strtotime((string)$record['vm-TransactionDate']))) ?></td>
								<td class="nowrap"><?= e($record['tm-InvoiceNo'] ?? '—') ?></td>
								<td><?= e($record['tm-ItemId'] ?? '—') ?></td>
								<td><?= e($record['vm-ProductId']) ?></td>
								<td class="cl-strong"><?= e($record['vm-ProductName']) ?></td>
								<td class="cl-num"><?= e(voidRecordMoney($record['vm-UnitPrice'])) ?></td>
								<td class="cl-num"><?= e($record['vm-Quantity']) ?></td>
								<td class="cl-num"><?= e(voidRecordMoney($record['vm-LineTotal'])) ?></td>
								<td><span class="cl-tag <?= $voidTypeTone ?>"><?= e($record['vm-VoidType']) ?></span></td>
								<td><?= e($record['vm-Reason']) ?></td>
								<td><?= e($record['cashierName']) ?></td>
								<td><?= e($record['managerName']) ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php if ($loadError === ''): ?>
			<div class="cl-grid cl-grid-2 totals">
				<article class="cl-kpi cl-kpi-danger">
					<h2 class="cl-kpi-label">Total voided sales</h2>
					<p class="cl-kpi-value"><?= e(voidRecordMoney($totalVoidedSales ?? 0)) ?></p>
					<p class="cl-kpi-note"><?= e($periodLabel) ?></p>
					<span class="cl-kpi-icon"><?= clIcon('receipt') ?></span>
				</article>
			</div>
		<?php endif; ?>
	</main>
</body>
</html>
