<?php
require_once __DIR__ . '/pos_shift_helpers.php';
posRequireLogin();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function reportMoney(int $cents): string
{
	return '₱' . number_format($cents / 100, 2);
}

$embedded = ($_GET['embedded'] ?? '') === '1';
$rangeInput = $_GET['range'] ?? 'today';
$range = is_string($rangeInput) ? $rangeInput : 'today';
$dateInput = $_GET['date'] ?? '';
$selectedDate = is_string($dateInput) ? $dateInput : '';
$error = '';
$shifts = [];

try {
	$todayResult = $conn->query('SELECT CURDATE() AS `today`');
	$todayRow = $todayResult->fetch_assoc();
	if (!$todayRow || !isset($todayRow['today'])) {
		throw new RuntimeException('The database did not return its current date.');
	}
	$today = new DateTimeImmutable((string)$todayRow['today']);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('X-report date lookup failed: ' . $exception->getMessage());
	http_response_code(500);
	$error = 'X-reports could not be loaded.';
	$today = new DateTimeImmutable('today');
}

$dateError = '';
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

if ($error === '') {
	try {
		$start = $startDate->format('Y-m-d');
		$end = $endDate->format('Y-m-d');
		if (posIsOwner()) {
			$query = $conn->prepare(
				'SELECT `sxm-shiftId`
				 FROM `m16_shift_xmaster`
				 WHERE `sxm-businessDate` >= ? AND `sxm-businessDate` < ?
				 ORDER BY `sxm-businessDate` DESC, `sxm-shiftId` DESC'
			);
			$query->bind_param('ss', $start, $end);
		} else {
			$userId = (int)$_SESSION['pos_user_id'];
			$query = $conn->prepare(
				'SELECT `sxm-shiftId`
				 FROM `m16_shift_xmaster`
				 WHERE `ua-userID` = ? AND `sxm-businessDate` >= ? AND `sxm-businessDate` < ?
				 ORDER BY `sxm-businessDate` DESC, `sxm-shiftId` DESC'
			);
			$query->bind_param('iss', $userId, $start, $end);
		}
		$query->execute();
		$result = $query->get_result();
		while ($row = $result->fetch_assoc()) {
			$shifts[] = posGetShiftReport((int)$row['sxm-shiftId']);
		}
		$query->close();
	} catch (mysqli_sql_exception | RuntimeException $exception) {
		error_log('X-report query failed: ' . $exception->getMessage());
		http_response_code(500);
		$error = 'X-reports could not be loaded. Please try again.';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>X-Reports · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.date-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-filter .cl-field { margin: 0; min-width: 170px; }
		.period-label { margin: 0 0 10px; color: var(--cl-muted); font-size: .9rem; }
		.report-list { display: grid; gap: 16px; }
		.report-figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 28px; margin: 0; }
		.report-figures div { display: flex; justify-content: space-between; gap: 12px; padding: 9px 0; border-bottom: 1px solid var(--cl-border); }
		.report-figures dt { color: var(--cl-muted); }
		.report-figures dd { margin: 0; color: var(--cl-ink); font-weight: 600; text-align: right; font-variant-numeric: tabular-nums; }
		.report-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 16px; }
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
				<h1 class="cl-title">X-Reports</h1>
				<p class="cl-subtitle">Sales and cash drawer totals for each cashier shift.</p>
			</div>
		</header>
		<div class="cl-toolbar">
			<nav class="cl-tabs" aria-label="Filter X-reports">
				<a href="pxreport.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=today" <?= $range === 'today' ? 'aria-current="page"' : '' ?>>Today</a>
				<a href="pxreport.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=week" <?= $range === 'week' ? 'aria-current="page"' : '' ?>>This week</a>
				<a href="pxreport.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=month" <?= $range === 'month' ? 'aria-current="page"' : '' ?>>This month</a>
			</nav>
			<form class="date-filter" method="get">
				<?php if ($embedded): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
				<input type="hidden" name="range" value="day">
				<div class="cl-field">
					<label for="report-date">Specific date</label>
					<input id="report-date" name="date" type="date" value="<?= e($range === 'day' ? $selectedDate : '') ?>" required>
				</div>
				<button class="cl-btn cl-btn-secondary" type="submit">Show</button>
			</form>
		</div>
		<?php if ($dateError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= e($dateError) ?></p><?php endif; ?>
		<p class="period-label">Showing: <strong><?= e($periodLabel) ?></strong></p>
		<?php if ($error !== ''): ?>
			<p class="cl-alert cl-alert-danger" role="alert"><?= e($error) ?></p>
		<?php elseif (!$shifts): ?>
			<div class="cl-card cl-empty"><strong>No shifts</strong>No shifts found for this period.</div>
		<?php else: ?>
			<div class="report-list">
				<?php foreach ($shifts as $report):
					$shift = $report['shift'];
					$isOwner = posIsOwner();
					$canPrint = $isOwner || (
						(int)$shift['ua-userID'] === (int)$_SESSION['pos_user_id']
						&& $shift['sxm-businessDate'] === $today->format('Y-m-d')
						&& strtolower((string)$shift['sxm-status']) === 'closed'
					);
					$statusTone = strtolower((string)$shift['sxm-status']) === 'closed' ? 'cl-tag-neutral' : 'cl-tag-success';
				?>
					<section class="cl-card">
						<div class="cl-card-header">
							<div>
								<h2 class="cl-card-title">Shift #<?= e($shift['sxm-shiftNumber']) ?> (ID: <?= e($shift['sxm-shiftId']) ?>)</h2>
								<p class="cl-card-subtitle"><?= e($shift['sxm-businessDate']) ?> · <?= e($shift['ua-fullName']) ?></p>
							</div>
							<span class="cl-tag <?= $statusTone ?>"><?= e($shift['sxm-status']) ?></span>
						</div>
						<dl class="report-figures">
							<div><dt>Status</dt><dd><?= e($shift['sxm-status']) ?></dd></div>
							<div><dt>Transactions</dt><dd><?= e($report['transactionCount']) ?></dd></div>
							<div><dt>Gross Sales</dt><dd><?= e(reportMoney($report['grossSalesCents'])) ?></dd></div>
							<div><dt>Less: SC/PWD Discounts</dt><dd>-<?= e(reportMoney($report['scDiscountCents'])) ?></dd></div>
							<div><dt>Less: Voids</dt><dd><?= e($report['voidCount']) ?> · -<?= e(reportMoney($report['voidAmountCents'])) ?></dd></div>
							<div><dt>Net Sales (Non-VAT)</dt><dd><?= e(reportMoney($report['netSalesCents'])) ?></dd></div>
							<div><dt>Cash / E-wallet &amp; bank</dt><dd><?= e(reportMoney($report['cashSalesCents'])) ?> / <?= e(reportMoney($report['otherSalesCents'])) ?></dd></div>
							<div><dt>Expected / counted cash</dt><dd><?= e(reportMoney($report['expectedCashCents'])) ?> / <?= e(reportMoney($report['countedCashCents'])) ?></dd></div>
							<div><dt>Variance</dt><dd><?= e(reportMoney($report['varianceCents'])) ?></dd></div>
						</dl>
						<div class="report-actions">
							<?php if ($canPrint): ?>
								<a class="cl-btn cl-btn-primary cl-btn-sm" href="xreceipt.php?shiftId=<?= (int)$shift['sxm-shiftId'] ?>&amp;autoPrint=1" target="_blank" rel="noopener"><?= clIcon('print') ?>Print X-Report</a>
							<?php else: ?>
								<span class="cl-tag cl-tag-warning" aria-disabled="true">Available after today's shift closes</span>
							<?php endif; ?>
						</div>
					</section>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</main>
</body>
</html>
