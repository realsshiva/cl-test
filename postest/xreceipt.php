<?php
require_once __DIR__ . '/pos_shift_helpers.php';
require_once __DIR__ . '/receipt_back.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function receiptMoney(int $cents): string
{
	$sign = $cents < 0 ? '-' : '';
	$absolute = abs($cents);
	return $sign . '₱' . number_format($absolute / 100, 2);
}

$shiftIdInput = $_GET['shiftId'] ?? '';
$shiftId = is_string($shiftIdInput) ? filter_var($shiftIdInput, FILTER_VALIDATE_INT) : false;
$tokenInput = $_GET['token'] ?? '';
$logoutRequested = ($_GET['logout'] ?? '') === '1';
$logoutPrint = $logoutRequested
	&& is_string($tokenInput)
	&& is_string($_SESSION['pos_print_token'] ?? null)
	&& hash_equals((string)$_SESSION['pos_print_token'], $tokenInput)
	&& $shiftId !== false
	&& (int)($_SESSION['pos_print_shift_id'] ?? 0) === $shiftId;

if ($shiftId === false || $shiftId < 1) {
	http_response_code(400);
	exit('A valid shift is required.');
}
if ($logoutRequested && !$logoutPrint) {
	http_response_code(403);
	exit('The shift receipt print session has expired.');
}
if (!$logoutPrint) {
	posRequireLogin();
}

$loadError = '';
$report = null;
$printedBy = $logoutPrint
	? (string)($_SESSION['pos_print_by_name'] ?? '')
	: (string)($_SESSION['pos_user_name'] ?? '');

