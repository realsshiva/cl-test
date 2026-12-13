<?php
require_once __DIR__ . '/pos_zreport_helpers.php';
posRequireLogin();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function reportMoney(int $cents): string
{
	$sign = $cents < 0 ? '-' : '';
	return $sign . '₱' . number_format(abs($cents) / 100, 2);
}

$embedded = ($_GET['embedded'] ?? '') === '1';
$dateInput = $_GET['date'] ?? '';
$selectedDate = is_string($dateInput) ? $dateInput : '';
$error = '';
$dateError = '';
$state = null;

try {
	$todayResult = $conn->query('SELECT CURDATE() AS `today`');
	$todayRow = $todayResult->fetch_assoc();
	if (!$todayRow || !isset($todayRow['today'])) {
		throw new RuntimeException('The database did not return its current business date.');
	}
	$today = new DateTimeImmutable((string)$todayRow['today']);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Z-report date lookup failed: ' . $exception->getMessage());
	http_response_code(500);
	$error = 'The Z-report could not be loaded.';
	$today = new DateTimeImmutable('today');
}

if ($selectedDate === '') {
	$selectedDate = $today->format('Y-m-d');
} else {
	$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate);
	$dateProblems = DateTimeImmutable::getLastErrors();
	if (!$parsedDate
		|| ($dateProblems !== false && ($dateProblems['warning_count'] > 0 || $dateProblems['error_count'] > 0))
		|| $parsedDate->format('Y-m-d') !== $selectedDate
		|| $parsedDate > $today) {
		$dateError = 'Choose a valid business date not later than today.';
		$selectedDate = $today->format('Y-m-d');
	} else {
		$selectedDate = $parsedDate->format('Y-m-d');
	}
}

