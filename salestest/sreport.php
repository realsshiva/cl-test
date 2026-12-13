<?php
require_once __DIR__ . '/../invtest/auth.php';
invtestRequireStaff();
require_once __DIR__ . '/../invtest/db.php';
require_once __DIR__ . '/kiosk_sales.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function reportMoney($amount): string
{
	return '₱' . number_format((float)$amount, 2);
}

$today = new DateTimeImmutable('today');
$loadError = '';
// The Tax accountability subsection is hidden for now (tax figures are not recorded yet).
// Set this to true to show it again.
$showTaxAccountability = false;

try {
	$databaseDateResult = $conn->query('SELECT CURDATE() AS `today`');
	$databaseDate = $databaseDateResult->fetch_assoc();
	if (!$databaseDate || !isset($databaseDate['today'])) {
		throw new RuntimeException('The database did not return its current date.');
	}
	$today = new DateTimeImmutable((string)$databaseDate['today']);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Sales report date lookup error: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'The sales report could not be loaded. Please try again.';
}

$periodInput = $_GET['period'] ?? 'today';
$period = is_string($periodInput) ? $periodInput : 'today';
if (!in_array($period, ['today', 'week', 'month', 'quarter', 'year'], true)) {
	$period = 'today';
}

$currentYear = (int)$today->format('Y');
$firstYear = 2026;
$lastYear = max($firstYear, $currentYear);
$yearInput = $_GET['year'] ?? (string)$firstYear;
$year = is_string($yearInput) && ctype_digit($yearInput) ? (int)$yearInput : $firstYear;
if ($year < $firstYear || $year > $lastYear) {
	$year = $firstYear;
}

$weeksInYear = (int)(new DateTimeImmutable($year . '-12-28'))->format('W');
$weekInput = $_GET['week'] ?? $today->format('W');
$week = is_string($weekInput) && ctype_digit($weekInput) ? (int)$weekInput : (int)$today->format('W');
if ($week < 1 || $week > $weeksInYear) {
	$week = 1;
}

$monthInput = $_GET['month'] ?? $today->format('n');
$month = is_string($monthInput) && ctype_digit($monthInput) ? (int)$monthInput : (int)$today->format('n');
if ($month < 1 || $month > 12) {
	$month = 1;
}

$quarterInput = $_GET['quarter'] ?? (string)((int)ceil((int)$today->format('n') / 3));
$quarter = is_string($quarterInput) && ctype_digit($quarterInput) ? (int)$quarterInput : 1;
if ($quarter < 1 || $quarter > 4) {
	$quarter = 1;
}

if ($period === 'week') {
	$startDate = (new DateTimeImmutable())->setISODate($year, $week);
	$periodLabel = sprintf('Week %d, %d', $week, $year);
} elseif ($period === 'month') {
	$startDate = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
	$periodLabel = $startDate->format('F Y');
} elseif ($period === 'quarter') {
	$quarterStartMonth = ($quarter - 1) * 3 + 1;
	$startDate = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $quarterStartMonth));
	$periodLabel = sprintf('Q%d %d', $quarter, $year);
} elseif ($period === 'year') {
	$startDate = new DateTimeImmutable($year . '-01-01');
	$periodLabel = (string)$year;
} elseif ($period === 'today') {
	$startDate = $today;
	$periodLabel = $today->format('F j, Y');
} else {
	$period = 'today';
	$startDate = $today;
	$periodLabel = $today->format('F j, Y');
}
$endDate = match ($period) {
	'week' => $startDate->modify('+1 week'),
	'month' => $startDate->modify('+1 month'),
	'quarter' => $startDate->modify('+3 months'),
	'year' => $startDate->modify('+1 year'),
	default => $startDate->modify('+1 day'),
};

