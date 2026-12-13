<?php
// The sales receipt of a POS-Retail invoice (?invoiceNo=OR-YYYYMMDD-NNN), shared by
// postest/receipt.php (POS sign-in) and salestest/sreceipt.php (Sales sign-in).
// The including page checks the sign-in and provides $conn; this file is not opened directly.
if (!defined('CL_RECEIPT_ACCESS')) {
	http_response_code(404);
	exit;
}
require_once __DIR__ . '/receipt_back.php';
function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Where the Back button goes; the including page may set these before requiring this file.
$receiptBackUrl = $receiptBackUrl ?? 'counter.php';
$receiptBackLabel = $receiptBackLabel ?? 'Back to Counter';

$invoiceNoInput = $_GET['invoiceNo'] ?? '';
$invoiceNo = is_string($invoiceNoInput) ? trim($invoiceNoInput) : '';
$transaction = null;
$items = [];
$discountPeople = [];
$loadError = '';

if (!preg_match('/^OR-\d{8}-\d{3,}$/', $invoiceNo)) {
	http_response_code(400);
	$loadError = 'A valid invoice number is required to display a receipt.';
} else {
	try {
		$transactionQuery = $conn->prepare(
			'SELECT `tm-TransactionId`, `tm-InvoiceNo`, `tm-TransactionDate`,
			        `tm-GrossPrice`, `tm-ScDiscount`, `tm-AmountDue`,
			        `tm-AmountTendered`, `tm-Change`, `tm-DiscountMode`,
			        `tm-PaymentMode`, `tm-ReferenceNo`,
			        `tm-TotalPax`, `tm-DCount`, `tm-DIdArray`, `tm-DiscountType`
			 FROM `m11.1-transaction_master2`
			 WHERE `tm-InvoiceNo` = ?
			 LIMIT 1'
		);
		$transactionQuery->bind_param('s', $invoiceNo);
		$transactionQuery->execute();
		$transaction = $transactionQuery->get_result()->fetch_assoc();
		$transactionQuery->close();

		if (!$transaction) {
			http_response_code(404);
			$loadError = 'No completed transaction was found for this invoice number.';
		} else {
			$discountPeople = json_decode((string)($transaction['tm-DIdArray'] ?? '[]'), true, 512, JSON_THROW_ON_ERROR);
			if (!is_array($discountPeople) || !array_is_list($discountPeople)) {
				throw new JsonException('Saved discount identities are invalid.');
			}
			$transactionId = (int)$transaction['tm-TransactionId'];
			$itemQuery = $conn->prepare(
				'SELECT `oi-ProductName`, `oi-Quantity`, `oi-UnitPrice`,
				        `oi-isDiscounted`, `oi-DiscountType`, `oi-LineTotal`
				 FROM `m11.2-order_items2`
				 WHERE `tm-TransactionId` = ?
				 ORDER BY `oi-OrderId`'
			);
			$itemQuery->bind_param('i', $transactionId);
			$itemQuery->execute();
			$itemResult = $itemQuery->get_result();
			while ($item = $itemResult->fetch_assoc()) {
				$items[] = $item;
			}
			$itemQuery->close();
		}
	} catch (mysqli_sql_exception | JsonException $exception) {
		error_log('Receipt database error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'The receipt could not be loaded. Please try again.';
	}
}

function receiptMoney($amount): string
{
	return '₱' . number_format((float)$amount, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?= $transaction ? 'Receipt ' . e($transaction['tm-InvoiceNo']) : 'Receipt' ?> · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		/* Printed on 58 mm paper. On screen it shows as a paper slip on the cream canvas. */
		body { padding: 40px 16px; }
		.receipt {
			width: 58mm;
			margin: 0 auto;
			padding: 5mm 3mm;
			background: var(--cl-surface);
			color: var(--cl-ink);
			border: 1px solid var(--cl-border);
			border-radius: 6px;
			box-shadow: var(--cl-shadow);
			font-size: 9px;
			line-height: 1.25;
		}
		.receipt-logo { display: block; width: 120px; height: 37px; margin: 0 auto 6px; object-fit: cover; }
		.receipt-header { margin-bottom: 8px; text-align: center; }
		.receipt-header h1 { margin: 0 0 3px; font-family: inherit; font-size: 14px; font-weight: 700; letter-spacing: 0; }
		.receipt p { margin: 1em 0; }
		.receipt-header p, .receipt-meta p { margin: 2px 0; }
		.receipt-meta { margin-bottom: 7px; overflow-wrap: anywhere; }
		.receipt-rule { border: 0; border-top: 1px dashed currentColor; margin: 6px 0; }
		.item { margin: 6px 0; }
		.item-name { margin-bottom: 2px; overflow-wrap: anywhere; font-weight: 700; }
		.item-detail, .total-line {
			display: grid;
			grid-template-columns: minmax(0, 1fr) max-content;
			gap: 3px;
		}
		.item-detail span:last-child, .total-line span:last-child { white-space: nowrap; text-align: right; }
		.total-line span:first-child { min-width: 0; overflow-wrap: anywhere; }
		.item-tag { font-size: 8px; font-weight: 400; }
		.receipt .total-line { margin: 3px 0; }
		.total-due { margin-top: 5px; font-size: 10px; font-weight: 700; }
		.receipt-footer { margin-top: 10px; text-align: center; }
		.receipt-footer p { margin: 3px 0; }
		.receipt-error { width: min(440px, 100%); margin: 60px auto; }
		.receipt-error h1 { font-size: 1.4rem; }
		.print-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin: 20px auto 0; }
		@media screen and (min-width: 480px) {
			.receipt { zoom: 1.35; }
		}
		@page { size: 58mm 200mm; margin: 0; }
		@media print {
			html, body { width: 58mm; margin: 0; padding: 0; background: #fff; }
			.receipt {
				width: 58mm;
				margin: 0;
				padding: 1mm 5mm 1mm 0;
				border: 0;
				border-radius: 0;
				box-shadow: none;
				color: #000;
				zoom: 0.85;
			}
			.receipt-logo, .print-actions { display: none; }
		}
	</style>
</head>
<body>
	<?php if ($loadError !== ''): ?>
		<main class="receipt-error cl-card">
			<h1>Receipt unavailable</h1>
			<p class="cl-alert cl-alert-danger"><?= e($loadError) ?></p>
			<p><?= receiptBackButton($receiptBackUrl, $receiptBackLabel) ?></p>
		</main>
	<?php else: ?>
		<main class="receipt">
			<img class="receipt-logo" src="/cl-test/assets/logos/cakelab-logotype/clLogotype.svg" alt="CakeLab" width="120" height="37">
			<header class="receipt-header">
				<h1>The Dessert Shop by Grace</h1>
				<p>Hidden Garden - Vigan City</p>
				<p>Bulala Centro, Vigan City, Ilocos Sur, 2700</p>
				<p>0917-158-0960</p>
			</header>
			<section class="receipt-meta" aria-label="Transaction details">
				<p><strong>Invoice:</strong> <?= e($transaction['tm-InvoiceNo']) ?></p>
				<p><strong>Date:</strong> <?= e(date('M j, Y g:i A', strtotime((string)$transaction['tm-TransactionDate']))) ?></p>
				<p><strong>Payment:</strong> <?= e($transaction['tm-PaymentMode']) ?></p>
				<?php if (!empty($transaction['tm-ReferenceNo'])): ?>
					<p><strong>Reference No.:</strong> <?= e($transaction['tm-ReferenceNo']) ?></p>
				<?php endif; ?>
			</section>
			<hr class="receipt-rule">
			<section aria-label="Purchased items">
				<?php foreach ($items as $item): ?>
					<div class="item">
						<div class="item-name">
							<?= e($item['oi-ProductName']) ?>
							<?php if ((int)$item['oi-isDiscounted'] === 1): ?>
								<span class="item-tag">(<?= e($item['oi-DiscountType'] ?: 'SC/PWD') ?> discount)</span>
							<?php endif; ?>
						</div>
						<div class="item-detail">
							<span><?= e($item['oi-Quantity']) ?> × <?= e(receiptMoney($item['oi-UnitPrice'])) ?></span>
							<span><?= e(receiptMoney($item['oi-LineTotal'])) ?></span>
						</div>
					</div>
				<?php endforeach; ?>
			</section>
			<hr class="receipt-rule">
			<section aria-label="Payment totals">
				<p class="total-line"><span>Gross Sales</span><span><?= e(receiptMoney($transaction['tm-GrossPrice'])) ?></span></p>
				<?php if ((float)$transaction['tm-ScDiscount'] > 0): ?>
					<p class="total-line"><span>Less: SC/PWD Discount (20%)</span><span>-<?= e(receiptMoney($transaction['tm-ScDiscount'])) ?></span></p>
				<?php endif; ?>
				<p class="total-line total-due"><span>Total Due (Non-VAT)</span><span><?= e(receiptMoney($transaction['tm-AmountDue'])) ?></span></p>
				<p class="total-line"><span>Amount tendered</span><span><?= e(receiptMoney($transaction['tm-AmountTendered'])) ?></span></p>
				<?php if ($transaction['tm-Change'] !== null): ?>
					<p class="total-line"><span>Change</span><span><?= e(receiptMoney($transaction['tm-Change'])) ?></span></p>
				<?php endif; ?>
				<?php if ((int)$transaction['tm-DCount'] > 0): ?>
					<?php foreach ($discountPeople as $person): ?>
						<?php if (is_array($person) && isset($person['DName'], $person['DId'])): ?>
							<p>SC/PWD Name: <?= e($person['DName']) ?></p>
							<p>ID No.: <?= e($person['DId']) ?></p>
						<?php endif; ?>
					<?php endforeach; ?>
				<?php endif; ?>
			</section>
			<footer class="receipt-footer">
				<hr class="receipt-rule">
				<p>Thank you, please come again!</p>
				<p>THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX</p>
			</footer>
		</main>
		<div class="print-actions"><?= receiptBackButton($receiptBackUrl, $receiptBackLabel) ?></div>
	<?php endif; ?>
	<?= receiptBackScript() ?>
	<?php if ($loadError === '' && ($_GET['autoPrint'] ?? '') === '1'): ?>
		<script>
			window.addEventListener('load', function () {
				window.print();
			});
		</script>
	<?php endif; ?>
</body>
</html>
