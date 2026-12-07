<?php
// PoS-Kiosk transactions: kiosk orders paid at the kiosk counter (kiosktest/posk/kcounter.php).
// Shown inside the Transaction History frame (thistory.php), like tretail.php.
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
			'SELECT t.`ktm-TransactionId`, t.`ktm-TransactionDate`, t.`ktm-InvoiceNo`,
			        t.`ktm-AmountDue`, t.`ktm-AmountTendered`, t.`ktm-Change`,
			        t.`ktm-PaymentMode`, t.`ktm-ReferenceNo`, t.`ktm-Status`,
			        m.`kcm-OrderTicketNo`,
			        i.`kci-ItemId`, i.`kci-ProductName`, i.`kci-Quantity`,
			        i.`kci-UnitPrice`, i.`kci-LineTotal`,
			        c.`kcc-Id`
			 FROM `m14.3-kiosktransaction_master` t
			 JOIN `m14-kioskcart_master` m
			   ON m.`kcm-OrderId` = t.`kcm-OrderId`
			 LEFT JOIN `m14.2-kioskcart_item` i
			   ON i.`kcm-OrderId` = t.`kcm-OrderId`
			 LEFT JOIN `m14.4-kioskcart_customcake` c
			   ON c.`kci-ItemId` = i.`kci-ItemId`
			 WHERE t.`ktm-TransactionDate` >= ?
			   AND t.`ktm-TransactionDate` < ?
			 ORDER BY t.`ktm-TransactionDate` DESC, t.`ktm-TransactionId` DESC,
			          i.`kci-ItemId` ASC'
		);
		$startDateTime = $startDate->format('Y-m-d 00:00:00');
		$endDateTime = $endDate->format('Y-m-d 00:00:00');
		$transactionsQuery->bind_param('ss', $startDateTime, $endDateTime);
		$transactionsQuery->execute();
		$result = $transactionsQuery->get_result();

		while ($row = $result->fetch_assoc()) {
			$transactionId = (int)$row['ktm-TransactionId'];
			if (!isset($transactions[$transactionId])) {
				$mode = (string)$row['ktm-PaymentMode'];
				$transactions[$transactionId] = [
					'id' => $transactionId,
					'date' => $row['ktm-TransactionDate'],
					'invoice' => $row['ktm-InvoiceNo'],
					'ticket' => (int)$row['kcm-OrderTicketNo'],
					'amountDue' => $row['ktm-AmountDue'],
					'tendered' => $row['ktm-AmountTendered'],
					'change' => $row['ktm-Change'],
					'paymentMode' => $paymentModeLabels[$mode] ?? $mode,
					'reference' => (string)$row['ktm-ReferenceNo'],
					'status' => (string)$row['ktm-Status'],
					'quantity' => 0,
					'items' => [],
				];
			}
			if ($row['kci-ItemId'] !== null) {
				$transactions[$transactionId]['quantity'] += (int)$row['kci-Quantity'];
				$transactions[$transactionId]['items'][] = [
					'name' => $row['kci-ProductName'],
					'quantity' => (int)$row['kci-Quantity'],
					'unitPrice' => $row['kci-UnitPrice'],
					'lineTotal' => $row['kci-LineTotal'],
					'isCustom' => $row['kcc-Id'] !== null,
				];
			}
		}
		$transactionsQuery->close();
	} catch (mysqli_sql_exception $exception) {
		error_log('Kiosk transaction history database error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'Transaction history could not be loaded. Please try again.';
	}
}

