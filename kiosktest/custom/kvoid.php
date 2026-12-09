<?php
// kvoid.php - Void Records of the kiosk (m14.5-kioskvoid_master). Read-only.
//   Pre-Checkout:  a line (or a whole order) removed at the Counter while the order was still
//                  waiting for payment. Nothing was paid, so sales are not affected.
//   Post-Checkout: a line voided from a paid order in Order Pending. Its amount is deducted
//                  from sales and shows on the receipt.
// Also shown inside Records (krecords.php?view=void) with ?embedded=1.
require_once __DIR__ . '/../kiosk_auth.php';
kioskRequireShift();

$embedded = ($_GET['embedded'] ?? '') === '1';
$typeOptions = ['all' => 'All voids', 'pre' => 'Pre-Checkout', 'post' => 'Post-Checkout'];
$typeValues = ['pre' => 'Pre-Checkout', 'post' => 'Post-Checkout'];
$typeInput = $_GET['type'] ?? 'all';
$type = is_string($typeInput) && isset($typeOptions[$typeInput]) ? $typeInput : 'all';

$perPage = 10;
$page = kioskPageNumber();
$totalRecords = 0;
$totalPages = 1;
$voidRecords = [];
$totalVoidedSales = 0.0;
$postCount = 0;
$preCount = 0;
$preAmount = 0.0;
$loadError = '';
$timeframe = ['range' => 'today', 'date' => '', 'start' => '', 'end' => '', 'label' => 'Today', 'error' => ''];

