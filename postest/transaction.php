<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function transactionMoney($amount): string
{
	return '₱' . number_format((float)$amount, 2);
}

$embedded = ($_GET['embedded'] ?? '') === '1';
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
$totalRevenue = null;
$totalVoidedSales = null;

if ($loadError === '') {
	try {
		$transactionsQuery = $conn->prepare(
			'SELECT t.`tm-TransactionId`, t.`tm-TransactionDate`, t.`tm-InvoiceNo`,
			        t.`tm-GrossPrice`, t.`tm-ScDiscount`, t.`tm-AmountDue`,
			        t.`tm-DiscountMode`, t.`tm-DiscountType`, t.`tm-Status`,
			        COALESCE(cashier.`ua-fullName`, \'Not assigned\') AS `cashierName`,
			        o.`oi-OrderId`,
			        o.`oi-ProductId`, o.`oi-ProductName`, o.`oi-Quantity`,
			        o.`oi-UnitPrice`, o.`oi-isDiscounted`, o.`oi-DiscountType`, o.`oi-LineTotal`
			 FROM `m11.1-transaction_master2` t
			 LEFT JOIN `m16_shift_xmaster` shift ON shift.`sxm-shiftId` = t.`sxm-shiftId`
			 LEFT JOIN `m15-user_account` cashier ON cashier.`ua-userID` = shift.`ua-userID`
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
					'amountDue' => $row['tm-AmountDue'],
					'discountMode' => $row['tm-DiscountMode'],
					'discountType' => $row['tm-DiscountType'],
					'status' => $row['tm-Status'],
					'cashierName' => $row['cashierName'],
					'quantity' => 0,
					'items' => [],
				];
			}
			if ($row['oi-OrderId'] !== null) {
				$transactions[$transactionId]['quantity'] += (int)$row['oi-Quantity'];
				$transactions[$transactionId]['items'][] = [
					'id' => (int)$row['oi-OrderId'],
					'productId' => (int)$row['oi-ProductId'],
					'name' => $row['oi-ProductName'],
					'quantity' => (int)$row['oi-Quantity'],
					'unitPrice' => $row['oi-UnitPrice'],
					'isDiscounted' => (int)$row['oi-isDiscounted'] === 1,
					'discountType' => $row['oi-DiscountType'],
					'lineTotal' => $row['oi-LineTotal'],
				];
			}
		}
		$transactionsQuery->close();

		$revenueQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`tm-AmountDue`), 0) AS `totalRevenue`
			 FROM `m11.1-transaction_master2`
			 WHERE `tm-TransactionDate` >= ?
			   AND `tm-TransactionDate` < ?
			   AND `tm-Status` = ?'
		);
		$completedStatus = 'Completed';
		$revenueQuery->bind_param('sss', $startDateTime, $endDateTime, $completedStatus);
		$revenueQuery->execute();
		$revenueResult = $revenueQuery->get_result()->fetch_assoc();
		$revenueQuery->close();
		if (!$revenueResult || !isset($revenueResult['totalRevenue'])) {
			throw new RuntimeException('The database did not return total revenue.');
		}
		$totalRevenue = (float)$revenueResult['totalRevenue'];

		$voidedSalesQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`vm-LineTotal`), 0) AS `totalVoidedSales`
			 FROM `m12-void_master`
			 WHERE `vm-TransactionDate` >= ?
			   AND `vm-TransactionDate` < ?
			   AND `vm-VoidType` = ?'
		);
		$postCheckoutType = 'Post-Checkout';
		$voidedSalesQuery->bind_param('sss', $startDateTime, $endDateTime, $postCheckoutType);
		$voidedSalesQuery->execute();
		$voidedSalesResult = $voidedSalesQuery->get_result()->fetch_assoc();
		$voidedSalesQuery->close();
		if (!$voidedSalesResult || !isset($voidedSalesResult['totalVoidedSales'])) {
			throw new RuntimeException('The database did not return total voided sales.');
		}
		$totalVoidedSales = (float)$voidedSalesResult['totalVoidedSales'];
	} catch (mysqli_sql_exception $exception) {
		error_log('Transaction history database error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'Transaction history could not be loaded. Please try again.';
	} catch (RuntimeException $exception) {
		error_log('Transaction history query error: ' . $exception->getMessage());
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
	<title>Transactions · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.date-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-filter .cl-field { margin: 0; min-width: 170px; }
		.period-label { margin: 0 0 10px; color: var(--cl-muted); font-size: .9rem; }
		.cl-table .cl-num { text-align: right; }
		.nowrap { white-space: nowrap; }
		.transactions-table > thead th { white-space: normal; }
		.date-cell { min-width: 7.5rem; }
		.row-actions { display: flex; flex-wrap: wrap; gap: 6px; }
		.details-row > .details-cell { padding: 14px 18px 18px; background: var(--cl-surface-2); }
		.details-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
		.details-heading h2 { margin: 0; font-size: .95rem; }
		.details-cell .cl-table-wrap { box-shadow: none; }
		.details-cell .cl-table th, .details-cell .cl-table td { padding: 8px 12px; }
		.totals { margin-top: 16px; }
		.print-status:empty { display: none; }
		.print-status { margin: 12px 0 0; }

		/* Void dialog: the item cards are built by the script below */
		.void-dialog { width: min(760px, calc(100% - 32px)); overflow: auto; }
		.void-items { display: grid; gap: 10px; margin: 16px 0; }
		.void-items:empty { display: none; }
		.void-item-card { padding: 14px 16px; border: 1px solid var(--cl-border); border-radius: var(--cl-radius); background: var(--cl-surface-2); }
		.void-item-card h3 { margin: 0 0 4px; font-size: 1rem; }
		.void-item-meta { margin: 0 0 10px; color: var(--cl-muted); font-size: .85rem; }
		.void-quantity-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
		.void-quantity-fields label { display: grid; gap: 6px; color: var(--cl-text-2); font-size: .85rem; font-weight: 600; }
		.void-quantity { width: 100%; }
		.void-error { margin: 10px 0 0; }

		.print-frame { position: fixed; top: 0; left: -10000px; width: 58mm; height: 200mm; border: 0; }
		@media (max-width: 700px) {
			.void-quantity-fields { grid-template-columns: 1fr; }
		}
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
				<h1 class="cl-title">Transactions</h1>
				<p class="cl-subtitle">Counter sales for the period, with their items, receipts and voids.</p>
			</div>
		</header>
		<div class="cl-toolbar">
			<nav class="cl-tabs" aria-label="Filter transactions">
				<a href="transaction.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=today" <?= $range === 'today' ? 'aria-current="page"' : '' ?>>Today</a>
				<a href="transaction.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=week" <?= $range === 'week' ? 'aria-current="page"' : '' ?>>This week</a>
				<a href="transaction.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>range=month" <?= $range === 'month' ? 'aria-current="page"' : '' ?>>This month</a>
			</nav>
			<form class="date-filter" method="get" action="transaction.php">
				<?php if ($embedded): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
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
			<table class="cl-table transactions-table">
				<thead>
					<tr>
						<th scope="col">Date</th>
						<th scope="col">Invoice</th>
						<th scope="col" class="cl-num">Order qty</th>
						<th scope="col" class="cl-num">Gross sales</th>
						<th scope="col" class="cl-num">SC/PWD discount</th>
						<th scope="col" class="cl-num">Total due (Non-VAT)</th>
						<th scope="col">Retail cashier</th>
						<th scope="col">Status</th>
						<th scope="col">Action</th>
					</tr>
				</thead>
				<tbody>
				<?php if ($loadError !== ''): ?>
					<tr><td colspan="9"><p class="cl-alert cl-alert-danger" style="margin:0" role="alert"><?= e($loadError) ?></p></td></tr>
				<?php elseif (!$transactions): ?>
					<tr><td colspan="9" class="cl-empty"><strong>No transactions</strong>No transactions found for this period.</td></tr>
				<?php else: ?>
					<?php foreach ($transactions as $transaction): ?>
						<?php
							$detailsId = 'details-' . $transaction['id'];
							$statusTone = $transaction['status'] === 'Completed'
								? 'cl-tag-success'
								: (stripos((string)$transaction['status'], 'void') !== false ? 'cl-tag-danger' : 'cl-tag-neutral');
						?>
						<tr>
							<td class="cl-muted date-cell"><?= e(date('M j, Y g:i A', strtotime((string)$transaction['date']))) ?></td>
							<td class="cl-strong nowrap"><?= e($transaction['invoice']) ?></td>
							<td class="cl-num"><?= e($transaction['quantity']) ?></td>
							<td class="cl-num"><?= e(transactionMoney($transaction['gross'])) ?></td>
							<td class="cl-num"><?= e(transactionMoney($transaction['discount'])) ?></td>
							<td class="cl-num cl-strong"><?= e(transactionMoney($transaction['amountDue'])) ?></td>
							<td><?= e($transaction['cashierName']) ?></td>
							<td><span class="cl-tag <?= $statusTone ?>"><?= e($transaction['status']) ?></span></td>
							<td>
								<div class="row-actions">
									<button class="cl-btn cl-btn-secondary cl-btn-sm" type="button" aria-expanded="false" aria-controls="<?= e($detailsId) ?>" data-details-toggle><?= 'View Details' ?></button>
									<button class="cl-btn cl-btn-secondary cl-btn-sm" type="button" data-print-invoice="<?= e($transaction['invoice']) ?>"><?= clIcon('print') ?>Print receipt</button>
									<?php if (!posIsManager()): ?>
										<button class="cl-btn cl-btn-danger-outline cl-btn-sm" type="button" data-void-event="<?= e($transaction['id']) ?>" <?= $transaction['status'] !== 'Completed' ? 'disabled' : '' ?>>Void event</button>
									<?php endif; ?>
								</div>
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
															? ($item['discountType'] ?: 'SC/PWD') . ' Shared'
															: ($item['discountType'] ?: 'SC/PWD') . ' × ' . (string)$item['quantity'];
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
		<?php if ($loadError === ''): ?>
			<div class="cl-grid cl-grid-2 totals">
				<article class="cl-kpi cl-kpi-success">
					<h2 class="cl-kpi-label">Total revenue (completed)</h2>
					<p class="cl-kpi-value"><?= e(transactionMoney($totalRevenue ?? 0)) ?></p>
					<span class="cl-kpi-icon"><?= clIcon('chart') ?></span>
				</article>
				<article class="cl-kpi cl-kpi-danger">
					<h2 class="cl-kpi-label">Total voided sales</h2>
					<p class="cl-kpi-value"><?= e(transactionMoney($totalVoidedSales ?? 0)) ?></p>
					<span class="cl-kpi-icon"><?= clIcon('receipt') ?></span>
				</article>
			</div>
		<?php endif; ?>
		<p class="print-status cl-alert cl-alert-info" id="print-status" role="status" aria-live="polite"></p>
	</main>
	<dialog class="cl-dialog void-dialog" id="void-event-dialog" aria-labelledby="void-event-heading">
		<form id="void-event-form">
			<h2 id="void-event-heading">Void event</h2>
			<p class="cl-strong" id="void-event-invoice"></p>
			<p class="cl-muted">Allocate every remaining item between restock and waste to void the complete transaction.</p>
			<div class="cl-field">
				<label for="void-event-reason">Reason</label>
				<input id="void-event-reason" type="text" maxlength="100" required>
			</div>
			<?php if (posIsCashier()): ?>
				<div class="cl-field">
					<label for="void-manager-username">Retail Manager username</label>
					<input id="void-manager-username" type="text" autocomplete="username" required>
				</div>
				<div class="cl-field">
					<label for="void-manager-password">Retail Manager password</label>
					<input id="void-manager-password" type="password" autocomplete="current-password" required>
				</div>
			<?php endif; ?>
			<div class="void-items" id="void-event-items"></div>
			<p class="void-error cl-alert cl-alert-danger" id="void-event-error" role="alert" hidden></p>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary" type="button" data-void-dialog-close>Cancel</button>
				<button class="cl-btn cl-btn-danger" id="void-event-submit" type="submit">Save void</button>
			</div>
		</form>
	</dialog>
	<script>
		(function () {
			'use strict';
			const posCanApproveVoid = <?= posIsOwner() ? 'true' : 'false' ?>;
			const posCsrfToken = <?= json_encode(posCsrfToken()) ?>;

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
					frame.src = 'receipt.php?invoiceNo=' + encodeURIComponent(invoice);
					document.body.appendChild(frame);
				});
			});

			const voidDialog = document.getElementById('void-event-dialog');
					const voidItemsContainer = document.getElementById('void-event-items');
					const voidError = document.getElementById('void-event-error');
					let activeVoidTransactionId = null;

					document.querySelectorAll('[data-void-event]').forEach(function (button) {
						button.addEventListener('click', async function () {
							button.disabled = true;
							voidError.hidden = true;
							voidError.textContent = '';
							voidItemsContainer.replaceChildren();
							try {
								const response = await fetch('pvoid.php?transactionId=' + encodeURIComponent(button.dataset.voidEvent));
								const result = await response.json();
								if (!response.ok) throw new Error(result.message || 'Transaction items could not be loaded.');
								activeVoidTransactionId = result.transaction.id;
								document.getElementById('void-event-invoice').textContent =
									'Invoice ' + result.transaction.invoice + ' — enter quantities to restock or record as waste.';
								document.getElementById('void-event-reason').value = '';
								result.items.forEach(function (item) {
									const card = document.createElement('section');
									card.className = 'void-item-card';
									card.dataset.itemId = String(item.id);
									card.dataset.remaining = String(item.remainingQuantity);

									const heading = document.createElement('h3');
									heading.textContent = item.name;
									const meta = document.createElement('p');
									meta.className = 'void-item-meta';
									meta.textContent = 'Sold: ' + item.quantity + ' · Previously voided: '
										+ item.voidedQuantity + ' · Remaining: ' + item.remainingQuantity
										+ ' · Unit price: ₱' + Number(item.unitPrice).toFixed(2);
									const fields = document.createElement('div');
									fields.className = 'void-quantity-fields';
									[['Restock quantity', 'restock'], ['Wasted quantity', 'waste']].forEach(function (field) {
										const label = document.createElement('label');
										label.textContent = field[0];
										const input = document.createElement('input');
										input.className = 'void-quantity';
										input.type = 'number';
										input.min = '0';
										input.max = String(item.remainingQuantity);
										input.step = '1';
										input.value = '0';
										input.dataset.quantityType = field[1];
										input.setAttribute('aria-label', field[0] + ' for ' + item.name);
										label.appendChild(input);
										fields.appendChild(label);
									});
									card.append(heading, meta, fields);
									voidItemsContainer.appendChild(card);
								});
								if (result.items.length === 0) {
									voidError.textContent = 'This transaction has no items to void.';
									voidError.hidden = false;
								}
								voidDialog.showModal();
							} catch (error) {
								voidError.textContent = error instanceof Error ? error.message : 'Transaction items could not be loaded.';
								voidError.hidden = false;
								voidDialog.showModal();
							} finally {
								button.disabled = false;
							}
						});
					});

					document.querySelector('[data-void-dialog-close]').addEventListener('click', function () {
						voidDialog.close();
					});
					document.getElementById('void-event-form').addEventListener('submit', async function (event) {
						event.preventDefault();
						const reason = document.getElementById('void-event-reason').value.trim();
						const items = [];
						let hasQuantity = false;
						let validationMessage = '';
						voidItemsContainer.querySelectorAll('.void-item-card').forEach(function (card) {
							const restockValue = card.querySelector('[data-quantity-type="restock"]').value;
							const wasteValue = card.querySelector('[data-quantity-type="waste"]').value;
							if (!/^\d+$/.test(restockValue) || !/^\d+$/.test(wasteValue)) {
								validationMessage = 'Enter whole-number quantities for restock and waste.';
							}
							const restock = Number(restockValue);
							const waste = Number(wasteValue);
							const remaining = Number.parseInt(card.dataset.remaining, 10);
							if (!Number.isSafeInteger(restock) || !Number.isSafeInteger(waste)
								|| restock + waste !== remaining) {
								validationMessage = 'Restock and wasted quantities must add up to the remaining quantity for every item.';
							}
							if (restock + waste > 0) {
								hasQuantity = true;
								items.push({itemId: Number(card.dataset.itemId), restock: restock, waste: waste});
							}
						});
						if (reason === '') validationMessage = 'Enter a reason for the void.';
						else if (!hasQuantity && validationMessage === '') validationMessage = 'Enter a restock or wasted quantity for at least one item.';
						if (validationMessage !== '') {
							voidError.textContent = validationMessage;
							voidError.hidden = false;
							return;
						}

						const submitButton = document.getElementById('void-event-submit');
						submitButton.disabled = true;
						voidError.hidden = true;
						try {
							const response = await fetch('pvoid.php', {
								method: 'POST',
								headers: {'Content-Type': 'application/json'},
								body: JSON.stringify({
									action: 'post_checkout',
									csrfToken: posCsrfToken,
									managerUsername: posCanApproveVoid ? '' : document.getElementById('void-manager-username').value.trim(),
									managerPassword: posCanApproveVoid ? '' : document.getElementById('void-manager-password').value,
									transactionId: activeVoidTransactionId,
									reason: reason,
									items: items
								})
							});
							const result = await response.json();
							if (!response.ok) throw new Error(result.message || 'The void could not be saved.');
							voidDialog.close();
							window.location.reload();
						} catch (error) {
							voidError.textContent = error instanceof Error ? error.message : 'The void could not be saved.';
							voidError.hidden = false;
						} finally {
							submitButton.disabled = false;
						}
					});
		}());
	</script>
</body>
</html>
