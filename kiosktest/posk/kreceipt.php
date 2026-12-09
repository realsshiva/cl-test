<?php
// kreceipt.php - the receipt of a paid kiosk order (58 mm slip), printed after payment at the
// Counter and reprinted from Order Pending or Records. Standard and custom cakes are listed
// together; items voided after checkout are shown and deducted.
//   ?transactionId=12            the receipt of that transaction
//   &autoPrint=1                 open the print dialog straight away
//   &copy=1                      a reprint: stamped REPRINT - COPY with the reprint time and cashier
// After payment the Counter prints it from a hidden frame (assets/kprint.js).
require_once __DIR__ . '/../kiosk_auth.php';
kioskRequireLogin();

$transactionId = filter_var($_GET['transactionId'] ?? null, FILTER_VALIDATE_INT);
$transaction = null;
$lines = [];
$voidCents = 0;
$loadError = '';

if (!$transactionId || $transactionId < 1) {
	http_response_code(400);
	$loadError = 'A valid transaction is required to display a receipt.';
} else {
	try {
		$transactionQuery = $conn->prepare(
			'SELECT t.`ktm-TransactionId`, t.`kcm-OrderId`, t.`ktm-InvoiceNo`, t.`ktm-TransactionDate`,
			        t.`ktm-AmountDue`, t.`ktm-AmountTendered`, t.`ktm-Change`, t.`ktm-PaymentMode`,
			        t.`ktm-ReferenceNo`, t.`ktm-Status`,
			        m.`kcm-OrderTicketNo`, m.`kcm-ClientName`, m.`kcm-ClientContact`, m.`kcm-ClientAddress`,
			        u.`ua-fullName` AS `cashierName`
			 FROM `m14.3-kiosktransaction_master` t
			 JOIN `m14-kioskcart_master` m ON m.`kcm-OrderId` = t.`kcm-OrderId`
			 LEFT JOIN `m15-user_account` u ON u.`ua-userID` = t.`ua-userID`
			 WHERE t.`ktm-TransactionId` = ?
			 LIMIT 1'
		);
		$transactionQuery->bind_param('i', $transactionId);
		$transactionQuery->execute();
		$transaction = $transactionQuery->get_result()->fetch_assoc();
		$transactionQuery->close();

		if (!$transaction) {
			http_response_code(404);
			$loadError = 'No paid order was found for this receipt.';
		} else {
			$voided = kioskVoidedQuantities($conn, $transactionId);
			foreach (kioskOrderLines($conn, (int)$transaction['kcm-OrderId']) as $line) {
				$line['voided'] = min($line['quantity'], $voided[$line['key']] ?? 0);
				$line['voidCents'] = kioskAmountToCents($line['unitPrice']) * $line['voided'];
				$voidCents += $line['voidCents'];
				$lines[] = $line;
			}
		}
	} catch (mysqli_sql_exception $exception) {
		error_log('Kiosk receipt error: ' . $exception->getMessage());
		http_response_code(500);
		$loadError = 'The receipt could not be loaded. Please try again.';
	}
}

