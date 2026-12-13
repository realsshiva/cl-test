<?php
// krecords.php - Records of the kiosk counter.
//   New Stock     dispatches received (or cancelled) in Dispatch Receiving  (m19-kdispatch_record)
//   Transactions  orders paid at the Counter                                (m14.3-kiosktransaction_master)
//   Void Records  pre- and post-checkout voids, shown from custom/kvoid.php (m14.5-kioskvoid_master)
//   Shifts        cashier shifts                                            (m17.2-shift_zmaster)
//                 each row can reprint the Z-report of its business date (custom/zmaster.php)
// Each table has a timeframe filter and shows 10 rows per page.
require_once __DIR__ . '/../kiosk_auth.php';
kioskRequireShift();

$views = [
	'stock' => 'New Stock',
	'transactions' => 'Transactions',
	'void' => 'Void Records',
	'shifts' => 'Shifts',
];
$viewInput = $_GET['view'] ?? 'stock';
$view = is_string($viewInput) && isset($views[$viewInput]) ? $viewInput : 'stock';

$perPage = 10;
$page = kioskPageNumber();
$totalRows = 0;
$totalPages = 1;
$rows = [];
$summary = [];
$zReady = [];   // Shifts view: business date => its Z-report is complete (enough shifts, all closed)
$loadError = '';
$timeframe = ['range' => 'today', 'date' => '', 'start' => '', 'end' => '', 'label' => 'Today', 'error' => ''];