$periodTotal = 0.0;
foreach ($transactions as $transaction) {
	if ($transaction['status'] === 'Completed') {
		$periodTotal += (float)$transaction['amountDue'];
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Kiosk Transactions</title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
	<link rel="stylesheet" href="/cl-test/invtest/nav.css?v=20261103">
	<?php require_once __DIR__ . '/../assets/brand_head.php'; clBrandHead(); ?>
</head>
<body class="bg-body-tertiary">
	<?php
	$rangeLinks = ['today' => 'Today', 'week' => 'This Week', 'month' => 'This Month'];
	?>
	<main>
		<div class="container-fluid py-4 px-3 px-lg-4">
			<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
				<div>
					<h1 class="h5 fw-semibold mb-1">PoS-Kiosk Transactions</h1>
					<p class="text-body-secondary mb-0">Showing: <span class="fw-medium text-body"><?= e($periodLabel) ?></span></p>
				</div>
			</div>

			<div class="card border-0 shadow-sm mb-3">
				<div class="card-body d-flex flex-wrap align-items-center gap-3">
					<nav class="btn-group" role="group" aria-label="Filter transactions">
						<?php foreach ($rangeLinks as $rangeValue => $rangeLabel): ?>
							<a class="btn btn-sm <?= $range === $rangeValue ? 'btn-primary' : 'btn-outline-secondary' ?>"
								href="tkiosk.php?range=<?= e($rangeValue) ?>" <?= $range === $rangeValue ? 'aria-current="page"' : '' ?>><?= e($rangeLabel) ?></a>
						<?php endforeach; ?>
					</nav>
					<form class="d-flex flex-wrap align-items-center gap-2" method="get" action="tkiosk.php">
						<input type="hidden" name="range" value="day">
						<label for="transaction-date" class="form-label small text-body-secondary mb-0">Date</label>
						<input id="transaction-date" class="form-control form-control-sm w-auto" name="date" type="date" value="<?= e($range === 'day' ? $selectedDate : '') ?>" required>
						<button type="submit" class="btn btn-sm <?= $range === 'day' ? 'btn-primary' : 'btn-outline-primary' ?>"><i class="bi bi-calendar-event me-1"></i>Show Date</button>
					</form>
				</div>
			</div>

			<?php if ($dateError !== ''): ?>
				<div class="alert alert-warning py-2" role="alert"><i class="bi bi-exclamation-triangle me-2"></i><?= e($dateError) ?></div>
			<?php endif; ?>

			<div class="card border-0 shadow-sm">
				<?php if ($loadError !== ''): ?>
					<div class="alert alert-danger m-3 mb-3" role="alert"><i class="bi bi-exclamation-octagon me-2"></i><?= e($loadError) ?></div>
				<?php elseif (!$transactions): ?>
					<div class="text-center text-body-secondary py-5"><i class="bi bi-inbox d-block fs-2 mb-2"></i>No kiosk transactions found for this period.</div>
				<?php else: ?>
					<div class="table-responsive">
						<table class="table table-hover align-middle mb-0">
							<thead class="table-light">
								<tr>
									<th scope="col">Date</th>
									<th scope="col">Invoice</th>
									<th scope="col" class="text-end">Ticket #</th>
									<th scope="col" class="text-end">Order Qty</th>
									<th scope="col">Payment</th>
									<th scope="col" class="text-end">Amount Due</th>
									<th scope="col" class="text-end">Tendered</th>
									<th scope="col" class="text-end">Change</th>
									<th scope="col">Action</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($transactions as $transaction): ?>
									<?php $detailsId = 'details-' . $transaction['id']; ?>
									<tr>
										<td class="text-nowrap"><?= e(date('M j, Y g:i A', strtotime((string)$transaction['date']))) ?></td>
										<td class="fw-medium text-nowrap">
											<?= e($transaction['invoice']) ?>
											<?php if ($transaction['status'] !== 'Completed'): ?>
												<span class="badge text-bg-secondary ms-1"><?= e($transaction['status']) ?></span>
											<?php endif; ?>
										</td>
										<td class="text-end"><?= e($transaction['ticket']) ?></td>
										<td class="text-end"><?= e($transaction['quantity']) ?></td>
										<td class="text-nowrap">
											<?= e($transaction['paymentMode']) ?>
											<?php if ($transaction['reference'] !== ''): ?>
												<div class="small text-body-secondary">Ref: <?= e($transaction['reference']) ?></div>
											<?php endif; ?>
										</td>
										<td class="text-end text-nowrap fw-semibold"><?= e(transactionMoney($transaction['amountDue'])) ?></td>
										<td class="text-end text-nowrap"><?= e(transactionMoney($transaction['tendered'])) ?></td>
										<td class="text-end text-nowrap"><?= e(transactionMoney($transaction['change'])) ?></td>
										<td class="text-nowrap">
											<button class="btn btn-outline-primary btn-sm" type="button" aria-expanded="false" aria-controls="<?= e($detailsId) ?>" data-details-toggle>View Details</button>
										</td>
									</tr>
									<tr class="details-row" id="<?= e($detailsId) ?>" hidden>
										<td class="bg-body-tertiary p-3" colspan="9">
											<div class="d-flex align-items-center justify-content-between gap-3 mb-2">
												<h2 class="h6 fw-semibold mb-0">Items for <?= e($transaction['invoice']) ?></h2>
												<button class="btn btn-outline-secondary btn-sm" type="button" data-details-hide>Hide</button>
											</div>
											<div class="table-responsive border rounded bg-body">
												<table class="table table-sm align-middle mb-0">
													<thead class="table-light">
														<tr>
															<th scope="col">Product Name</th>
															<th scope="col" class="text-end">Qty</th>
															<th scope="col" class="text-end">Unit Price</th>
															<th scope="col" class="text-end">Line Total</th>
														</tr>
													</thead>
													<tbody>
														<?php foreach ($transaction['items'] as $item): ?>
															<tr>
																<td>
																	<?= e($item['name']) ?>
																	<?php if ($item['isCustom']): ?><span class="badge text-bg-info ms-1">Custom cake</span><?php endif; ?>
																</td>
																<td class="text-end"><?= e($item['quantity']) ?></td>
																<td class="text-end text-nowrap"><?= e(transactionMoney($item['unitPrice'])) ?></td>
																<td class="text-end text-nowrap"><?= e(transactionMoney($item['lineTotal'])) ?></td>
															</tr>
														<?php endforeach; ?>
													</tbody>
												</table>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<div class="card-footer bg-body small text-body-secondary d-flex flex-wrap justify-content-between gap-2">
						<span>Showing <?= e(number_format(count($transactions))) ?> transactions</span>
						<span>Completed total: <span class="fw-semibold text-body"><?= e(transactionMoney($periodTotal)) ?></span></span>
					</div>
				<?php endif; ?>
			</div>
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
