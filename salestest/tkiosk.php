<?php
// PoS-Kiosk transactions: kiosk orders paid at the kiosk counter (kiosktest/posk/kcounter.php),
// standard and custom cakes together, with items voided after payment taken off.
// Shown inside the Transaction History frame (thistory.php), styled like tretail.php.
require_once __DIR__ . '/../invtest/auth.php';
invtestRequireStaff();
require_once __DIR__ . '/../invtest/db.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function transactionMoney($amount): string
{
	return '₱' . number_format((float)$amount, 2);
}

$rangeInput = $_GET['range'] ?? 'today';
$range = is_string($rangeInput) ? $rangeInput : 'today';
$dateInput = $_GET['date'] ?? '';
$selectedDate = is_string($dateInput) ? $dateInput : '';
$loadError = '';
$today = new DateTimeImmutable('today');

try {
	$databaseDateResult = $conn->query('SELECT CURDATE() AS `today`');
	$databaseDate = $databaseDateResult->fetch_assoc();
	if (!$databaseDate || !isset($databaseDate['today'])) {
		throw new RuntimeException('The database did not return its current date.');
	}
	$today = new DateTimeImmutable((string)$databaseDate['today']);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Kiosk transaction history date lookup error: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Transaction history could not be loaded. Please try again.';
}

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

$paymentModeLabels = ['Cash' => 'Cash', 'E-Wallet' => 'E-Wallet', 'Bank' => 'Bank Transfer'];
$transactions = [];