if ($view !== 'void') {
	try {
		$timeframe = kioskTimeframe();
		$start = $timeframe['start'];
		$end = $timeframe['end'];

		if ($view === 'stock') {
			$summaryQuery = $conn->prepare(
				'SELECT COUNT(*) AS `total`,
				        COALESCE(SUM(CASE WHEN `kdr-Status` = \'Received\' THEN `kdr-ReceivedQty` ELSE 0 END), 0) AS `unitsReceived`,
				        COALESCE(SUM(CASE WHEN `kdr-Status` = \'Cancelled\' THEN 1 ELSE 0 END), 0) AS `cancelled`
				 FROM `m19-kdispatch_record`
				 WHERE `kdr-Timestamp` >= ? AND `kdr-Timestamp` < ?'
			);
			$summaryQuery->bind_param('ss', $start, $end);
			$summaryQuery->execute();
			$summary = $summaryQuery->get_result()->fetch_assoc();
			$summaryQuery->close();
			$totalRows = (int)$summary['total'];
			$totalPages = max(1, (int)ceil($totalRows / $perPage));
			$page = min($page, $totalPages);
			$offset = ($page - 1) * $perPage;

			$rowQuery = $conn->prepare(
				'SELECT k.`kdr-Id`, k.`kdr-Timestamp`, k.`kdr-ReceivedQty`, k.`kdr-Expiry`, k.`kdr-Status`,
				        dl.`dl-QtyToSend`, dl.`dl-RecipeVariant`, r.`rec-Name`, v.`recvar-Type`,
				        COALESCE(u.`ua-fullName`, \'Not recorded\') AS `receivedBy`,
				        EXISTS (SELECT 1 FROM `m13.3-cakefamily_variant` s WHERE s.`recvar-Id` = dl.`dl-RecipeVariant`) AS `isStandard`,
				        EXISTS (SELECT 1 FROM `m13.6-custom_cake_variant` c WHERE c.`recvar-Id` = dl.`dl-RecipeVariant`) AS `isCustom`
				 FROM `m19-kdispatch_record` k
				 JOIN `m8-dispatch_log` dl ON dl.`dl-Id` = k.`dl-Id`
				 LEFT JOIN `m22-recipe_master` r ON r.`rec-Id` = dl.`rec-Id`
				 LEFT JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = dl.`dl-RecipeVariant`
				 LEFT JOIN `m15-user_account` u ON u.`ua-userID` = k.`ua-userID`
				 WHERE k.`kdr-Timestamp` >= ? AND k.`kdr-Timestamp` < ?
				 ORDER BY k.`kdr-Timestamp` DESC, k.`kdr-Id` DESC
				 LIMIT ? OFFSET ?'
			);
			$rowQuery->bind_param('ssii', $start, $end, $perPage, $offset);
			$rowQuery->execute();
			$rows = $rowQuery->get_result()->fetch_all(MYSQLI_ASSOC);
			$rowQuery->close();
		} elseif ($view === 'transactions') {
			$summaryQuery = $conn->prepare(
				'SELECT COUNT(*) AS `total`,
				        COALESCE(SUM(t.`ktm-AmountDue`), 0) AS `amountDue`,
				        COALESCE(SUM((SELECT COALESCE(SUM(x.`kvm-LineTotal`), 0)
				                      FROM `m14.5-kioskvoid_master` x
				                      WHERE x.`ktm-TransactionId` = t.`ktm-TransactionId`
				                        AND x.`kvm-VoidType` = \'Post-Checkout\')), 0) AS `voided`
				 FROM `m14.3-kiosktransaction_master` t
				 WHERE t.`ktm-TransactionDate` >= ? AND t.`ktm-TransactionDate` < ?'
			);
			$summaryQuery->bind_param('ss', $start, $end);
			$summaryQuery->execute();
			$summary = $summaryQuery->get_result()->fetch_assoc();
			$summaryQuery->close();
			$totalRows = (int)$summary['total'];
			$totalPages = max(1, (int)ceil($totalRows / $perPage));
			$page = min($page, $totalPages);
			$offset = ($page - 1) * $perPage;

			$rowQuery = $conn->prepare(
				'SELECT t.`ktm-TransactionId`, t.`ktm-TransactionDate`, t.`ktm-InvoiceNo`, t.`ktm-AmountDue`,
				        t.`ktm-PaymentMode`, t.`ktm-ReferenceNo`, t.`ktm-Status`,
				        m.`kcm-OrderTicketNo`, m.`kcm-ClientName`,
				        COALESCE(u.`ua-fullName`, \'Not recorded\') AS `cashierName`,
				        COALESCE(vd.`voided`, 0) AS `voided`
				 FROM `m14.3-kiosktransaction_master` t
				 JOIN `m14-kioskcart_master` m ON m.`kcm-OrderId` = t.`kcm-OrderId`
				 LEFT JOIN `m15-user_account` u ON u.`ua-userID` = t.`ua-userID`
				 LEFT JOIN (
				     SELECT `ktm-TransactionId`, SUM(`kvm-LineTotal`) AS `voided`
				     FROM `m14.5-kioskvoid_master`
				     WHERE `kvm-VoidType` = \'Post-Checkout\' AND `ktm-TransactionId` IS NOT NULL
				     GROUP BY `ktm-TransactionId`
				 ) vd ON vd.`ktm-TransactionId` = t.`ktm-TransactionId`
				 WHERE t.`ktm-TransactionDate` >= ? AND t.`ktm-TransactionDate` < ?
				 ORDER BY t.`ktm-TransactionDate` DESC, t.`ktm-TransactionId` DESC
				 LIMIT ? OFFSET ?'
			);
			$rowQuery->bind_param('ssii', $start, $end, $perPage, $offset);
			$rowQuery->execute();
			$rows = $rowQuery->get_result()->fetch_all(MYSQLI_ASSOC);
			$rowQuery->close();
		} else {
			$startDate = substr($start, 0, 10);
			$endDate = substr($end, 0, 10);
			$countQuery = $conn->prepare(
				'SELECT COUNT(*) AS `total`,
				        COALESCE(SUM(CASE WHEN `szm-Status` = \'Open\' THEN 1 ELSE 0 END), 0) AS `openCount`
				 FROM `m17.2-shift_zmaster`
				 WHERE `szm-BusinessDate` >= ? AND `szm-BusinessDate` < ?'
			);
			$countQuery->bind_param('ss', $startDate, $endDate);
			$countQuery->execute();
			$summary = $countQuery->get_result()->fetch_assoc();
			$countQuery->close();
			$totalRows = (int)$summary['total'];
			$totalPages = max(1, (int)ceil($totalRows / $perPage));
			$page = min($page, $totalPages);
			$offset = ($page - 1) * $perPage;

			$rowQuery = $conn->prepare(
				'SELECT `szm-zreportId` FROM `m17.2-shift_zmaster`
				 WHERE `szm-BusinessDate` >= ? AND `szm-BusinessDate` < ?
				 ORDER BY `szm-BusinessDate` DESC, `szm-zreportId` DESC
				 LIMIT ? OFFSET ?'
			);
			$rowQuery->bind_param('ssii', $startDate, $endDate, $perPage, $offset);
			$rowQuery->execute();
			$shiftIds = array_column($rowQuery->get_result()->fetch_all(MYSQLI_ASSOC), 'szm-zreportId');
			$rowQuery->close();
			// Figures come from the shift's transactions and voids, as on the Z-report.
			foreach ($shiftIds as $shiftId) {
				$rows[] = kioskShiftReport((int)$shiftId);
			}

			// Which of the listed business dates have a finished Z-report (the rule of kioskDailyZState()).
			$dates = array_values(array_unique(array_map(
				static fn(array $report): string => (string)$report['shift']['szm-BusinessDate'],
				$rows
			)));
			if ($dates !== []) {
				$readyQuery = $conn->prepare(
					'SELECT `szm-BusinessDate` AS `businessDate`, COUNT(*) AS `total`,
					        COALESCE(SUM(CASE WHEN `szm-Status` = \'Closed\' THEN 1 ELSE 0 END), 0) AS `closedCount`
					 FROM `m17.2-shift_zmaster`
					 WHERE `szm-BusinessDate` IN (' . implode(', ', array_fill(0, count($dates), '?')) . ')
					 GROUP BY `szm-BusinessDate`'
				);
				$readyQuery->bind_param(str_repeat('s', count($dates)), ...$dates);
				$readyQuery->execute();
				foreach ($readyQuery->get_result()->fetch_all(MYSQLI_ASSOC) as $day) {
					$zReady[(string)$day['businessDate']] = (int)$day['total'] >= KIOSK_MIN_SHIFTS_FOR_Z
						&& (int)$day['closedCount'] === (int)$day['total'];
				}
				$readyQuery->close();
			}
		}
	} catch (mysqli_sql_exception | RuntimeException $exception) {
		error_log('Kiosk records could not be loaded: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'These records could not be loaded. Please try again.';
		$rows = [];
	}
}

$timeQuery = ['range' => $timeframe['range']];
if ($timeframe['range'] === 'day') {
	$timeQuery['date'] = $timeframe['date'];
}
$pagerQuery = ['view' => $view] + $timeQuery;

// Date over time, as HTML (both parts come from date(), nothing to escape).
function recordsTime($value): string
{
	if ($value === null || $value === '') {
		return '—';
	}
	$time = strtotime((string)$value);
	return date('M j, Y', $time) . '<br>' . date('g:i A', $time);
}

$paymentModeLabels = ['Cash' => 'Cash', 'E-Wallet' => 'E-Wallet', 'Bank' => 'Bank Transfer'];
$viewSubtitles = [
	'stock' => 'Dispatches from the kitchen that were received into kiosk stock, or cancelled.',
	'transactions' => 'Kiosk orders paid at the Counter, with any post-checkout voids deducted.',
	'void' => '',
	'shifts' => 'Cashier shifts with their opening cash, counted cash and net sales. Reprint the Z-report of a past day from any of its shifts.',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Records · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		/* Void Records is a separate page shown in a frame; it draws its own cards on the canvas. */
		.records-content { display: block; width: 100%; min-height: 420px; border: 0; background: transparent; }
		.records-table { font-size: .9rem; }
		.records-table th, .records-table td { padding: 10px; }
		.records-table > thead th { white-space: normal; }
		.records-date { white-space: nowrap; }
		.records-summary { display: flex; flex-wrap: wrap; gap: 4px 18px; }
		.records-negative { color: var(--cl-danger-dark); }
	</style>
</head>
<body>
	<?php include __DIR__ . '/../kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Kiosk</p>
				<h1 class="cl-title">Records</h1>
				<p class="cl-subtitle">New stock received, paid transactions, voids and cashier shifts of the kiosk counter.</p>
			</div>
		</header>
		<nav class="cl-pagetabs" aria-label="Record sections">
			<?php foreach ($views as $viewKey => $viewLabel): ?>
				<a href="krecords.php?view=<?= kioskEscape($viewKey) ?>"<?= $view === $viewKey ? ' aria-current="page"' : '' ?>><?= kioskEscape($viewLabel) ?></a>
			<?php endforeach; ?>
		</nav>

		<?php if ($view === 'void'): ?>
			<iframe class="records-content" data-cl-autoheight
				src="<?= KIOSK_BASE ?>/custom/kvoid.php?embedded=1"
				title="Void Records">
			</iframe>
		<?php else: ?>
			<?= kioskTimeframeToolbar('krecords.php', $timeframe, ['view' => $view]) ?>
			<?php if ($timeframe['error'] !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($timeframe['error']) ?></p><?php endif; ?>
			<?php if ($loadError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></p><?php endif; ?>
			<p class="kiosk-period">Showing: <strong><?= kioskEscape($timeframe['label']) ?></strong></p>

			<section class="cl-card cl-card-flush" aria-labelledby="records-heading">
				<div class="cl-card-header">
					<div>
						<h2 class="cl-card-title" id="records-heading"><?= kioskEscape($views[$view]) ?></h2>
						<p class="cl-card-subtitle"><?= kioskEscape($viewSubtitles[$view]) ?></p>
					</div>
					<?php if ($view === 'stock'): ?>
						<a class="cl-btn cl-btn-secondary cl-btn-sm" href="<?= KIOSK_BASE ?>/kdispatchreceiver.php"><?= clIcon('truck') ?>Dispatch Receiving</a>
					<?php elseif ($view === 'shifts'): ?>
						<a class="cl-btn cl-btn-secondary cl-btn-sm" href="<?= KIOSK_BASE ?>/custom/zmaster.php"><?= clIcon('chart') ?>Z-Report</a>
					<?php endif; ?>
				</div>

				<?php if ($view === 'stock'): ?>
					<div class="cl-table-wrap">
						<table class="cl-table records-table">
							<thead>
								<tr>
									<th scope="col">Timestamp</th>
									<th scope="col">Product</th>
									<th scope="col">Variant</th>
									<th scope="col">Type</th>
									<th scope="col" class="cl-num">Qty dispatched</th>
									<th scope="col" class="cl-num">Qty received</th>
									<th scope="col">Expiration</th>
									<th scope="col">Received by</th>
									<th scope="col">Status</th>
								</tr>
							</thead>
							<tbody>
							<?php if ($rows === []): ?>
								<tr><td colspan="9" class="cl-empty"><strong>No new stock</strong>Nothing was received or cancelled in this timeframe.</td></tr>
							<?php else: ?>
								<?php foreach ($rows as $record): ?>
									<?php
									$statusTone = ['received' => 'cl-tag-success', 'cancelled' => 'cl-tag-danger'][strtolower((string)$record['kdr-Status'])] ?? 'cl-tag-neutral';
									$stockType = (int)$record['isStandard'] === 1 ? 'Standard cake' : ((int)$record['isCustom'] === 1 ? 'Custom cake' : 'Not matched');
									$short = (int)$record['dl-QtyToSend'] - (int)$record['kdr-ReceivedQty'];
									?>
									<tr>
										<td class="cl-muted records-date"><?= recordsTime($record['kdr-Timestamp']) ?></td>
										<td class="cl-strong"><?= kioskEscape($record['rec-Name'] ?? 'Unknown recipe') ?></td>
										<td><?= kioskEscape($record['recvar-Type'] ?? ($record['dl-RecipeVariant'] ?? 'Unknown variant')) ?></td>
										<td><span class="cl-tag <?= $stockType === 'Custom cake' ? 'cl-tag-accent' : 'cl-tag-neutral' ?> cl-tag-plain"><?= kioskEscape($stockType) ?></span></td>
										<td class="cl-num"><?= (int)$record['dl-QtyToSend'] ?></td>
										<td class="cl-num"><?= (int)$record['kdr-ReceivedQty'] ?><?php if ((string)$record['kdr-Status'] === 'Received' && $short > 0): ?> <small class="records-negative">(<?= $short ?> short)</small><?php endif; ?></td>
										<td class="kiosk-nowrap"><?= kioskEscape(date('M j, Y', strtotime((string)$record['kdr-Expiry']))) ?></td>
										<td><?= kioskEscape($record['receivedBy']) ?></td>
										<td><span class="cl-tag <?= $statusTone ?>"><?= kioskEscape($record['kdr-Status']) ?></span></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
							</tbody>
						</table>
					</div>
					<div class="cl-card-footer kiosk-table-footer">
						<span class="records-summary">
							<span>Records: <strong><?= number_format($totalRows) ?></strong></span>
							<span>Units received: <strong><?= number_format((int)($summary['unitsReceived'] ?? 0)) ?></strong></span>
							<span>Cancelled dispatches: <strong><?= number_format((int)($summary['cancelled'] ?? 0)) ?></strong></span>
						</span>
						<?= kioskPager('krecords.php', $pagerQuery, $page, $totalPages) ?>
					</div>

				<?php elseif ($view === 'transactions'): ?>
					<div class="cl-table-wrap">
						<table class="cl-table records-table">
							<thead>
								<tr>
									<th scope="col">Date</th>
									<th scope="col">Invoice</th>
									<th scope="col">Ticket</th>
									<th scope="col">Client</th>
									<th scope="col" class="cl-num">Amount due</th>
									<th scope="col" class="cl-num">Voided</th>
									<th scope="col" class="cl-num">Net</th>
									<th scope="col">Payment</th>
									<th scope="col">Status</th>
									<th scope="col">Cashier</th>
									<th scope="col"><span class="cl-sr-only">Receipt</span></th>
								</tr>
							</thead>
							<tbody>
							<?php if ($rows === []): ?>
								<tr><td colspan="11" class="cl-empty"><strong>No transactions</strong>No kiosk order was paid in this timeframe.</td></tr>
							<?php else: ?>
								<?php foreach ($rows as $transaction): ?>
									<?php
									$status = (string)$transaction['ktm-Status'];
									$statusTone = ['Order Pending' => 'cl-tag-warning', 'Completed' => 'cl-tag-success', 'Voided Order' => 'cl-tag-danger'][$status] ?? 'cl-tag-neutral';
									$dueCents = kioskAmountToCents($transaction['ktm-AmountDue']);
									$voidedCents = kioskAmountToCents($transaction['voided']);
									$mode = (string)$transaction['ktm-PaymentMode'];
									$clientName = trim((string)($transaction['kcm-ClientName'] ?? ''));
									?>
									<tr>
										<td class="cl-muted records-date"><?= recordsTime($transaction['ktm-TransactionDate']) ?></td>
										<td class="cl-strong kiosk-nowrap"><?= kioskEscape($transaction['ktm-InvoiceNo']) ?></td>
										<td>#<?= (int)$transaction['kcm-OrderTicketNo'] ?></td>
										<td><?= $clientName !== '' ? kioskEscape($clientName) : '<span class="cl-muted">—</span>' ?></td>
										<td class="cl-num"><?= kioskEscape(kioskMoneyCents($dueCents)) ?></td>
										<td class="cl-num<?= $voidedCents > 0 ? ' records-negative' : '' ?>"><?= $voidedCents > 0 ? '-' . kioskEscape(kioskMoneyCents($voidedCents)) : '—' ?></td>
										<td class="cl-num cl-strong"><?= kioskEscape(kioskMoneyCents($dueCents - $voidedCents)) ?></td>
										<td class="kiosk-nowrap"><?= kioskEscape($paymentModeLabels[$mode] ?? $mode) ?><?php if (trim((string)$transaction['ktm-ReferenceNo']) !== ''): ?><br><small class="cl-muted">Ref. <?= kioskEscape($transaction['ktm-ReferenceNo']) ?></small><?php endif; ?></td>
										<td><span class="cl-tag <?= $statusTone ?>"><?= kioskEscape($status) ?></span></td>
										<td><?= kioskEscape($transaction['cashierName']) ?></td>
										<td><a class="cl-btn cl-btn-secondary cl-btn-sm" href="<?= KIOSK_BASE ?>/posk/kreceipt.php?transactionId=<?= (int)$transaction['ktm-TransactionId'] ?>&amp;copy=1" target="_blank" rel="noopener"><?= clIcon('receipt') ?>Receipt copy</a></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
							</tbody>
						</table>
					</div>
					<?php
					$sumDueCents = kioskAmountToCents($summary['amountDue'] ?? 0);
					$sumVoidedCents = kioskAmountToCents($summary['voided'] ?? 0);
					?>
					<div class="cl-card-footer kiosk-table-footer">
						<span class="records-summary">
							<span>Transactions: <strong><?= number_format($totalRows) ?></strong></span>
							<span>Amount due: <strong><?= kioskEscape(kioskMoneyCents($sumDueCents)) ?></strong></span>
							<span>Voided: <strong><?= $sumVoidedCents > 0 ? '-' : '' ?><?= kioskEscape(kioskMoneyCents($sumVoidedCents)) ?></strong></span>
							<span>Net sales: <strong><?= kioskEscape(kioskMoneyCents($sumDueCents - $sumVoidedCents)) ?></strong></span>
						</span>
						<?= kioskPager('krecords.php', $pagerQuery, $page, $totalPages) ?>
					</div>

				<?php else: ?>
					<div class="cl-table-wrap">
						<table class="cl-table records-table">
							<thead>
								<tr>
									<th scope="col">Business date</th>
									<th scope="col">Shift</th>
									<th scope="col">Cashier</th>
									<th scope="col">Opened</th>
									<th scope="col">Closed</th>
									<th scope="col" class="cl-num">Opening cash</th>
									<th scope="col" class="cl-num">Expected cash</th>
									<th scope="col" class="cl-num">Counted cash</th>
									<th scope="col" class="cl-num">Variance</th>
									<th scope="col" class="cl-num">Net sales</th>
									<th scope="col">Status</th>
									<th scope="col"><span class="cl-sr-only">Z-Report</span></th>
								</tr>
							</thead>
							<tbody>
							<?php if ($rows === []): ?>
								<tr><td colspan="12" class="cl-empty"><strong>No shifts</strong>No cashier shift was opened in this timeframe.</td></tr>
							<?php else: ?>
								<?php foreach ($rows as $report): ?>
									<?php
									$shift = $report['shift'];
									$isClosed = $report['isClosed'];
									$shiftDate = (string)$shift['szm-BusinessDate'];
									// Same rule as the Z-Report page: the owner sees any day, a cashier only a finished one.
									$canReprintZ = kioskIsOwner() || ($zReady[$shiftDate] ?? false);
									?>
									<tr>
										<td class="cl-strong kiosk-nowrap"><?= kioskEscape(date('M j, Y', strtotime((string)$shift['szm-BusinessDate']))) ?></td>
										<td class="kiosk-nowrap">Shift #<?= (int)$shift['shiftNumber'] ?></td>
										<td><?= kioskEscape($shift['cashierName']) ?></td>
										<td class="cl-muted records-date"><?= recordsTime($shift['szm-OpenedTime']) ?></td>
										<td class="cl-muted records-date"><?= recordsTime($shift['szm-ClosedTime']) ?></td>
										<td class="cl-num"><?= kioskEscape(kioskMoneyCents($report['openingCashCents'])) ?></td>
										<td class="cl-num"><?= kioskEscape(kioskMoneyCents($report['expectedCashCents'])) ?></td>
										<td class="cl-num"><?= $isClosed ? kioskEscape(kioskMoneyCents($report['countedCashCents'])) : '—' ?></td>
										<td class="cl-num<?= $isClosed && $report['varianceCents'] < 0 ? ' records-negative' : '' ?>"><?= $isClosed ? kioskEscape(kioskMoneyCents($report['varianceCents'])) : '—' ?></td>
										<td class="cl-num cl-strong"><?= kioskEscape(kioskMoneyCents($report['netSalesCents'])) ?></td>
										<td><span class="cl-tag <?= $isClosed ? 'cl-tag-neutral' : 'cl-tag-success' ?>"><?= kioskEscape($shift['szm-Status']) ?></span></td>
										<td class="kiosk-nowrap">
											<?php if ($canReprintZ): ?>
												<a class="cl-btn cl-btn-secondary cl-btn-sm" href="<?= KIOSK_BASE ?>/custom/zmaster.php?date=<?= kioskEscape($shiftDate) ?>&amp;reprint=1" target="_blank" rel="noopener" title="Print the Z-report of <?= kioskEscape(date('M j, Y', strtotime($shiftDate))) ?> again"><?= clIcon('print') ?>Reprint Z</a>
											<?php else: ?>
												<small class="cl-muted" title="The Z-report can be printed once every shift of this day is closed.">Day not closed</small>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
							</tbody>
						</table>
					</div>
					<div class="cl-card-footer kiosk-table-footer">
						<span class="records-summary">
							<span>Shifts: <strong><?= number_format($totalRows) ?></strong></span>
							<span>Still open: <strong><?= number_format((int)($summary['openCount'] ?? 0)) ?></strong></span>
						</span>
						<?= kioskPager('krecords.php', $pagerQuery, $page, $totalPages) ?>
					</div>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	</main>
	<?php if ($view === 'void') { clFrameAutoHeightScript(); } ?>
</body>
</html>