try {
	$timeframe = kioskTimeframe();

	$where = 'v.`kvm-Transactiondate` >= ? AND v.`kvm-Transactiondate` < ?';
	$types = 'ss';
	$values = [$timeframe['start'], $timeframe['end']];
	if (isset($typeValues[$type])) {
		$where .= ' AND v.`kvm-VoidType` = ?';
		$types .= 's';
		$values[] = $typeValues[$type];
	}

	$countQuery = $conn->prepare('SELECT COUNT(*) AS `total` FROM `m14.5-kioskvoid_master` v WHERE ' . $where);
	$countQuery->bind_param($types, ...$values);
	$countQuery->execute();
	$totalRecords = (int)$countQuery->get_result()->fetch_assoc()['total'];
	$countQuery->close();

	$totalPages = max(1, (int)ceil($totalRecords / $perPage));
	$page = min($page, $totalPages);
	$offset = ($page - 1) * $perPage;

	$recordsQuery = $conn->prepare(
		'SELECT v.`kvm-Id`, v.`kvm-Transactiondate`, v.`kvm-VoidType`, v.`kvm-ProductId`,
		        v.`kvm-ProductName`, v.`kvm-UnitPrice`, v.`kvm-Quantity`, v.`kvm-LineTotal`,
		        v.`kvm-Reason`, m.`kcm-OrderTicketNo`, t.`ktm-InvoiceNo`,
		        COALESCE(u.`ua-fullName`, \'Not recorded\') AS `voidedBy`
		 FROM `m14.5-kioskvoid_master` v
		 LEFT JOIN `m14.3-kiosktransaction_master` t ON t.`ktm-TransactionId` = v.`ktm-TransactionId`
		 LEFT JOIN `m14-kioskcart_master` m ON m.`kcm-OrderId` = COALESCE(v.`kcm-OrderId`, t.`kcm-OrderId`)
		 LEFT JOIN `m15-user_account` u ON u.`ua-userID` = v.`ua-userID`
		 WHERE ' . $where . '
		 ORDER BY v.`kvm-Transactiondate` DESC, v.`kvm-Id` DESC
		 LIMIT ? OFFSET ?'
	);
	$rowTypes = $types . 'ii';
	$rowValues = array_merge($values, [$perPage, $offset]);
	$recordsQuery->bind_param($rowTypes, ...$rowValues);
	$recordsQuery->execute();
	$voidRecords = $recordsQuery->get_result()->fetch_all(MYSQLI_ASSOC);
	$recordsQuery->close();

	// Totals cover the whole timeframe, whatever type tab or page is showing.
	$totalsQuery = $conn->prepare(
		'SELECT COALESCE(SUM(CASE WHEN `kvm-VoidType` = \'Post-Checkout\' THEN `kvm-LineTotal` ELSE 0 END), 0) AS `postAmount`,
		        COALESCE(SUM(CASE WHEN `kvm-VoidType` = \'Post-Checkout\' THEN 1 ELSE 0 END), 0) AS `postCount`,
		        COALESCE(SUM(CASE WHEN `kvm-VoidType` = \'Pre-Checkout\' THEN `kvm-LineTotal` ELSE 0 END), 0) AS `preAmount`,
		        COALESCE(SUM(CASE WHEN `kvm-VoidType` = \'Pre-Checkout\' THEN 1 ELSE 0 END), 0) AS `preCount`
		 FROM `m14.5-kioskvoid_master`
		 WHERE `kvm-Transactiondate` >= ? AND `kvm-Transactiondate` < ?'
	);
	$totalsQuery->bind_param('ss', $timeframe['start'], $timeframe['end']);
	$totalsQuery->execute();
	$totals = $totalsQuery->get_result()->fetch_assoc();
	$totalsQuery->close();
	$totalVoidedSales = (float)$totals['postAmount'];
	$postCount = (int)$totals['postCount'];
	$preAmount = (float)$totals['preAmount'];
	$preCount = (int)$totals['preCount'];
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Kiosk void records could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Void records could not be loaded. Please try again.';
}

// Parameters every link on the page keeps.
$baseQuery = [];
if ($embedded) {
	$baseQuery['embedded'] = '1';
}
$timeQuery = ['range' => $timeframe['range']];
if ($timeframe['range'] === 'day') {
	$timeQuery['date'] = $timeframe['date'];
}
$typeQuery = $type !== 'all' ? ['type' => $type] : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Void Records · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		.void-table { font-size: .84rem; }
		.void-table th, .void-table td { padding: 9px 7px; }
		.void-table th:first-child, .void-table td:first-child { padding-left: 14px; }
		.void-table th:last-child, .void-table td:last-child { padding-right: 14px; }
		.void-table .cl-tag { font-size: .74rem; white-space: nowrap; }
		.void-product { min-width: 8rem; }
		.void-table > thead th { white-space: normal; }
		.void-date { min-width: 6rem; }
		.void-reason { min-width: 9rem; max-width: 18rem; white-space: normal; overflow-wrap: anywhere; }
		.void-type-tabs { margin: 0 0 12px; }
		.void-totals { margin-top: 16px; }
	</style>
</head>
<body<?= $embedded ? ' class="cl-embedded"' : '' ?>>
	<?php if (!$embedded): ?>
		<?php include __DIR__ . '/../kiosk_nav.php'; ?>
	<?php endif; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<?php if ($embedded): ?>
					<p class="cl-eyebrow">Records</p>
				<?php else: ?>
					<?= clCrumbs([['Records', KIOSK_BASE . '/posk/krecords.php?view=void'], ['Void Records']]) ?>
				<?php endif; ?>
				<h1 class="cl-title">Void Records</h1>
				<p class="cl-subtitle">Pre-checkout voids are lines removed at the Counter from an order still waiting for payment, with no effect on sales. Post-checkout voids come from a paid order in Order Pending: they are deducted from sales and shown on the receipt.</p>
			</div>
		</header>

		<?= kioskTimeframeToolbar('kvoid.php', $timeframe, $baseQuery + $typeQuery) ?>
		<?php if ($timeframe['error'] !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($timeframe['error']) ?></p><?php endif; ?>
		<?php if ($loadError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></p><?php endif; ?>

		<nav class="cl-tabs void-type-tabs" aria-label="Void type">
			<?php foreach ($typeOptions as $typeKey => $typeLabel): ?>
				<?php $typeUrl = 'kvoid.php?' . http_build_query($baseQuery + $timeQuery + ($typeKey !== 'all' ? ['type' => $typeKey] : [])); ?>
				<a href="<?= kioskEscape($typeUrl) ?>"<?= $type === $typeKey ? ' aria-current="page"' : '' ?>><?= kioskEscape($typeLabel) ?></a>
			<?php endforeach; ?>
		</nav>

		<p class="kiosk-period">Showing: <strong><?= kioskEscape($timeframe['label']) ?></strong> · <?= kioskEscape($typeOptions[$type]) ?></p>

		<section class="cl-card cl-card-flush" aria-label="Void records">
			<div class="cl-table-wrap">
				<table class="cl-table void-table">
					<thead>
						<tr>
							<th scope="col">Timestamp</th>
							<th scope="col">Void type</th>
							<th scope="col">Ticket no.</th>
							<th scope="col">Invoice</th>
							<th scope="col">Product ID</th>
							<th scope="col">Product name</th>
							<th scope="col" class="cl-num">Unit price</th>
							<th scope="col" class="cl-num">Qty</th>
							<th scope="col" class="cl-num">Line total</th>
							<th scope="col">Reason</th>
							<th scope="col">Voided by</th>
						</tr>
					</thead>
					<tbody>
						<?php if ($loadError !== ''): ?>
							<tr><td colspan="11" class="cl-empty"><strong>Void records are unavailable</strong>Please try again.</td></tr>
						<?php elseif ($voidRecords === []): ?>
							<tr><td colspan="11" class="cl-empty"><strong>No void records</strong>Nothing was voided in this timeframe<?= $type !== 'all' ? ' for this void type' : '' ?>.</td></tr>
						<?php else: ?>
							<?php foreach ($voidRecords as $record): ?>
								<?php $isPost = $record['kvm-VoidType'] === 'Post-Checkout'; ?>
								<tr>
									<td class="cl-muted void-date"><?= kioskEscape(date('M j, Y g:i A', strtotime((string)$record['kvm-Transactiondate']))) ?></td>
									<td><span class="cl-tag <?= $isPost ? 'cl-tag-danger' : 'cl-tag-neutral' ?>"><?= kioskEscape($record['kvm-VoidType']) ?></span></td>
									<td><?= $record['kcm-OrderTicketNo'] !== null ? '#' . (int)$record['kcm-OrderTicketNo'] : '—' ?></td>
									<td class="kiosk-nowrap"><?= kioskEscape($record['ktm-InvoiceNo'] ?? '—') ?></td>
									<td class="cl-muted kiosk-nowrap"><?= kioskEscape($record['kvm-ProductId']) ?></td>
									<td class="cl-strong void-product"><?= kioskEscape($record['kvm-ProductName']) ?></td>
									<td class="cl-num"><?= kioskEscape(kioskMoney($record['kvm-UnitPrice'])) ?></td>
									<td class="cl-num"><?= (int)$record['kvm-Quantity'] ?></td>
									<td class="cl-num"><?= kioskEscape(kioskMoney($record['kvm-LineTotal'])) ?></td>
									<td class="void-reason"><?= kioskEscape($record['kvm-Reason']) ?></td>
									<td><?= kioskEscape($record['voidedBy']) ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
			<div class="cl-card-footer kiosk-table-footer">
				<span>Void records: <strong><?= number_format($totalRecords) ?></strong><?= $totalRecords > $perPage ? ' · ' . $perPage . ' per page' : '' ?></span>
				<?= kioskPager('kvoid.php', $baseQuery + $timeQuery + $typeQuery, $page, $totalPages) ?>
			</div>
		</section>

		<?php if ($loadError === ''): ?>
			<div class="cl-grid cl-grid-2 void-totals">
				<article class="cl-kpi cl-kpi-danger">
					<h2 class="cl-kpi-label">Total voided sales</h2>
					<p class="cl-kpi-value"><?= kioskEscape(kioskMoney($totalVoidedSales)) ?></p>
					<p class="cl-kpi-note"><?= $postCount ?> post-checkout void<?= $postCount === 1 ? '' : 's' ?> · <?= kioskEscape($timeframe['label']) ?> · deducted from sales</p>
					<span class="cl-kpi-icon"><?= clIcon('receipt') ?></span>
				</article>
				<article class="cl-kpi">
					<h2 class="cl-kpi-label">Pre-checkout voids</h2>
					<p class="cl-kpi-value"><?= $preCount ?></p>
					<p class="cl-kpi-note"><?= kioskEscape(kioskMoney($preAmount)) ?> removed before payment · no effect on sales</p>
					<span class="cl-kpi-icon"><?= clIcon('x') ?></span>
				</article>
			</div>
		<?php endif; ?>
	</main>
</body>
</html>