if ($loadError === '') {
	try {
		$transactionsQuery = $conn->prepare(
			'SELECT t.`ktm-TransactionId`, t.`kcm-OrderId`, t.`ktm-TransactionDate`, t.`ktm-InvoiceNo`,
			        t.`ktm-AmountDue`, t.`ktm-AmountTendered`, t.`ktm-Change`,
			        t.`ktm-PaymentMode`, t.`ktm-ReferenceNo`, t.`ktm-Status`,
			        m.`kcm-OrderTicketNo`
			 FROM `m14.3-kiosktransaction_master` t
			 JOIN `m14-kioskcart_master` m
			   ON m.`kcm-OrderId` = t.`kcm-OrderId`
			 WHERE t.`ktm-TransactionDate` >= ?
			   AND t.`ktm-TransactionDate` < ?
			 ORDER BY t.`ktm-TransactionDate` DESC, t.`ktm-TransactionId` DESC'
		);
		$startDateTime = $startDate->format('Y-m-d 00:00:00');
		$endDateTime = $endDate->format('Y-m-d 00:00:00');
		$transactionsQuery->bind_param('ss', $startDateTime, $endDateTime);
		$transactionsQuery->execute();
		$result = $transactionsQuery->get_result();
		$transactionOfOrder = [];
		while ($row = $result->fetch_assoc()) {
			$transactionId = (int)$row['ktm-TransactionId'];
			$mode = (string)$row['ktm-PaymentMode'];
			$transactionOfOrder[(int)$row['kcm-OrderId']] = $transactionId;
			$transactions[$transactionId] = [
				'id' => $transactionId,
				'date' => $row['ktm-TransactionDate'],
				'invoice' => $row['ktm-InvoiceNo'],
				'ticket' => (int)$row['kcm-OrderTicketNo'],
				'amountDue' => (float)$row['ktm-AmountDue'],
				'voided' => 0.0,
				'tendered' => $row['ktm-AmountTendered'],
				'change' => $row['ktm-Change'],
				'paymentMode' => $paymentModeLabels[$mode] ?? $mode,
				'reference' => (string)$row['ktm-ReferenceNo'],
				'status' => (string)$row['ktm-Status'],
				'quantity' => 0,
				'items' => [],
			];
		}
		$transactionsQuery->close();

		// The cakes of those orders: standard (m14.2) and custom (m14.6 + m13.7), each with the
		// quantity voided after payment (Post-Checkout voids in m14.5).
		if ($transactionOfOrder !== []) {
			$orderList = implode(',', array_keys($transactionOfOrder));
			$itemsResult = $conn->query(
				"SELECT i.`kcm-OrderId`, 0 AS `isCustom`, i.`kci-ItemId` AS `lineId`, i.`kci-ProductName` AS `name`,
				        i.`kci-Quantity` AS `quantity`, i.`kci-UnitPrice` AS `unitPrice`,
				        (SELECT COALESCE(SUM(v.`kvm-Quantity`), 0) FROM `m14.5-kioskvoid_master` v
				         WHERE v.`kci-ItemId` = i.`kci-ItemId` AND v.`kvm-VoidType` = 'Post-Checkout') AS `voided`
				 FROM `m14.2-kioskcart_item` i
				 WHERE i.`kcm-OrderId` IN ($orderList)
				 UNION ALL
				 SELECT c.`kcm-OrderId`, 1, c.`kcc-Id`, CONCAT(a.`cca-ProductName`, ' (Custom)'),
				        c.`kcc-Qty`, c.`kcc-UnitPrice`,
				        (SELECT COALESCE(SUM(v.`kvm-Quantity`), 0) FROM `m14.5-kioskvoid_master` v
				         WHERE v.`kcc-Id` = c.`kcc-Id` AND v.`kvm-VoidType` = 'Post-Checkout')
				 FROM `m14.6-kcustom_cart_item` c
				 JOIN `m13.7-custom_cake_addition` a ON a.`cca-Id` = c.`cca-Id`
				 WHERE c.`kcm-OrderId` IN ($orderList)
				 ORDER BY `isCustom`, `lineId`"
			);
			while ($row = $itemsResult->fetch_assoc()) {
				$transactionId = $transactionOfOrder[(int)$row['kcm-OrderId']];
				$quantity = (int)$row['quantity'];
				$voided = min($quantity, (int)$row['voided']);
				$unitPrice = (float)$row['unitPrice'];
				$transactions[$transactionId]['quantity'] += $quantity - $voided;
				$transactions[$transactionId]['voided'] += $unitPrice * $voided;
				$transactions[$transactionId]['items'][] = [
					'name' => $row['name'],
					'quantity' => $quantity,
					'voided' => $voided,
					'unitPrice' => $unitPrice,
					'lineTotal' => $unitPrice * ($quantity - $voided),
				];
			}
			$itemsResult->free();
		}
	} catch (mysqli_sql_exception $exception) {
		error_log('Kiosk transaction history database error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'Transaction history could not be loaded. Please try again.';
	}
}

// A kiosk order counts as a sale once it is paid ("Order Pending" until handed over, then
// "Completed"), less what was voided after payment.
$periodTotal = 0.0;
foreach ($transactions as $transaction) {
	if (in_array($transaction['status'], ['Order Pending', 'Completed'], true)) {
		$periodTotal += $transaction['amountDue'] - $transaction['voided'];
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>PoS-Kiosk Transactions · CakeLab Sales</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('sales'); ?>
	<style>
		.date-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-filter .cl-field { margin: 0; min-width: 170px; }
		.period-label { margin: 0 0 10px; color: var(--cl-muted); font-size: .9rem; }
		.cl-table .cl-num { text-align: right; }
		.nowrap { white-space: nowrap; }
		.status-tag { margin-left: 6px; }
		.payment-ref { color: var(--cl-muted); font-size: .85rem; }
		.details-row > .details-cell { padding: 14px 18px 18px; background: var(--cl-surface-2); }
		.details-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
		.details-heading h2 { margin: 0; font-size: .95rem; }
		.details-cell .cl-table-wrap { box-shadow: none; }
		.details-cell .cl-table th, .details-cell .cl-table td { padding: 8px 12px; }
		.table-footer { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; padding: 12px 14px; border-top: 1px solid var(--cl-border); background: var(--cl-surface-2); color: var(--cl-muted); }
		.table-footer strong { color: var(--cl-ink); }
	</style>
</head>
<body class="cl-embedded">
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Transaction History</p>
				<h1 class="cl-title">PoS-Kiosk Transactions</h1>
				<p class="cl-subtitle">Orders placed at the self-order kiosk, with their payments and items.</p>
			</div>
		</header>
		<div class="cl-toolbar">
			<nav class="cl-tabs" aria-label="Filter transactions">
				<a href="tkiosk.php?range=today" <?= $range === 'today' ? 'aria-current="page"' : '' ?>>Today</a>
				<a href="tkiosk.php?range=week" <?= $range === 'week' ? 'aria-current="page"' : '' ?>>This week</a>
				<a href="tkiosk.php?range=month" <?= $range === 'month' ? 'aria-current="page"' : '' ?>>This month</a>
			</nav>
			<form class="date-filter" method="get" action="tkiosk.php">
				<input type="hidden" name="range" value="day">
				<div class="cl-field">
					<label for="transaction-date">Specific date</label>
					<input id="transaction-date" name="date" type="date" value="<?= e($range === 'day' ? $selectedDate : '') ?>" required>
				</div>
				<button class="cl-btn cl-btn-secondary" type="submit">Show date</button>
			</form>
		</div>
		<?php if ($dateError !== ''): ?>
			<p class="cl-alert cl-alert-danger" role="alert"><?= e($dateError) ?></p>
		<?php endif; ?>
		<p class="period-label">Showing: <strong><?= e($periodLabel) ?></strong></p>

		<div class="cl-table-wrap">
			<table class="cl-table">
				<thead>
					<tr>
						<th scope="col">Date</th>
						<th scope="col">Invoice</th>
						<th scope="col" class="cl-num">Ticket #</th>
						<th scope="col" class="cl-num">Order qty</th>
						<th scope="col">Payment</th>
						<th scope="col" class="cl-num">Amount due</th>
						<th scope="col" class="cl-num">Tendered</th>
						<th scope="col" class="cl-num">Change</th>
						<th scope="col">Action</th>
					</tr>
				</thead>
				<tbody>
				<?php if ($loadError !== ''): ?>
					<tr><td colspan="9"><p class="cl-alert cl-alert-danger" style="margin:0" role="alert"><?= e($loadError) ?></p></td></tr>
				<?php elseif (!$transactions): ?>
					<tr><td colspan="9" class="cl-empty"><strong>No kiosk transactions</strong>No kiosk transactions found for this period.</td></tr>
				<?php else: ?>
					<?php foreach ($transactions as $transaction): ?>
						<?php
							$detailsId = 'details-' . $transaction['id'];
							$statusTone = stripos($transaction['status'], 'void') !== false || stripos($transaction['status'], 'cancel') !== false
								? 'cl-tag-danger'
								: (stripos($transaction['status'], 'pending') !== false ? 'cl-tag-warning' : 'cl-tag-neutral');
						?>
						<tr>
							<td class="cl-muted nowrap"><?= e(date('M j, Y g:i A', strtotime((string)$transaction['date']))) ?></td>
							<td class="cl-strong nowrap">
								<?= e($transaction['invoice']) ?>
								<?php if ($transaction['status'] !== 'Completed'): ?>
									<span class="cl-tag <?= $statusTone ?> status-tag"><?= e($transaction['status']) ?></span>
								<?php endif; ?>
							</td>
							<td class="cl-num"><?= e($transaction['ticket']) ?></td>
							<td class="cl-num"><?= e($transaction['quantity']) ?></td>
							<td>
								<?= e($transaction['paymentMode']) ?>
								<?php if ($transaction['reference'] !== ''): ?>
									<div class="payment-ref">Ref: <?= e($transaction['reference']) ?></div>
								<?php endif; ?>
							</td>
							<td class="cl-num cl-strong">
								<?= e(transactionMoney($transaction['amountDue'] - $transaction['voided'])) ?>
								<?php if ($transaction['voided'] > 0): ?>
									<div class="payment-ref"><?= e(transactionMoney($transaction['voided'])) ?> voided</div>
								<?php endif; ?>
							</td>
							<td class="cl-num"><?= e(transactionMoney($transaction['tendered'])) ?></td>
							<td class="cl-num"><?= e(transactionMoney($transaction['change'])) ?></td>
							<td>
								<button class="cl-btn cl-btn-secondary cl-btn-sm" type="button" aria-expanded="false" aria-controls="<?= e($detailsId) ?>" data-details-toggle>View Details</button>
							</td>
						</tr>
						<tr class="details-row" id="<?= e($detailsId) ?>" hidden>
							<td class="details-cell" colspan="9">
								<div class="details-heading">
									<h2>Items for <?= e($transaction['invoice']) ?></h2>
									<button class="cl-btn cl-btn-ghost cl-btn-sm" type="button" data-details-hide>Hide</button>
								</div>
								<div class="cl-table-wrap">
									<table class="cl-table items-table">
										<thead>
											<tr>
												<th scope="col">Product name</th>
												<th scope="col" class="cl-num">Qty</th>
												<th scope="col" class="cl-num">Voided</th>
												<th scope="col" class="cl-num">Unit price</th>
												<th scope="col" class="cl-num">Line total</th>
											</tr>
										</thead>
										<tbody>
											<?php foreach ($transaction['items'] as $item): ?>
												<tr>
													<td><?= e($item['name']) ?></td>
													<td class="cl-num"><?= e($item['quantity']) ?></td>
													<td class="cl-num"><?= $item['voided'] > 0 ? e($item['voided']) : '—' ?></td>
													<td class="cl-num"><?= e(transactionMoney($item['unitPrice'])) ?></td>
													<td class="cl-num"><?= e(transactionMoney($item['lineTotal'])) ?></td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
			<?php if ($loadError === '' && $transactions): ?>
				<div class="table-footer">
					<span>Showing <?= e(number_format(count($transactions))) ?> transactions</span>
					<span>Sales total (paid orders, less voids): <strong><?= e(transactionMoney($periodTotal)) ?></strong></span>
				</div>
			<?php endif; ?>
		</div>
	</main>
	<script>
		(function () {
			'use strict';

			document.querySelectorAll('[data-details-toggle]').forEach(function (button) {
				button.addEventListener('click', function () {
					const details = document.getElementById(button.getAttribute('aria-controls'));
					const expanded = button.getAttribute('aria-expanded') === 'true';
					details.hidden = expanded;
					button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
					button.textContent = expanded ? 'View Details' : 'Hide Details';
				});
			});

			document.querySelectorAll('[data-details-hide]').forEach(function (button) {
				button.addEventListener('click', function () {
					const details = button.closest('.details-row');
					details.hidden = true;
					const toggle = document.querySelector('[aria-controls="' + details.id + '"]');
					toggle.setAttribute('aria-expanded', 'false');
					toggle.textContent = 'View Details';
				});
			});
		}());
	</script>
</body>
</html>