if ($error === '') {
	try {
		if (posIsCashier()) {
			$userId = (int)$_SESSION['pos_user_id'];
			$accessQuery = $conn->prepare(
				'SELECT 1 FROM `m16_shift_xmaster`
				 WHERE `ua-userID` = ? AND `sxm-businessDate` = ? LIMIT 1'
			);
			$accessQuery->bind_param('is', $userId, $selectedDate);
			$accessQuery->execute();
			$hasOwnShift = $accessQuery->get_result()->num_rows === 1;
			$accessQuery->close();
			if (!$hasOwnShift) {
				http_response_code(403);
				$error = 'You can only view the daily report for a business date when you had a shift.';
			}
		}
		if ($error === '') {
			$state = posGetDailyZState($selectedDate);
		}
	} catch (mysqli_sql_exception | RuntimeException | InvalidArgumentException $exception) {
		error_log('Z-report summary could not be loaded: ' . $exception->getMessage());
		http_response_code(500);
		$error = 'The Z-report could not be loaded. Please try again.';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Z-Report · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.date-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-form .cl-field { margin: 0; min-width: 170px; }
		.report-sections { display: grid; gap: 16px; }
		.report-figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 28px; margin: 0; }
		.report-figures div { display: flex; justify-content: space-between; gap: 12px; padding: 9px 0; border-bottom: 1px solid var(--cl-border); }
		.report-figures dt { color: var(--cl-muted); }
		.report-figures dd { margin: 0; color: var(--cl-ink); font-weight: 600; text-align: right; font-variant-numeric: tabular-nums; }
		.shift-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; }
		.shift { padding: 14px 16px; border: 1px solid var(--cl-border); border-radius: var(--cl-radius); background: var(--cl-surface-2); }
		.shift h3 { margin: 0 0 6px; }
		.shift .report-figures { grid-template-columns: 1fr; }
		.empty-note { margin: 0; color: var(--cl-muted); }
		.print-form { margin-top: 4px; }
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
				<h1 class="cl-title">Z-Report</h1>
				<p class="cl-subtitle">Daily report combines the day's cashier shifts (<?= POS_MIN_SHIFTS_FOR_Z ?> to <?= POS_MAX_SHIFTS ?>) and keeps the generated grand total for reprints.</p>
			</div>
		</header>
		<div class="cl-toolbar">
			<form class="date-form" method="get">
				<?php if ($embedded): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
				<div class="cl-field">
					<label for="zreport-date">Business date</label>
					<input id="zreport-date" type="date" name="date" value="<?= e($selectedDate) ?>" max="<?= e($today->format('Y-m-d')) ?>" required>
				</div>
				<button class="cl-btn cl-btn-secondary" type="submit">Show</button>
			</form>
		</div>
		<?php if ($dateError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= e($dateError) ?></p><?php endif; ?>
		<?php if ($error !== ''): ?>
			<p class="cl-alert cl-alert-danger" role="alert"><?= e($error) ?></p>
		<?php elseif ($state !== null): ?>
			<?php if ($state['ready']): ?>
				<p class="cl-alert cl-alert-success" role="status"><?= count($state['shifts']) === 1 ? 'The only shift of the day is closed' : 'All ' . count($state['shifts']) . ' shifts are closed' ?>. The Z-report is ready<?= $state['zReport'] ? ' for reprinting' : ' to generate' ?>.</p>
			<?php else: ?>
				<p class="cl-alert cl-alert-warning" role="status"><?= (int)$state['closedCount'] ?> of <?= count($state['shifts']) ?> cashier shifts closed. The Z-report becomes available once <?= posMinShiftsForZPhrase() ?> and no shift is still open (up to <?= POS_MAX_SHIFTS ?> shifts a day).</p>
			<?php endif; ?>

			<div class="report-sections">
				<section class="cl-card">
					<div class="cl-card-header"><h2 class="cl-card-title">Shift breakdown (<?= count($state['shifts']) ?> <?= count($state['shifts']) === 1 ? 'shift' : 'shifts' ?>)</h2></div>
					<div class="shift-grid">
						<?php for ($index = 0, $slots = max(POS_MIN_SHIFTS_FOR_Z, count($state['shifts'])); $index < $slots; $index++): ?>
							<div class="shift">
								<h3>Shift #<?= $index + 1 ?><?= isset($state['shifts'][$index]) ? ' - ' . e($state['shifts'][$index]['shift']['ua-fullName']) : '' ?></h3>
								<?php if (!isset($state['shifts'][$index])): ?>
									<p class="empty-note">No cashier shift has been opened for this position.</p>
								<?php else:
									$shiftReport = $state['shifts'][$index];
								?>
									<dl class="report-figures">
										<div><dt>Status</dt><dd><?= e($shiftReport['shift']['sxm-status']) ?></dd></div>
										<div><dt>Net Sales (Non-VAT)</dt><dd><?= e(reportMoney($shiftReport['netSalesCents'])) ?></dd></div>
										<div><dt>Cash Variance</dt><dd><?= e(reportMoney($shiftReport['varianceCents'])) ?></dd></div>
									</dl>
								<?php endif; ?>
							</div>
						<?php endfor; ?>
					</div>
				</section>

				<section class="cl-card">
					<div class="cl-card-header"><h2 class="cl-card-title">Daily sales summary</h2></div>
					<dl class="report-figures">
						<div><dt>Total Transactions</dt><dd><?= e($state['summary']['transactionCount']) ?></dd></div>
						<div><dt>Gross Sales</dt><dd><?= e(reportMoney($state['summary']['grossSalesCents'])) ?></dd></div>
						<div><dt>Less: SC/PWD Discounts</dt><dd>-<?= e(reportMoney($state['summary']['scDiscountCents'])) ?></dd></div>
						<div><dt>Less: Voids (<?= e($state['summary']['voidCount']) ?>)</dt><dd>-<?= e(reportMoney($state['summary']['voidAmountCents'])) ?></dd></div>
						<div><dt>Restocked (<?= e($state['summary']['restockedCount']) ?>)</dt><dd><?= e($state['summary']['restockedQuantity']) ?> units</dd></div>
						<div><dt>Wasted (<?= e($state['summary']['wastedCount']) ?>)</dt><dd><?= e($state['summary']['wastedQuantity']) ?> units</dd></div>
						<div><dt>Net Sales (Non-VAT)</dt><dd><?= e(reportMoney($state['summary']['netSalesCents'])) ?></dd></div>
					</dl>
				</section>

				<section class="cl-card">
					<div class="cl-card-header"><h2 class="cl-card-title">Payment &amp; drawer summary</h2></div>
					<dl class="report-figures">
						<div><dt>Total Cash Sales</dt><dd><?= e(reportMoney($state['summary']['cashSalesCents'])) ?></dd></div>
						<div><dt>Total E-Wallet / Bank</dt><dd><?= e(reportMoney($state['summary']['otherSalesCents'])) ?></dd></div>
						<div><dt>Total Opening Cash</dt><dd><?= e(reportMoney($state['summary']['openingCashCents'])) ?></dd></div>
						<div><dt>Total Expected Cash</dt><dd><?= e(reportMoney($state['summary']['expectedCashCents'])) ?></dd></div>
						<div><dt>Total Actual Counted</dt><dd><?= e(reportMoney($state['summary']['countedCashCents'])) ?></dd></div>
						<div><dt>Net Daily Variance</dt><dd><?= e(reportMoney($state['summary']['varianceCents'])) ?></dd></div>
					</dl>
				</section>

				<section class="cl-card">
					<div class="cl-card-header"><h2 class="cl-card-title">Accumulated grand total</h2></div>
					<?php if ($state['zReport']): ?>
						<dl class="report-figures">
							<div><dt>Prev. Grand Total</dt><dd><?= e(reportMoney(posAmountToCents($state['zReport']['dzm-PrevGrandTotal']))) ?></dd></div>
							<div><dt>Today Non-VAT Sales</dt><dd>+<?= e(reportMoney(posAmountToCents($state['zReport']['dzm-DayNetSales']))) ?></dd></div>
							<div><dt>New Grand Total</dt><dd><?= e(reportMoney(posAmountToCents($state['zReport']['dzm-NewGrandTotal']))) ?></dd></div>
						</dl>
					<?php else: ?>
						<p class="empty-note">The grand total will be saved when this report is first generated.</p>
					<?php endif; ?>
				</section>

				<form class="print-form" method="post" action="zreceipt.php">
					<input type="hidden" name="action" value="print_daily_zreport">
					<input type="hidden" name="source" value="records">
					<?php if ($embedded): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
					<input type="hidden" name="business_date" value="<?= e($selectedDate) ?>">
					<input type="hidden" name="csrf_token" value="<?= e(posCsrfToken()) ?>">
					<button class="cl-btn cl-btn-primary" type="submit" <?= $state['ready'] ? '' : 'disabled' ?>>
						<?= clIcon('print') ?><?= $state['zReport'] ? 'Reprint Z-Report' : 'Generate & Print Z-Report' ?>
					</button>
				</form>
			</div>
		<?php endif; ?>
	</main>
</body>
</html>