try {
	$report = posGetShiftReport((int)$shiftId);
	$shift = $report['shift'];
	if (!$logoutPrint && !posIsOwner()) {
		$todayResult = $conn->query('SELECT CURDATE() AS `today`');
		$todayRow = $todayResult->fetch_assoc();
		$isOwnShift = (int)$shift['ua-userID'] === (int)$_SESSION['pos_user_id'];
		$isClosedToday = strtolower((string)$shift['sxm-status']) === 'closed'
			&& (string)$shift['sxm-businessDate'] === (string)($todayRow['today'] ?? '');
		if (!$isOwnShift || !$isClosedToday) {
			http_response_code(403);
			$loadError = 'Cashiers may print only their own closed shift report for today.';
		}
	}
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('X-report receipt could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'The X-report receipt could not be loaded.';
}

$autoPrint = ($_GET['autoPrint'] ?? '') === '1' && $loadError === '';
// The Back button: the sign-in page when this is the shift-close print, the X-Reports page otherwise.
$backUrl = $logoutPrint ? 'plogin.php' : 'pxreport.php';
$backLabel = $logoutPrint ? 'Back to sign in' : 'Back to X-Reports';
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>X-Reading · CakeLab POS</title>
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
		.receipt-error { width: min(440px, 100%); margin: 60px auto; }
		.receipt-error h1 { font-size: 1.4rem; }
		.print-actions { display: flex; flex-direction: column; align-items: center; gap: 8px; margin: 20px auto 0; }
		.print-buttons { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; }
		.print-actions p { margin: 0; color: var(--cl-muted); }
		@media screen and (min-width: 480px) {
			.receipt { zoom: 1.35; }
		}
		@page { size: 58mm 200mm; margin: 0; }
		@media print {
			html, body { width: 58mm; margin: 0; padding: 0; background: #fff; }
			.receipt { width: 58mm; margin: 0; padding: 1mm 5mm 1mm 0; border: 0; border-radius: 0; box-shadow: none; color: #000; zoom: .85; }
			.receipt-logo, .print-actions { display: none; }
		}
	</style>
</head>
<body>
	<?php if ($loadError !== ''): ?>
		<main class="receipt-error cl-card"><h1>X-Report unavailable</h1><p class="cl-alert cl-alert-danger"><?= e($loadError) ?></p><p><?= receiptBackButton($backUrl, $backLabel) ?></p></main>
	<?php else:
		$shift = $report['shift'];
		$status = strtoupper((string)$shift['sxm-status']);
		$openedAt = $shift['sxm-openedTime'] ? date('M d, Y h:i A', strtotime((string)$shift['sxm-openedTime'])) : '—';
		$closedAt = $shift['sxm-closedTime'] ? date('M/d/Y h:i A', strtotime((string)$shift['sxm-closedTime'])) : '—';
		$varianceLabel = $report['varianceCents'] < 0 ? 'Variance (Short)' : 'Variance';
	?>
		<main class="receipt" id="receipt">
			<img class="receipt-logo" src="/cl-test/assets/logos/cakelab-logotype/clLogotype.svg" alt="CakeLab" width="120" height="37">
			<header class="center">
				<h1>The Dessert Shop by Grace</h1>
				<p>Hidden Garden Vigan</p>
				<p>Bulala Centro, Vigan City, Ilocos Sur</p>
			</header>
			<hr class="rule">
			<p class="center total">X-READING (SHIFT REPORT)</p>
			<hr class="rule">
			<p><strong>Branch:</strong> Retail Stall - Hidden Garden Vigan</p>
			<p><strong>Shift #:</strong> Shift #<?= e($shift['sxm-shiftNumber']) ?> (ID: <?= e($shift['sxm-shiftId']) ?>)</p>
			<p><strong>Cashier:</strong> <?= e($shift['ua-fullName']) ?></p>
			<p><strong>Status:</strong> <?= e($status) ?></p>
			<p><strong>Opened:</strong> <?= e($openedAt) ?></p>
			<p><strong>Closed:</strong> <?= e($closedAt) ?></p>
			<hr class="rule">
			<p class="section-title">SHIFT SALES SUMMARY</p>
			<div class="row"><span>Transactions:</span><span><?= e($report['transactionCount']) ?></span></div>
			<div class="row"><span>Gross Sales:</span><span><?= e(receiptMoney($report['grossSalesCents'])) ?></span></div>
			<div class="row"><span>Less: SC/PWD Discounts:</span><span>-<?= e(receiptMoney($report['scDiscountCents'])) ?></span></div>
			<div class="row"><span>Less: Voids (<?= e($report['voidCount']) ?>):</span><span>-<?= e(receiptMoney($report['voidAmountCents'])) ?></span></div>
			<div class="row total"><span>NET SALES (NON-VAT):</span><span><?= e(receiptMoney($report['netSalesCents'])) ?></span></div>
			<hr class="rule">
			<p class="section-title">PAYMENT BREAKDOWN</p>
			<div class="row"><span>Cash Sales:</span><span><?= e(receiptMoney($report['cashSalesCents'])) ?></span></div>
			<div class="row"><span>E-Wallet / Bank:</span><span><?= e(receiptMoney($report['otherSalesCents'])) ?></span></div>
			<hr class="rule">
			<p class="section-title">CASH DRAWER RECONCILIATION</p>
			<div class="row"><span>Opening Cash:</span><span><?= e(receiptMoney($report['openingCashCents'])) ?></span></div>
			<div class="row"><span>+ Cash Sales:</span><span><?= e(receiptMoney($report['cashSalesCents'])) ?></span></div>
			<div class="row"><span>- Cash Voids:</span><span>-<?= e(receiptMoney($report['cashVoidCents'])) ?></span></div>
			<div class="row total"><span>Expected Cash:</span><span><?= e(receiptMoney($report['expectedCashCents'])) ?></span></div>
			<div class="row"><span>Actual Counted:</span><span><?= e(receiptMoney($report['countedCashCents'])) ?></span></div>
			<div class="row"><span><?= e($varianceLabel) ?>:</span><span><?= e(receiptMoney($report['varianceCents'])) ?></span></div>
			<hr class="rule">
			<p>Printed: <?= e(date('m/d/Y h:i A')) ?></p>
			<p>By: <?= e($printedBy) ?></p>
			<p class="center">* Shift Report Only *</p>
		</main>
		<div class="print-actions">
			<div class="print-buttons">
				<?php if ($logoutPrint): ?>
					<button class="cl-btn cl-btn-secondary" type="button" id="back-to-sign-in"><?= clIcon('arrow-left') ?><?= e($backLabel) ?></button>
				<?php else: ?>
					<?= receiptBackButton($backUrl, $backLabel) ?>
				<?php endif; ?>
				<button class="cl-btn cl-btn-primary" type="button" onclick="window.print()"><?= clIcon('print') ?>Print X-Report</button>
			</div>
			<p id="print-status" role="status"></p>
		</div>
		<script>
			(function () {
				const logoutAfterPrint = <?= $logoutPrint ? 'true' : 'false' ?>;
				const logoutToken = <?= json_encode($logoutPrint ? $tokenInput : '') ?>;
				let finished = false;
				// Ends the shift-close print session and returns to the sign-in page.
				// leaveAnyway: the Back button still leaves when the print session has already expired.
				async function finishLogout(leaveAnyway) {
					if (finished) return;
					finished = true;
					try {
						const body = new URLSearchParams({action: 'finish_logout', token: logoutToken});
						const response = await fetch('pos_logout.php', {method: 'POST', body: body});
						if (!response.ok) throw new Error('Logout could not be completed.');
						window.location.replace('plogin.php');
					} catch (error) {
						if (leaveAnyway) {
							window.location.replace('plogin.php');
							return;
						}
						finished = false;
						document.getElementById('print-status').textContent =
							error instanceof Error ? error.message : 'Logout could not be completed.';
					}
				}
				window.addEventListener('afterprint', function () {
					if (logoutAfterPrint) finishLogout(false);
				});
				const backToSignIn = document.getElementById('back-to-sign-in');
				if (backToSignIn) {
					backToSignIn.addEventListener('click', function () { finishLogout(true); });
				}
				<?php if ($autoPrint): ?>
				window.addEventListener('load', function () { window.print(); }, {once: true});
				<?php endif; ?>
			}());
		</script>
	<?php endif; ?>
	<?= receiptBackScript() ?>
</body>
</html>