$channelTotals = [
	'PoS-Retail' => ['orders' => 0, 'gross' => 0, 'discount' => 0, 'net' => 0],
	'PoS-Kiosk' => ['orders' => 0, 'gross' => 0, 'discount' => 0, 'net' => 0],
];
$paymentModeLabels = [
	'Cash' => 'Cash',
	'E-Wallet' => 'E-Wallet',
	'Bank' => 'Bank Transfer',
];
$paymentModeTotals = [
	'Cash' => 0.0,
	'E-Wallet' => 0.0,
	'Bank Transfer' => 0.0,
];
$kioskPaymentModeTotals = $paymentModeTotals;
$voidAdjustmentTotals = ['items' => 0, 'sales' => 0.0];
$kioskVoidAdjustmentTotals = ['items' => 0, 'sales' => 0.0];

if ($loadError === '') {
	try {
		$totalsQuery = $conn->prepare(
			'SELECT COUNT(*) AS `orders`,
			        COALESCE(SUM(`tm-GrossPrice`), 0) AS `gross`,
			        COALESCE(SUM(`tm-ScDiscount`), 0) AS `discount`,
			        COALESCE(SUM(`tm-AmountDue`), 0) AS `net`
			 FROM `m11.1-transaction_master2`
			 WHERE `tm-TransactionDate` >= ?
			   AND `tm-TransactionDate` < ?
			   AND `tm-Status` = ?'
		);
		$startDateTime = $startDate->format('Y-m-d 00:00:00');
		$endDateTime = $endDate->format('Y-m-d 00:00:00');
		$completedStatus = 'Completed';
		$totalsQuery->bind_param('sss', $startDateTime, $endDateTime, $completedStatus);
		$totalsQuery->execute();
		$retailTotals = $totalsQuery->get_result()->fetch_assoc();
		$totalsQuery->close();
		if (!$retailTotals) {
			throw new RuntimeException('The database did not return sales totals.');
		}
		$channelTotals['PoS-Retail'] = [
			'orders' => (int)$retailTotals['orders'],
			'gross' => (float)$retailTotals['gross'],
			'discount' => (float)$retailTotals['discount'],
			'net' => (float)$retailTotals['net'],
		];

		$paymentModesQuery = $conn->prepare(
			'SELECT `tm-PaymentMode`, COALESCE(SUM(`tm-AmountDue`), 0) AS `totalCollected`
			 FROM `m11.1-transaction_master2`
			 WHERE `tm-TransactionDate` >= ?
			   AND `tm-TransactionDate` < ?
			   AND `tm-Status` = ?
			 GROUP BY `tm-PaymentMode`'
		);
		$paymentModesQuery->bind_param('sss', $startDateTime, $endDateTime, $completedStatus);
		$paymentModesQuery->execute();
		$paymentModesResult = $paymentModesQuery->get_result();
		while ($paymentMode = $paymentModesResult->fetch_assoc()) {
			$mode = (string)$paymentMode['tm-PaymentMode'];
			if (!isset($paymentModeLabels[$mode])) {
				throw new RuntimeException('An unsupported payment mode was found in completed transactions.');
			}
			$paymentModeTotals[$paymentModeLabels[$mode]] = (float)$paymentMode['totalCollected'];
		}
		$paymentModesQuery->close();

		// PoS-Kiosk: orders paid at the kiosk counter (kiosktest/posk/kcounter.php), net of items
		// voided after payment (see kiosk_sales.php). No senior-citizen discount, so gross equals net.
		$kioskTotalsQuery = $conn->prepare(
			'SELECT COUNT(*) AS `orders`,
			        COALESCE(SUM(`ktm-AmountDue`), 0) AS `net`
			 FROM ' . KIOSK_SALES_SQL . ' AS `kiosk`
			 WHERE `ktm-TransactionDate` >= ?
			   AND `ktm-TransactionDate` < ?'
		);
		$kioskTotalsQuery->bind_param('ss', $startDateTime, $endDateTime);
		$kioskTotalsQuery->execute();
		$kioskTotals = $kioskTotalsQuery->get_result()->fetch_assoc();
		$kioskTotalsQuery->close();
		if (!$kioskTotals) {
			throw new RuntimeException('The database did not return kiosk sales totals.');
		}
		$channelTotals['PoS-Kiosk'] = [
			'orders' => (int)$kioskTotals['orders'],
			'gross' => (float)$kioskTotals['net'],
			'discount' => 0.0,
			'net' => (float)$kioskTotals['net'],
		];

		$kioskPaymentModesQuery = $conn->prepare(
			'SELECT `ktm-PaymentMode`, COALESCE(SUM(`ktm-AmountDue`), 0) AS `totalCollected`
			 FROM ' . KIOSK_SALES_SQL . ' AS `kiosk`
			 WHERE `ktm-TransactionDate` >= ?
			   AND `ktm-TransactionDate` < ?
			 GROUP BY `ktm-PaymentMode`'
		);
		$kioskPaymentModesQuery->bind_param('ss', $startDateTime, $endDateTime);
		$kioskPaymentModesQuery->execute();
		$kioskPaymentModesResult = $kioskPaymentModesQuery->get_result();
		while ($paymentMode = $kioskPaymentModesResult->fetch_assoc()) {
			$mode = (string)$paymentMode['ktm-PaymentMode'];
			if (!isset($paymentModeLabels[$mode])) {
				throw new RuntimeException('An unsupported payment mode was found in completed kiosk transactions.');
			}
			$kioskPaymentModeTotals[$paymentModeLabels[$mode]] = (float)$paymentMode['totalCollected'];
		}
		$kioskPaymentModesQuery->close();

		$voidTotalsQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`vm-Quantity`), 0) AS `voidedItems`,
			        COALESCE(SUM(
			            CASE WHEN `vm-VoidType` = ? THEN `vm-LineTotal` ELSE 0 END
			        ), 0) AS `voidedSales`
			 FROM `m12-void_master`
			 WHERE `vm-TransactionDate` >= ?
			   AND `vm-TransactionDate` < ?'
		);
		$postCheckoutType = 'Post-Checkout';
		$voidTotalsQuery->bind_param('sss', $postCheckoutType, $startDateTime, $endDateTime);
		$voidTotalsQuery->execute();
		$voidTotals = $voidTotalsQuery->get_result()->fetch_assoc();
		$voidTotalsQuery->close();
		if (!$voidTotals || !isset($voidTotals['voidedItems'], $voidTotals['voidedSales'])) {
			throw new RuntimeException('The database did not return void totals.');
		}
		$voidAdjustmentTotals = [
			'items' => (int)$voidTotals['voidedItems'],
			'sales' => (float)$voidTotals['voidedSales'],
		];

		// Kiosk voids (m14.5-kioskvoid_master): every voided item is counted; only items voided
		// after payment (Post-Checkout) take money off the sales.
		$kioskVoidTotalsQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`kvm-Quantity`), 0) AS `voidedItems`,
			        COALESCE(SUM(
			            CASE WHEN `kvm-VoidType` = ? THEN `kvm-LineTotal` ELSE 0 END
			        ), 0) AS `voidedSales`
			 FROM `m14.5-kioskvoid_master`
			 WHERE `kvm-Transactiondate` >= ?
			   AND `kvm-Transactiondate` < ?'
		);
		$kioskVoidTotalsQuery->bind_param('sss', $postCheckoutType, $startDateTime, $endDateTime);
		$kioskVoidTotalsQuery->execute();
		$kioskVoidTotals = $kioskVoidTotalsQuery->get_result()->fetch_assoc();
		$kioskVoidTotalsQuery->close();
		if (!$kioskVoidTotals || !isset($kioskVoidTotals['voidedItems'], $kioskVoidTotals['voidedSales'])) {
			throw new RuntimeException('The database did not return kiosk void totals.');
		}
		$kioskVoidAdjustmentTotals = [
			'items' => (int)$kioskVoidTotals['voidedItems'],
			'sales' => (float)$kioskVoidTotals['voidedSales'],
		];
	} catch (mysqli_sql_exception | RuntimeException $exception) {
		error_log('Sales report totals query error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'The sales report could not be loaded. Please try again.';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Sales Report · CakeLab Sales</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('sales'); ?>
	<style>
		.period-picker { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; }
		.period-picker .cl-field { margin: 0; min-width: 130px; }
		.report-stack { display: grid; gap: 20px; }
		.cl-table .cl-num { text-align: right; }
		.cl-table tbody th { color: var(--cl-ink); font-weight: 600; }
		.audit-subsection + .audit-subsection { margin-top: 22px; }
		.audit-subsection h3 { margin: 0 0 10px; color: var(--cl-text-2); font-size: .95rem; }
		.audit-subsection .cl-table-wrap { border: 1px solid var(--cl-border); border-radius: var(--cl-radius); }
		.channel-panel > .cl-table-wrap { border: 1px solid var(--cl-border); border-radius: var(--cl-radius); }
		.audit-placeholder { margin: 0; padding: 18px 16px; border: 1px dashed var(--cl-border-strong); border-radius: var(--cl-radius); background: var(--cl-surface-2); color: var(--cl-muted); font-size: .92rem; text-align: center; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/snav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Sales</p>
				<h1 class="cl-title">Sales Report</h1>
				<p class="cl-subtitle">Revenue by channel, payment modes and adjustments for the chosen period.</p>
			</div>
		</header>
		<form class="cl-toolbar time-filter" method="get" action="sreport.php" aria-label="Sales report time filter">
			<div class="cl-tabs" role="group" aria-label="Report period">
				<button type="submit" name="period" value="today" aria-pressed="<?= $period === 'today' ? 'true' : 'false' ?>">Today</button>
				<button type="submit" name="period" value="week" aria-pressed="<?= $period === 'week' ? 'true' : 'false' ?>">Weekly</button>
				<button type="submit" name="period" value="month" aria-pressed="<?= $period === 'month' ? 'true' : 'false' ?>">Month</button>
				<button type="submit" name="period" value="quarter" aria-pressed="<?= $period === 'quarter' ? 'true' : 'false' ?>">Quarter</button>
				<button type="submit" name="period" value="year" aria-pressed="<?= $period === 'year' ? 'true' : 'false' ?>">Year</button>
			</div>
			<div class="period-picker">
				<div class="cl-field">
					<label for="report-year">Year</label>
					<select id="report-year" name="year">
						<?php for ($optionYear = $firstYear; $optionYear <= $lastYear; $optionYear++): ?>
							<option value="<?= e($optionYear) ?>" <?= $year === $optionYear ? 'selected' : '' ?>><?= e($optionYear) ?></option>
						<?php endfor; ?>
					</select>
				</div>
				<?php if ($period === 'week'): ?>
					<div class="cl-field">
						<label for="report-week">Week</label>
						<select id="report-week" name="week">
							<?php for ($optionWeek = 1; $optionWeek <= $weeksInYear; $optionWeek++): ?>
								<option value="<?= e($optionWeek) ?>" <?= $week === $optionWeek ? 'selected' : '' ?>>Week <?= e($optionWeek) ?></option>
							<?php endfor; ?>
						</select>
					</div>
				<?php elseif ($period === 'month'): ?>
					<div class="cl-field">
						<label for="report-month">Month</label>
						<select id="report-month" name="month">
							<?php for ($optionMonth = 1; $optionMonth <= 12; $optionMonth++): ?>
								<option value="<?= e($optionMonth) ?>" <?= $month === $optionMonth ? 'selected' : '' ?>><?= e(date('F', mktime(0, 0, 0, $optionMonth, 1))) ?></option>
							<?php endfor; ?>
						</select>
					</div>
				<?php elseif ($period === 'quarter'): ?>
					<div class="cl-field">
						<label for="report-quarter">Quarter</label>
						<select id="report-quarter" name="quarter">
							<?php for ($optionQuarter = 1; $optionQuarter <= 4; $optionQuarter++): ?>
								<option value="<?= e($optionQuarter) ?>" <?= $quarter === $optionQuarter ? 'selected' : '' ?>>Q<?= e($optionQuarter) ?></option>
							<?php endfor; ?>
						</select>
					</div>
				<?php endif; ?>
				<?php if ($period !== 'today'): ?>
					<button class="cl-btn cl-btn-secondary" type="submit" name="period" value="<?= e($period) ?>">Show</button>
				<?php endif; ?>
			</div>
		</form>

		<div class="report-stack">
			<section class="cl-card cl-card-flush" aria-labelledby="revenue-summary-heading">
				<div class="cl-card-header">
					<div>
						<h2 class="cl-card-title" id="revenue-summary-heading">Segmented revenue summary</h2>
						<p class="cl-card-subtitle">Showing: <?= e($periodLabel) ?></p>
					</div>
				</div>
				<?php if ($loadError !== ''): ?>
					<div class="cl-card-body"><p class="cl-alert cl-alert-danger" style="margin:0" role="alert"><?= e($loadError) ?></p></div>
				<?php else: ?>
					<div class="cl-table-wrap">
						<table class="cl-table">
							<thead>
								<tr>
									<th scope="col">Channel</th>
									<th scope="col" class="cl-num">Total orders</th>
									<th scope="col" class="cl-num">Gross revenue</th>
									<th scope="col" class="cl-num">Total SC discount</th>
									<th scope="col" class="cl-num">Net revenue</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($channelTotals as $channel => $totals): ?>
									<tr>
										<th scope="row"><?= e($channel) ?></th>
										<td class="cl-num"><?= e($totals['orders']) ?></td>
										<td class="cl-num"><?= e(reportMoney($totals['gross'])) ?></td>
										<td class="cl-num"><?= e(reportMoney($totals['discount'])) ?></td>
										<td class="cl-num cl-strong"><?= e(reportMoney($totals['net'])) ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>

			<section class="cl-card" aria-labelledby="audit-heading">
				<div class="cl-card-header">
					<h2 class="cl-card-title" id="audit-heading">Audit &amp; disbursement ledger</h2>
					<nav class="cl-tabs channel-tabs" aria-label="Audit channel">
						<button type="button" data-channel-tab="retail" aria-controls="audit-retail" aria-pressed="true">PoS-Retail</button>
						<button type="button" data-channel-tab="kiosk" aria-controls="audit-kiosk" aria-pressed="false">PoS-Kiosk</button>
					</nav>
				</div>
				<div class="channel-panel" id="audit-retail" data-channel-panel="retail">
					<section class="audit-subsection" aria-labelledby="retail-payment-heading">
						<h3 id="retail-payment-heading"><?= $showTaxAccountability ? '(A) ' : '' ?>Payment mode breakdown</h3>
						<?php if ($loadError !== ''): ?>
							<p class="cl-alert cl-alert-danger" role="alert"><?= e($loadError) ?></p>
						<?php else: ?>
							<div class="cl-table-wrap">
								<table class="cl-table">
									<thead>
										<tr>
											<th scope="col">Payment mode</th>
											<th scope="col" class="cl-num">Total collected</th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ($paymentModeTotals as $mode => $total): ?>
											<tr>
												<th scope="row"><?= e($mode) ?></th>
												<td class="cl-num"><?= e(reportMoney($total)) ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</section>
					<?php if ($showTaxAccountability): ?>
					<section class="audit-subsection" aria-labelledby="retail-tax-heading">
						<h3 id="retail-tax-heading">(B) Tax accountability</h3>
						<p class="audit-placeholder">Tax figures are not recorded yet.</p>
					</section>
					<?php endif; ?>
				</div>
				<div class="channel-panel" id="audit-kiosk" data-channel-panel="kiosk" hidden>
					<section class="audit-subsection" aria-labelledby="kiosk-payment-heading">
						<h3 id="kiosk-payment-heading"><?= $showTaxAccountability ? '(A) ' : '' ?>Payment mode breakdown</h3>
						<?php if ($loadError !== ''): ?>
							<p class="cl-alert cl-alert-danger" role="alert"><?= e($loadError) ?></p>
						<?php else: ?>
							<div class="cl-table-wrap">
								<table class="cl-table">
									<thead>
										<tr>
											<th scope="col">Payment mode</th>
											<th scope="col" class="cl-num">Total collected</th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ($kioskPaymentModeTotals as $mode => $total): ?>
											<tr>
												<th scope="row"><?= e($mode) ?></th>
												<td class="cl-num"><?= e(reportMoney($total)) ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</section>
					<?php if ($showTaxAccountability): ?>
					<section class="audit-subsection" aria-labelledby="kiosk-tax-heading">
						<h3 id="kiosk-tax-heading">(B) Tax accountability</h3>
						<p class="audit-placeholder">Tax figures are not recorded yet.</p>
					</section>
					<?php endif; ?>
				</div>
			</section>

			<section class="cl-card" aria-labelledby="adjustments-heading">
				<div class="cl-card-header">
					<h2 class="cl-card-title" id="adjustments-heading">Operational adjustments tracker</h2>
					<nav class="cl-tabs channel-tabs" aria-label="Operational adjustments channel">
						<button type="button" data-adjustment-tab="retail" aria-controls="adjustments-retail" aria-pressed="true">PoS-Retail</button>
						<button type="button" data-adjustment-tab="kiosk" aria-controls="adjustments-kiosk" aria-pressed="false">PoS-Kiosk</button>
					</nav>
				</div>
				<div class="channel-panel" id="adjustments-retail" data-adjustment-panel="retail">
					<?php if ($loadError !== ''): ?>
						<p class="cl-alert cl-alert-danger" role="alert"><?= e($loadError) ?></p>
					<?php else: ?>
						<div class="cl-table-wrap">
							<table class="cl-table">
								<thead>
									<tr>
										<th scope="col">Adjustment</th>
										<th scope="col" class="cl-num">Total</th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<th scope="row">Total Voided Items</th>
										<td class="cl-num"><?= e($voidAdjustmentTotals['items']) ?></td>
									</tr>
									<tr>
										<th scope="row">Total Void Sales</th>
										<td class="cl-num"><?= e(reportMoney($voidAdjustmentTotals['sales'])) ?></td>
									</tr>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
				<div class="channel-panel" id="adjustments-kiosk" data-adjustment-panel="kiosk" hidden>
					<?php if ($loadError !== ''): ?>
						<p class="cl-alert cl-alert-danger" role="alert"><?= e($loadError) ?></p>
					<?php else: ?>
						<div class="cl-table-wrap">
							<table class="cl-table">
								<thead>
									<tr>
										<th scope="col">Adjustment</th>
										<th scope="col" class="cl-num">Total</th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<th scope="row">Total Voided Items</th>
										<td class="cl-num"><?= e($kioskVoidAdjustmentTotals['items']) ?></td>
									</tr>
									<tr>
										<th scope="row">Total Void Sales</th>
										<td class="cl-num"><?= e(reportMoney($kioskVoidAdjustmentTotals['sales'])) ?></td>
									</tr>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
			</section>
		</div>
	</main>
	<script>
		(function () {
			'use strict';

			const tabs = document.querySelectorAll('[data-channel-tab]');
			const panels = document.querySelectorAll('[data-channel-panel]');
			tabs.forEach(function (tab) {
				tab.addEventListener('click', function () {
					const selectedChannel = tab.dataset.channelTab;
					tabs.forEach(function (channelTab) {
						channelTab.setAttribute('aria-pressed', channelTab === tab ? 'true' : 'false');
					});
					panels.forEach(function (panel) {
						panel.hidden = panel.dataset.channelPanel !== selectedChannel;
					});
				});
			});

			const adjustmentTabs = document.querySelectorAll('[data-adjustment-tab]');
			const adjustmentPanels = document.querySelectorAll('[data-adjustment-panel]');
			adjustmentTabs.forEach(function (tab) {
				tab.addEventListener('click', function () {
					const selectedChannel = tab.dataset.adjustmentTab;
					adjustmentTabs.forEach(function (channelTab) {
						channelTab.setAttribute('aria-pressed', channelTab === tab ? 'true' : 'false');
					});
					adjustmentPanels.forEach(function (panel) {
						panel.hidden = panel.dataset.adjustmentPanel !== selectedChannel;
					});
				});
			});
		}());
	</script>
</body>
</html>