$paidCents = $transaction ? kioskAmountToCents($transaction['ktm-AmountDue']) : 0;
$autoPrint = $loadError === '' && ($_GET['autoPrint'] ?? '') === '1';
$isCopy = ($_GET['copy'] ?? '') === '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?= $transaction ? 'Receipt ' . kioskEscape($transaction['ktm-InvoiceNo']) : 'Receipt' ?> · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		/* Printed on 58 mm paper. On screen it shows as a paper slip on the canvas. */
		body { padding: 28px 16px 40px; }
		.receipt-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin: 0 auto 20px; }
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
		.receipt-ticket { margin: 6px 0; text-align: center; font-size: 12px; font-weight: 700; }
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
		.receipt .item-note { margin: 1px 0 0 6px; overflow-wrap: anywhere; }
		.item-void { font-style: italic; }
		.receipt .total-line { margin: 3px 0; }
		.total-due { margin-top: 5px; font-size: 10px; font-weight: 700; }
		.receipt-copy-note { margin: 0 0 6px; text-align: center; font-size: .9em; }
		.receipt-stamp { margin: 6px 0; padding: 3px; border: 1px solid currentColor; text-align: center; font-weight: 700; }
		.receipt-footer { margin-top: 10px; text-align: center; }
		.receipt-footer p { margin: 3px 0; }
		.receipt-error { width: min(440px, 100%); margin: 60px auto; }
		.receipt-error h1 { font-size: 1.4rem; }
		@media screen and (min-width: 480px) {
			.receipt { zoom: 1.35; }
		}
		@page { size: 58mm 200mm; margin: 0; }
		@media print {
			html, body { width: 58mm; margin: 0; padding: 0; background: #fff; }
			.receipt-actions { display: none; }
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
			.receipt-logo { display: none; }
		}
	</style>
</head>
<body>
	<?php if ($loadError !== ''): ?>
		<main class="receipt-error cl-card">
			<h1>Receipt unavailable</h1>
			<p class="cl-alert cl-alert-danger"><?= kioskEscape($loadError) ?></p>
			<p><a class="cl-btn cl-btn-secondary" href="<?= KIOSK_BASE ?>/posk/krecords.php">Back to Records</a></p>
		</main>
	<?php else: ?>
		<nav class="receipt-actions" aria-label="Receipt actions">
			<button class="cl-btn cl-btn-primary" type="button" id="print-receipt"><?= clIcon('print') ?>Print receipt</button>
			<a class="cl-btn cl-btn-secondary" href="<?= KIOSK_BASE ?>/custom/kmaster.php?transactionId=<?= (int)$transactionId ?>">Order Pending</a>
			<a class="cl-btn cl-btn-secondary" href="<?= KIOSK_BASE ?>/posk/kcounter.php">Counter</a>
		</nav>
		<main class="receipt">
			<img class="receipt-logo" src="/cl-test/assets/logos/cakelab-logotype/clLogotype.svg" alt="CakeLab" width="120" height="37">
			<header class="receipt-header">
				<h1>The Dessert Shop by Grace</h1>
				<p>Hidden Garden - Vigan City</p>
				<p>Bulala Centro, Vigan City, Ilocos Sur, 2700</p>
				<p>0917-158-0960</p>
			</header>
			<p class="receipt-ticket">Kiosk Order #<?= (int)$transaction['kcm-OrderTicketNo'] ?></p>
			<section class="receipt-meta" aria-label="Transaction details">
				<p><strong>Invoice:</strong> <?= kioskEscape($transaction['ktm-InvoiceNo']) ?></p>
				<p><strong>Date:</strong> <?= kioskEscape(date('M j, Y g:i A', strtotime((string)$transaction['ktm-TransactionDate']))) ?></p>
				<?php if (!empty($transaction['cashierName'])): ?>
					<p><strong>Cashier:</strong> <?= kioskEscape($transaction['cashierName']) ?></p>
				<?php endif; ?>
				<p><strong>Payment:</strong> <?= kioskEscape($transaction['ktm-PaymentMode']) ?></p>
				<?php if (trim((string)$transaction['ktm-ReferenceNo']) !== ''): ?>
					<p><strong>Reference No.:</strong> <?= kioskEscape($transaction['ktm-ReferenceNo']) ?></p>
				<?php endif; ?>
				<?php if (trim((string)$transaction['kcm-ClientName']) !== ''): ?>
					<p><strong>Client:</strong> <?= kioskEscape($transaction['kcm-ClientName']) ?></p>
				<?php endif; ?>
				<?php if (trim((string)$transaction['kcm-ClientContact']) !== ''): ?>
					<p><strong>Contact:</strong> <?= kioskEscape($transaction['kcm-ClientContact']) ?></p>
				<?php endif; ?>
				<?php if (trim((string)$transaction['kcm-ClientAddress']) !== ''): ?>
					<p><strong>Address:</strong> <?= kioskEscape($transaction['kcm-ClientAddress']) ?></p>
				<?php endif; ?>
			</section>
			<?php if ($isCopy): ?>
				<p class="receipt-stamp">REPRINT - COPY</p>
				<p class="receipt-copy-note">Reprinted <?= kioskEscape(date('M j, Y g:i A')) ?><?= ($_SESSION['kiosk_user_name'] ?? '') !== '' ? ' by ' . kioskEscape($_SESSION['kiosk_user_name']) : '' ?></p>
			<?php endif; ?>
			<?php if ((string)$transaction['ktm-Status'] === 'Voided Order'): ?>
				<p class="receipt-stamp">VOIDED ORDER</p>
			<?php endif; ?>
			<hr class="receipt-rule">
			<section aria-label="Purchased items">
				<?php foreach ($lines as $line): ?>
					<div class="item">
						<div class="item-name"><?= kioskEscape($line['name']) ?><?= $line['kind'] === 'custom' ? ' (Custom)' : '' ?></div>
						<div class="item-detail">
							<span><?= (int)$line['quantity'] ?> × <?= kioskMoney($line['unitPrice']) ?></span>
							<span><?= kioskMoney($line['lineTotal']) ?></span>
						</div>
						<?php foreach ($line['details'] as $label => $value): ?>
							<p class="item-note"><?= kioskEscape($label) ?>: <?= kioskEscape($value) ?></p>
						<?php endforeach; ?>
						<?php if ($line['voided'] > 0): ?>
							<div class="item-detail item-void">
								<span>VOID <?= (int)$line['voided'] ?> × <?= kioskMoney($line['unitPrice']) ?></span>
								<span>-<?= kioskMoneyCents($line['voidCents']) ?></span>
							</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</section>
			<hr class="receipt-rule">
			<section aria-label="Payment totals">
				<?php if ($voidCents > 0): ?>
					<p class="total-line"><span>Subtotal</span><span><?= kioskMoneyCents($paidCents) ?></span></p>
					<p class="total-line"><span>Less: Voided items</span><span>-<?= kioskMoneyCents($voidCents) ?></span></p>
				<?php endif; ?>
				<p class="total-line total-due"><span>Total (Non-VAT)</span><span><?= kioskMoneyCents($paidCents - $voidCents) ?></span></p>
				<p class="total-line"><span>Amount tendered</span><span><?= kioskMoney($transaction['ktm-AmountTendered']) ?></span></p>
				<p class="total-line"><span>Change</span><span><?= kioskMoney($transaction['ktm-Change']) ?></span></p>
				<?php if ($voidCents > 0): ?>
					<p class="total-line"><span>Refund for voided items</span><span><?= kioskMoneyCents($voidCents) ?></span></p>
				<?php endif; ?>
			</section>
			<footer class="receipt-footer">
				<hr class="receipt-rule">
				<p>Thank you, please come again!</p>
				<p>THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX</p>
			</footer>
		</main>
		<script>
			document.getElementById('print-receipt').addEventListener('click', function () { window.print(); });
			<?php if ($autoPrint): ?>
			window.addEventListener('load', function () { window.print(); });
			<?php endif; ?>
		</script>
	<?php endif; ?>
</body>
</html>
