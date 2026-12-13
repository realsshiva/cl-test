<?php
require_once __DIR__ . '/pos_zreport_helpers.php';
require_once __DIR__ . '/receipt_back.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function receiptMoney(int $cents): string
{
	$sign = $cents < 0 ? '-' : '';
	return $sign . '₱' . number_format(abs($cents) / 100, 2);
}

$loadError = '';
$report = null;
$autoPrint = false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
	http_response_code(405);
	exit('Use the Z-report page to generate and print a report.');
}

$action = $_POST['action'] ?? '';
$source = $_POST['source'] ?? '';
$businessDateInput = $_POST['business_date'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';
if ($action !== 'print_daily_zreport'
	|| !is_string($source)
	|| !in_array($source, ['landing', 'records'], true)
	|| !is_string($businessDateInput)
	|| !is_string($submittedToken)
	|| !hash_equals(posCsrfToken(), $submittedToken)) {
	http_response_code(400);
	exit('This Z-report request expired or is invalid. Reload the page and try again.');
}

$businessDate = null;
try {
	$businessDate = posValidateBusinessDate($businessDateInput);
	$todayResult = $conn->query('SELECT CURDATE() AS `today`');
	$todayRow = $todayResult->fetch_assoc();
	if (!$todayRow || !isset($todayRow['today'])) {
		throw new RuntimeException('The database did not return its current business date.');
	}
	$today = (string)$todayRow['today'];
	if ($businessDate > $today) {
		http_response_code(400);
		throw new RuntimeException('A future business date cannot be printed.');
	}

	if ($source === 'landing') {
		if ($businessDate !== $today) {
			http_response_code(403);
			throw new RuntimeException('The landing-page Z-report button is limited to today.');
		}
	} else {
		posRequireLogin();
		if (posIsCashier()) {
			$userId = (int)$_SESSION['pos_user_id'];
			$accessQuery = $conn->prepare(
				'SELECT 1 FROM `m16_shift_xmaster`
				 WHERE `ua-userID` = ? AND `sxm-businessDate` = ? LIMIT 1'
			);
			$accessQuery->bind_param('is', $userId, $businessDate);
			$accessQuery->execute();
			$hasOwnShift = $accessQuery->get_result()->num_rows === 1;
			$accessQuery->close();
			if (!$hasOwnShift) {
				http_response_code(403);
				throw new RuntimeException('Cashiers may print only dates on which they had a shift.');
			}
		}
	}

	$report = posGetOrCreateDailyZReport($businessDate);
	$autoPrint = true;
} catch (mysqli_sql_exception $exception) {
	error_log('Z-report generation database error: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'The Z-report could not be generated. Check the PHP error log for database details.';
} catch (RuntimeException | InvalidArgumentException $exception) {
	if (http_response_code() < 400) {
		http_response_code(409);
	}
	$loadError = $exception->getMessage();
}

$zReport = $report['zReport'] ?? null;
$summary = $report['summary'] ?? null;

// The Back button returns to the page the report was requested from.
if ($source === 'landing') {
	$backUrl = 'plogin.php';
	$backLabel = 'Back to sign in';
} else {
	$backQuery = [];
	if ($businessDate !== null) {
		$backQuery['date'] = $businessDate;
	}
	if (($_POST['embedded'] ?? '') === '1') {
		$backQuery['embedded'] = '1';
	}
	$backUrl = 'pzreport.php' . ($backQuery ? '?' . http_build_query($backQuery) : '');
	$backLabel = 'Back to Z-Report';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Z-Reading · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		/* Printed on 58 mm paper. On screen it shows as a paper slip on the cream canvas. */
		body { padding: 40px 16px; }
		.receipt { width: 58mm; margin: 0 auto; padding: 5mm 3mm; background: var(--cl-surface); color: var(--cl-ink); border: 1px solid var(--cl-border); border-radius: 6px; box-shadow: var(--cl-shadow); font-size: 10px; line-height: 1.28; }
		.receipt-logo { display: block; width: 120px; height: 37px; margin: 0 auto 6px; object-fit: cover; }
		.center { text-align: center; }
		.receipt h1 { margin: 0 0 3px; font-family: inherit; font-size: 13px; font-weight: 700; letter-spacing: 0; }
		.receipt p { margin: 2px 0; }
		.rule { border: 0; border-top: 1px dashed currentColor; margin: 6px 0; }
		.receipt .section-title { margin: 7px 0 4px; font-weight: 700; }
		.row { display: grid; grid-template-columns: minmax(0, 1fr) max-content; gap: 4px; margin: 2px 0; }
		.row span:first-child { overflow-wrap: anywhere; }
		.row span:last-child { white-space: nowrap; text-align: right; }
		.total { font-weight: 700; }
		.indent { padding-left: 7px; }
		.receipt-error { width: min(440px, 100%); margin: 60px auto; }
		.receipt-error h1 { font-size: 1.4rem; }
		.print-actions { display: flex; flex-direction: column; align-items: center; gap: 8px; margin: 20px auto 0; }
		.print-buttons { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; }
		.print-actions p { margin: 0; color: var(--cl-muted); }
		@media screen and (min-width: 480px) {
			.receipt { zoom: 1.35; }
		}
		@page { size: 58mm 250mm; margin: 0; }
		@media print {
			html, body { width: 58mm; margin: 0; padding: 0; background: #fff; }
			.receipt { width: 58mm; margin: 0; padding: 1mm 5mm 1mm 0; border: 0; border-radius: 0; box-shadow: none; color: #000; zoom: .85; }
			.receipt-logo, .print-actions { display: none; }
		}
	</style>
</head>
<body>
	<?php if ($loadError !== ''): ?>
		<main class="receipt-error cl-card">
			<h1>Z-Report unavailable</h1>
			<p class="cl-alert cl-alert-danger"><?= e($loadError) ?></p>
			<p><?= receiptBackButton($backUrl, $backLabel) ?></p>
		</main>
	<?php else:
		$businessDate = (string)$report['businessDate'];
		$generatedAt = date('m/d/Y h:i A', strtotime((string)$zReport['dzm-GeneratedDate']));
		$varianceLabel = $summary['varianceCents'] < 0 ? 'Net Daily Variance (Short)' : 'Net Daily Variance';
	?>
		<main class="receipt" id="receipt">
			<img class="receipt-logo" src="/cl-test/assets/logos/cakelab-logotype/clLogotype.svg" alt="CakeLab" width="120" height="37">
			<header class="center">
				<h1>The Dessert Shop by Grace</h1>
				<p>Hidden Garden Vigan</p>
				<p>Bulala Centro, Vigan City, Ilocos Sur</p>
			</header>
			<hr class="rule">
			<p class="center total">Z-READING (END-OF-DAY REPORT)</p>
			<hr class="rule">
			<p><strong>Branch:</strong> Retail Stall - Hidden Garden Vigan</p>
			<p><strong>Business Date:</strong> <?= e(date('m/d/Y', strtotime($businessDate))) ?></p>
			<p><strong>Z-Counter:</strong> <?= e($zReport['dzm-zReportID']) ?></p>
			<p><strong>Generated At:</strong> <?= e($generatedAt) ?></p>
			<hr class="rule">
			<p class="section-title">SHIFT BREAKDOWN (<?= count($report['shifts']) ?> SHIFTS)</p>
			<?php foreach ($report['shifts'] as $index => $shiftReport): ?>
				<p><strong>Shift #<?= $index + 1 ?> - <?= e($shiftReport['shift']['ua-fullName']) ?></strong></p>
				<div class="row"><span>Net Sales (Non-VAT):</span><span><?= e(receiptMoney($shiftReport['netSalesCents'])) ?></span></div>
				<div class="row"><span>Cash Variance:</span><span><?= e(receiptMoney($shiftReport['varianceCents'])) ?></span></div>
			<?php endforeach; ?>
			<hr class="rule">
			<p class="section-title">DAILY SALES SUMMARY</p>
			<div class="row"><span>Total Transactions:</span><span><?= e($summary['transactionCount']) ?></span></div>
			<div class="row"><span>Gross Sales:</span><span><?= e(receiptMoney($summary['grossSalesCents'])) ?></span></div>
			<div class="row"><span>Less: SC/PWD Discounts:</span><span>-<?= e(receiptMoney($summary['scDiscountCents'])) ?></span></div>
			<div class="row"><span>Less: Voids (<?= e($summary['voidCount']) ?>):</span><span>-<?= e(receiptMoney($summary['voidAmountCents'])) ?></span></div>
			<div class="row indent"><span>- Restocked (<?= e($summary['restockedCount']) ?>):</span><span><?= e($summary['restockedQuantity']) ?> units</span></div>
			<div class="row indent"><span>- Wasted (<?= e($summary['wastedCount']) ?>):</span><span><?= e($summary['wastedQuantity']) ?> units</span></div>
			<div class="row total"><span>NET SALES (NON-VAT):</span><span><?= e(receiptMoney($summary['netSalesCents'])) ?></span></div>
			<hr class="rule">
			<p class="section-title">PAYMENT &amp; DRAWER SUMMARY</p>
			<div class="row"><span>Total Cash Sales:</span><span><?= e(receiptMoney($summary['cashSalesCents'])) ?></span></div>
			<div class="row"><span>Total E-Wallet/Bank:</span><span><?= e(receiptMoney($summary['otherSalesCents'])) ?></span></div>
			<div class="row"><span>Total Opening Cash:</span><span><?= e(receiptMoney($summary['openingCashCents'])) ?></span></div>
			<div class="row"><span>Total Expected Cash:</span><span><?= e(receiptMoney($summary['expectedCashCents'])) ?></span></div>
			<div class="row"><span>Total Actual Counted:</span><span><?= e(receiptMoney($summary['countedCashCents'])) ?></span></div>
			<div class="row"><span><?= e($varianceLabel) ?>:</span><span><?= e(receiptMoney($summary['varianceCents'])) ?></span></div>
			<hr class="rule">
			<p class="section-title">ACCUMULATED GRAND TOTAL</p>
			<div class="row"><span>Prev. Grand Total:</span><span><?= e(receiptMoney(posAmountToCents($zReport['dzm-PrevGrandTotal']))) ?></span></div>
			<div class="row"><span>+ Today Non-VAT Sales:</span><span>+<?= e(receiptMoney(posAmountToCents($zReport['dzm-DayNetSales']))) ?></span></div>
			<div class="row total"><span>NEW GRAND TOTAL:</span><span><?= e(receiptMoney(posAmountToCents($zReport['dzm-NewGrandTotal']))) ?></span></div>
			<hr class="rule">
			<p class="center total">*** END OF BUSINESS DAY ***</p>
		</main>
		<div class="print-actions">
			<div class="print-buttons">
				<?= receiptBackButton($backUrl, $backLabel) ?>
				<button class="cl-btn cl-btn-primary" type="button" onclick="window.print()"><?= clIcon('print') ?>Print Z-Report</button>
			</div>
			<p id="print-status" role="status"></p>
		</div>
		<?php if ($autoPrint): ?>
			<script>
				window.addEventListener('load', function () { window.print(); }, {once: true});
			</script>
		<?php endif; ?>
	<?php endif; ?>
	<?= receiptBackScript() ?>
</body>
</html>
