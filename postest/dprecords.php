<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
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
	error_log('Dispatch records date lookup error: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Dispatch records could not be loaded. Please try again.';
}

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

$dispatchRecords = [];

if ($loadError === '') {
	try {
		$dispatchRecordsQuery = $conn->prepare(
		'SELECT dr.`dr-Id`, dr.`dr-Timestamp`, dr.`dr-ReceivedQty`,
		        dr.`dr-ExpiryDate`, dr.`dr-Status`, dl.`dl-QtyToSend`,
		        COALESCE(cashier.`ua-fullName`, \'Not recorded\') AS `cashierName`,
		        COALESCE(manager.`ua-fullName`, \'Not recorded\') AS `managerName`,
		        r.`rec-Name`, v.`recvar-Type`
		 FROM `m9-dispatch_record` dr
		 JOIN `m8-dispatch_log` dl ON dl.`dl-Id` = dr.`dl-Id`
		 LEFT JOIN `m16_shift_xmaster` shift ON shift.`sxm-shiftId` = dr.`sxm-shiftId`
		 LEFT JOIN `m15-user_account` cashier ON cashier.`ua-userID` = shift.`ua-userID`
		 LEFT JOIN `m15-user_account` manager ON manager.`ua-userID` = dr.`ua-managerUserId`
		 JOIN `m22-recipe_master` r ON r.`rec-Id` = dl.`rec-Id`
		 LEFT JOIN `m222-recipe_variant3` v
		   ON v.`recvar-Id` = dl.`dl-RecipeVariant` AND v.`rec-Id` = dl.`rec-Id`
		 WHERE dr.`dr-Status` IN (\'Received\', \'Cancelled\')
		   AND dl.`dl-Status` IN (\'Received\', \'Cancelled\')
		   AND dr.`dr-Timestamp` >= ? AND dr.`dr-Timestamp` < ?
		 ORDER BY dr.`dr-Timestamp` DESC, dr.`dr-Id` DESC'
		);
		$startDateTime = $startDate->format('Y-m-d 00:00:00');
		$endDateTime = $endDate->format('Y-m-d 00:00:00');
		$dispatchRecordsQuery->bind_param('ss', $startDateTime, $endDateTime);
		$dispatchRecordsQuery->execute();
		$dispatchResult = $dispatchRecordsQuery->get_result();
		while ($record = $dispatchResult->fetch_assoc()) {
			$dispatchRecords[] = $record;
		}
		$dispatchRecordsQuery->close();
	} catch (mysqli_sql_exception $exception) {
		error_log('Dispatch records query error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'Dispatch records could not be loaded. Please try again.';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Dispatch Records · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.date-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-filter .cl-field { margin: 0; min-width: 170px; }
		.period-label { margin: 0 0 10px; color: var(--cl-muted); font-size: .9rem; }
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
				<h1 class="cl-title">Dispatch Records</h1>
				<p class="cl-subtitle">Dispatches from the kitchen that were received or cancelled.</p>
			</div>
		</header>
		<div class="cl-toolbar">
			<nav class="cl-tabs" aria-label="Filter dispatch records">
				<a href="dprecords.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=today" <?= $range === 'today' ? 'aria-current="page"' : '' ?>>Today</a>
				<a href="dprecords.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=week" <?= $range === 'week' ? 'aria-current="page"' : '' ?>>This week</a>
				<a href="dprecords.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=month" <?= $range === 'month' ? 'aria-current="page"' : '' ?>>This month</a>
			</nav>
			<form class="date-filter" method="get" action="dprecords.php">
				<?php if ($embedded): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
				<input type="hidden" name="range" value="day">
				<div class="cl-field">
					<label for="dispatch-date">Specific date</label>
					<input id="dispatch-date" name="date" type="date" value="<?= e($range === 'day' ? $selectedDate : '') ?>" required>
				</div>
				<button class="cl-btn cl-btn-secondary" type="submit">Show date</button>
			</form>
		</div>
		<?php if ($dateError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= e($dateError) ?></p><?php endif; ?>
		<p class="period-label">Showing: <strong><?= e($periodLabel) ?></strong></p>
		<div class="cl-table-wrap">
			<table class="cl-table">
				<thead>
					<tr>
						<th>Timestamp</th>
						<th>Product</th>
						<th>Variant</th>
						<th class="cl-num">Qty sent</th>
						<th class="cl-num">Qty received</th>
						<th>Expiration</th>
						<th>Retail cashier</th>
						<th>Approved by</th>
						<th>Status</th>
					</tr>
				</thead>
				<tbody>
				<?php if ($loadError !== ''): ?>
					<tr><td colspan="9"><p class="cl-alert cl-alert-danger" style="margin:0"><?= e($loadError) ?></p></td></tr>
				<?php elseif (!$dispatchRecords): ?>
					<tr><td colspan="9" class="cl-empty"><strong>No dispatch records</strong>Nothing was received or cancelled in this period.</td></tr>
				<?php else: ?>
					<?php foreach ($dispatchRecords as $record): ?>
						<?php $statusTone = ['received' => 'cl-tag-success', 'cancelled' => 'cl-tag-danger'][strtolower((string)$record['dr-Status'])] ?? 'cl-tag-neutral'; ?>
						<tr>
							<td class="cl-muted"><?php echo e($record['dr-Timestamp']); ?></td>
							<td class="cl-strong"><?php echo e($record['rec-Name']); ?></td>
							<td><?php echo e($record['recvar-Type'] ?? 'Unknown variant'); ?></td>
							<td class="cl-num"><?php echo e($record['dl-QtyToSend']); ?></td>
							<td class="cl-num"><?php echo e($record['dr-ReceivedQty']); ?></td>
							<td><?php echo e($record['dr-ExpiryDate']); ?></td>
							<td><?php echo e($record['cashierName']); ?></td>
							<td><?php echo e($record['managerName']); ?></td>
							<td><span class="cl-tag <?php echo $statusTone; ?>"><?php echo e($record['dr-Status']); ?></span></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
	</main>
</body>
</html>
