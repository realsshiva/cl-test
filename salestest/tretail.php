<?php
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
	error_log('Transaction history date lookup error: ' . $exception->getMessage());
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

$transactions = [];

if ($loadError === '') {
	try {
		$transactionsQuery = $conn->prepare(
			'SELECT t.`tm-TransactionId`, t.`tm-TransactionDate`, t.`tm-InvoiceNo`,
			        t.`tm-GrossPrice`, t.`tm-ScDiscount`, t.`tm-AmountTendered`,
			        t.`tm-DiscountMode`, o.`oi-OrderId`, o.`oi-ProductName`,
			        o.`oi-Quantity`, o.`oi-isDiscounted`, o.`oi-LineTotal`
			 FROM `m11.1-transaction_master2` t
			 LEFT JOIN `m11.2-order_items2` o
			   ON o.`tm-TransactionId` = t.`tm-TransactionId`
			 WHERE t.`tm-TransactionDate` >= ?
			   AND t.`tm-TransactionDate` < ?
			 ORDER BY t.`tm-TransactionDate` DESC, t.`tm-TransactionId` DESC,
			          o.`oi-OrderId` ASC'
		);
		$startDateTime = $startDate->format('Y-m-d 00:00:00');
		$endDateTime = $endDate->format('Y-m-d 00:00:00');
		$transactionsQuery->bind_param('ss', $startDateTime, $endDateTime);
		$transactionsQuery->execute();
		$result = $transactionsQuery->get_result();

		while ($row = $result->fetch_assoc()) {
			$transactionId = (int)$row['tm-TransactionId'];
			if (!isset($transactions[$transactionId])) {
				$transactions[$transactionId] = [
					'id' => $transactionId,
					'date' => $row['tm-TransactionDate'],
					'invoice' => $row['tm-InvoiceNo'],
					'gross' => $row['tm-GrossPrice'],
					'discount' => $row['tm-ScDiscount'],
					'paid' => $row['tm-AmountTendered'],
					'discountMode' => $row['tm-DiscountMode'],
					'quantity' => 0,
					'items' => [],
				];
			}
			if ($row['oi-OrderId'] !== null) {
				$transactions[$transactionId]['quantity'] += (int)$row['oi-Quantity'];
				$transactions[$transactionId]['items'][] = [
					'name' => $row['oi-ProductName'],
					'quantity' => (int)$row['oi-Quantity'],
					'isDiscounted' => (int)$row['oi-isDiscounted'] === 1,
					'lineTotal' => $row['oi-LineTotal'],
				];
			}
		}
		$transactionsQuery->close();
	} catch (mysqli_sql_exception $exception) {
		error_log('Transaction history database error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'Transaction history could not be loaded. Please try again.';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>PoS-Retail Transactions · CakeLab Sales</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('sales'); ?>
	<style>
		.date-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-filter .cl-field { margin: 0; min-width: 170px; }
		.period-label { margin: 0 0 10px; color: var(--cl-muted); font-size: .9rem; }
		.cl-table .cl-num { text-align: right; }
		.nowrap { white-space: nowrap; }
		.row-actions { display: flex; flex-wrap: wrap; gap: 6px; }
		.details-row > .details-cell { padding: 14px 18px 18px; background: var(--cl-surface-2); }
		.details-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
		.details-heading h2 { margin: 0; font-size: .95rem; }
		.details-cell .cl-table-wrap { box-shadow: none; }
		.details-cell .cl-table th, .details-cell .cl-table td { padding: 8px 12px; }
		.print-status:empty { display: none; }
		.print-status { margin: 12px 0 0; }
		.print-frame { position: fixed; top: 0; left: -10000px; width: 58mm; height: 200mm; border: 0; }
	</style>
</head>
<body class="cl-embedded">
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Transaction History</p>
				<h1 class="cl-title">PoS-Retail Transactions</h1>
				<p class="cl-subtitle">Counter sales from the retail POS, with their items and receipts.</p>
			</div>
		</header>
		<div class="cl-toolbar">
			<nav class="cl-tabs" aria-label="Filter transactions">
				<a href="tretail.php?range=today" <?= $range === 'today' ? 'aria-current="page"' : '' ?>>Today</a>
				<a href="tretail.php?range=week" <?= $range === 'week' ? 'aria-current="page"' : '' ?>>This week</a>
				<a href="tretail.php?range=month" <?= $range === 'month' ? 'aria-current="page"' : '' ?>>This month</a>
			</nav>
			<form class="date-filter" method="get" action="tretail.php">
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
						<th scope="col" class="cl-num">Order qty</th>
						<th scope="col" class="cl-num">Gross price</th>
						<th scope="col" class="cl-num">Discount</th>
						<th scope="col" class="cl-num">Amount paid</th>
						<th scope="col">Action</th>
					</tr>
				</thead>
				<tbody>
				<?php if ($loadError !== ''): ?>
					<tr><td colspan="7"><p class="cl-alert cl-alert-danger" style="margin:0" role="alert"><?= e($loadError) ?></p></td></tr>
				<?php elseif (!$transactions): ?>
					<tr><td colspan="7" class="cl-empty"><strong>No transactions</strong>No transactions found for this period.</td></tr>
				<?php else: ?>
					<?php foreach ($transactions as $transaction): ?>
						<?php $detailsId = 'details-' . $transaction['id']; ?>
						<tr>
							<td class="cl-muted nowrap"><?= e(date('M j, Y g:i A', strtotime((string)$transaction['date']))) ?></td>
							<td class="cl-strong nowrap"><?= e($transaction['invoice']) ?></td>
							<td class="cl-num"><?= e($transaction['quantity']) ?></td>
							<td class="cl-num"><?= e(transactionMoney($transaction['gross'])) ?></td>
							<td class="cl-num"><?= e(transactionMoney($transaction['discount'])) ?></td>
							<td class="cl-num cl-strong"><?= e(transactionMoney($transaction['paid'])) ?></td>
							<td>
								<div class="row-actions">
									<button class="cl-btn cl-btn-secondary cl-btn-sm" type="button" aria-expanded="false" aria-controls="<?= e($detailsId) ?>" data-details-toggle><?= 'View Details' ?></button>
									<button class="cl-btn cl-btn-secondary cl-btn-sm" type="button" data-print-invoice="<?= e($transaction['invoice']) ?>"><?= clIcon('print') ?>Print receipt</button>
								</div>
							</td>
						</tr>
						<tr class="details-row" id="<?= e($detailsId) ?>" hidden>
							<td class="details-cell" colspan="7">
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
												<th scope="col">Discount</th>
												<th scope="col" class="cl-num">Line total</th>
											</tr>
										</thead>
										<tbody>
											<?php foreach ($transaction['items'] as $item): ?>
												<?php
													$discountLabel = 'None';
													if ($item['isDiscounted']) {
														$discountLabel = $transaction['discountMode'] === 'Shared Bill'
															? 'Shared'
															: (string)$item['quantity'];
													}
												?>
												<tr>
													<td><?= e($item['name']) ?></td>
													<td class="cl-num"><?= e($item['quantity']) ?></td>
													<td><?= e($discountLabel) ?></td>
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
		</div>
		<p class="print-status cl-alert cl-alert-info" id="print-status" role="status" aria-live="polite"></p>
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

			document.querySelectorAll('[data-print-invoice]').forEach(function (button) {
				button.addEventListener('click', function () {
					const invoice = button.dataset.printInvoice;
					const frame = document.createElement('iframe');
					const status = document.getElementById('print-status');
					frame.className = 'print-frame';
					frame.title = 'Receipt print frame';
					frame.setAttribute('aria-hidden', 'true');
					frame.tabIndex = -1;

					let removed = false;
					function removeFrame() {
						if (removed) return;
						removed = true;
						window.clearTimeout(cleanupTimer);
						frame.remove();
						button.disabled = false;
					}
					const cleanupTimer = window.setTimeout(removeFrame, 120000);
					button.disabled = true;
					status.textContent = 'Preparing receipt ' + invoice + '...';
					frame.addEventListener('load', function () {
						const receiptWindow = frame.contentWindow;
						if (!receiptWindow || !receiptWindow.document.querySelector('.receipt')) {
							removeFrame();
							status.textContent = 'Receipt could not be prepared for printing.';
							return;
						}
						receiptWindow.addEventListener('afterprint', function () {
							removeFrame();
							status.textContent = 'Print dialog closed for receipt ' + invoice + '.';
						}, {once: true});
						try {
							receiptWindow.focus();
							receiptWindow.print();
						} catch (error) {
							removeFrame();
							status.textContent = 'Printing failed: '
								+ (error instanceof Error ? error.message : 'check browser print settings.');
						}
					});
					frame.src = '../postest/receipt.php?invoiceNo=' + encodeURIComponent(invoice);
					document.body.appendChild(frame);
				});
			});
		}());
	</script>
</body>
</html>
