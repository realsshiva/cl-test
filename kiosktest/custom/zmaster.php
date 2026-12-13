<?php
// zmaster.php - Z-Report of the kiosk counter (m17.2-shift_zmaster).
// One report per business date, made of the day's cashier shifts (up to KIOSK_MAX_SHIFTS).
//   Owner:   sees the report of any date, however many shifts are open or closed.
//   Cashier: sees it once at least KIOSK_MIN_SHIFTS_FOR_Z shifts of the date are closed and none is open.
// There is no X-report: an unfinished day is never shown to a cashier.
// Records › Shifts opens it with ?date=YYYY-MM-DD&reprint=1: the print dialog opens at once
// and the slip is marked as a reprint.
require_once __DIR__ . '/../kiosk_auth.php';
kioskRequireLogin();
$reprint = ($_GET['reprint'] ?? '') === '1';

$today = kioskBusinessDate();
$dateInput = $_GET['date'] ?? $today;
$businessDate = is_string($dateInput) ? $dateInput : '';
$dateError = '';
$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $businessDate);
if (!$parsedDate || $parsedDate->format('Y-m-d') !== $businessDate) {
	$dateError = 'Choose a valid date.';
	$businessDate = $today;
} elseif ($businessDate > $today) {
	$dateError = 'A Z-report cannot be shown for a future date.';
	$businessDate = $today;
}
$dateLabel = date('F j, Y', strtotime($businessDate));

$state = null;
$loadError = '';
try {
	$state = kioskDailyZState($businessDate);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Kiosk Z-report could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'The Z-report could not be loaded. Please try again.';
}

$isOwner = kioskIsOwner();
$shiftCount = $state ? count($state['shifts']) : 0;
$closedCount = $state ? $state['closedCount'] : 0;
$ready = $state ? $state['ready'] : false;
// The only place that decides who sees the figures.
$canView = $state !== null && ($isOwner || $ready);
$canPrint = $canView && $shiftCount > 0;
$slotCount = max(KIOSK_MIN_SHIFTS_FOR_Z, $shiftCount);
// "at least 1 cashier shift is closed" / "at least 2 cashier shifts are closed", for the messages.
$minShiftsPhrase = 'at least ' . KIOSK_MIN_SHIFTS_FOR_Z
	. (KIOSK_MIN_SHIFTS_FOR_Z === 1 ? ' cashier shift is closed' : ' cashier shifts are closed');
$hasOpenShift = $shiftCount > $closedCount;

function zTime($value): string
{
	return $value === null || $value === '' ? '—' : date('M j, Y g:i A', strtotime((string)$value));
}

// One "label ..... value" row of a figure list.
function zFigure(string $label, string $value, string $class = ''): string
{
	return '<div' . ($class !== '' ? ' class="' . $class . '"' : '') . '><dt>' . kioskEscape($label) . '</dt><dd>' . kioskEscape($value) . '</dd></div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Z-Report · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		.z-date-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.z-date-form .cl-field { margin: 0; min-width: 190px; }
		.z-report { display: grid; gap: 20px; }
		.z-report .ks-figures { grid-template-columns: 1fr; }
		.z-print-head, .z-print-foot { display: none; }
		.z-shifts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px 32px; }
		.z-shift h3 { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin: 0 0 4px; font-size: 1rem; }
		.z-note { margin: 12px 0 0; color: var(--cl-muted); font-size: .9rem; }
		.z-empty { margin: 0; padding: 18px 0; color: var(--cl-muted); }
		.z-total dd { font-size: 1.05rem; }
		.z-negative dd { color: var(--cl-danger-dark); }
		.z-wait { max-width: 640px; }
		.z-wait-count { margin: 14px 0 0; font-size: 1.6rem; font-weight: 700; color: var(--cl-ink); }
		.z-wait-count small { font-size: .9rem; font-weight: 500; color: var(--cl-muted); }
		@media (max-width: 900px) {
			.z-shifts { grid-template-columns: 1fr; gap: 20px; }
		}

		/* Printed as a slip on 58 mm paper, like the receipts (posk/kreceipt.php): one narrow column
		   that starts at the left edge of the paper, with the spare room kept on the right so the
		   printer does not cut the amounts. No shell, no cards. */
		@page { size: 58mm 297mm; margin: 0; }
		@media print {
			html, body { width: 58mm; margin: 0; padding: 0 !important; background: #fff !important; }
			body { color: #000; font-size: 10px; line-height: 1.28; }
			.cl-page-header, .cl-alert, .cl-dialog { display: none !important; }
			.cl-main { width: 58mm; max-width: 58mm; margin: 0; padding: 1mm 5mm 1mm 0; zoom: .85; }
			.z-print-head, .z-print-foot { display: block; text-align: center; }
			.z-print-head h2 { margin: 0; font-size: 13px; }
			.z-print-head p, .z-print-foot p { margin: 1px 0 0; }
			.z-print-head .z-print-title { margin-top: 4px; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
			.z-print-foot { margin-top: 2mm; padding-top: 2mm; border-top: 1px dashed #000; }
			.z-report, .z-report .cl-grid { display: block; }
			.z-report .cl-card { margin: 2mm 0 0; padding: 2mm 0 0; border: 0; border-top: 1px dashed #000; border-radius: 0; background: none; box-shadow: none; }
			.z-report .cl-card-header { display: block; margin: 0 0 1mm; padding: 0; border: 0; }
			.z-report .cl-card-title { font-size: 10px; letter-spacing: .04em; text-transform: uppercase; color: #000; }
			.z-shifts { display: block; }
			.z-shift { break-inside: avoid; }
			.z-shift + .z-shift { margin-top: 2mm; }
			.z-shift h3 { margin: 0; font-size: 10px; }
			.z-shift h3 .cl-tag { padding: 0; border: 0; background: none; color: #000; font-size: 10px; font-weight: 700; }
			.z-shift h3 .cl-tag::before { display: none; }
			.z-report .ks-figures { display: block; }
			.z-report .ks-figures div { gap: 4px; padding: 1px 0; border: 0; }
			.z-report .ks-figures dt { min-width: 0; color: #000; overflow-wrap: anywhere; }
			.z-report .ks-figures dd, .z-negative dd { color: #000; overflow-wrap: anywhere; }
			.z-total dd { font-size: 11px; }
			.z-note, .z-empty { margin: 1mm 0 0; padding: 0; color: #000; font-size: 9px; }
		}
	</style>
</head>
<body>
	<?php include __DIR__ . '/../kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Kiosk</p>
				<h1 class="cl-title">Z-Report</h1>
				<p class="cl-subtitle">End-of-day report of the kiosk counter. It combines the cashier shifts of a business date (<?= KIOSK_MIN_SHIFTS_FOR_Z ?> to <?= KIOSK_MAX_SHIFTS ?>) and carries the accumulated grand total.</p>
			</div>
			<?php if ($canPrint): ?>
				<div class="cl-page-actions">
					<button class="cl-btn cl-btn-primary" type="button" id="z-print-button"><?= clIcon('receipt') ?>Print Z-Report</button>
				</div>
			<?php endif; ?>
		</header>

		<div class="cl-toolbar">
			<form class="z-date-form" method="get" action="zmaster.php">
				<div class="cl-field">
					<label for="z-date">Business date</label>
					<input id="z-date" name="date" type="date" value="<?= kioskEscape($businessDate) ?>" max="<?= kioskEscape($today) ?>" required>
				</div>
				<button class="cl-btn cl-btn-secondary" type="submit">Show</button>
				<?php if ($businessDate !== $today): ?><a class="cl-btn cl-btn-ghost" href="zmaster.php">Today</a><?php endif; ?>
			</form>
		</div>

		<?php if ($dateError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($dateError) ?></p><?php endif; ?>
		<?php if ($loadError !== ''): ?>
			<p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></p>
		<?php elseif (!$canView): ?>
			<section class="cl-card z-wait" aria-labelledby="z-wait-heading">
				<div class="cl-card-header">
					<div>
						<h2 class="cl-card-title" id="z-wait-heading">Z-report of <?= kioskEscape($dateLabel) ?> is not ready yet</h2>
					</div>
				</div>
				<p class="cl-muted">The Z-report shows once <?= $minShiftsPhrase ?> for the day and no shift is still open (up to <?= KIOSK_MAX_SHIFTS ?> shifts a day). A shift closes when its cashier counts the cash and logs out.</p>
				<p class="z-wait-count"><?= (int)$closedCount ?> of <?= (int)$shiftCount ?> <small>opened shifts closed so far (at least <?= KIOSK_MIN_SHIFTS_FOR_Z ?> needed)</small></p>
			</section>
		<?php else: ?>
			<?php if ($ready): ?>
				<p class="cl-alert cl-alert-success" role="status"><?= $shiftCount === 1 ? 'The only cashier shift' : 'All ' . (int)$shiftCount . ' cashier shifts' ?> of <?= kioskEscape($dateLabel) ?> <?= $shiftCount === 1 ? 'is' : 'are' ?> closed. This Z-report is ready to print.</p>
			<?php elseif ($shiftCount === 0): ?>
				<p class="cl-alert cl-alert-info" role="status">No cashier shift was opened on <?= kioskEscape($dateLabel) ?>.</p>
			<?php else: ?>
				<p class="cl-alert cl-alert-warning" role="status"><?= (int)$closedCount ?> of <?= (int)$shiftCount ?> cashier shifts are closed. As the owner you can already see the figures; cashiers see this report once <?= $minShiftsPhrase ?> and none is still open.</p>
			<?php endif; ?>

			<?php $summary = $state['summary']; $grandTotal = $state['grandTotal']; ?>
			<div class="z-report">
				<div class="z-print-head">
					<h2>The Dessert Shop by Grace</h2>
					<p class="z-print-title">Kiosk Z-Report</p>
					<p>Business date: <?= kioskEscape($dateLabel) ?></p>
					<p><?= $reprint ? 'Reprinted' : 'Printed' ?>: <?= kioskEscape(date('M j, Y g:i A')) ?></p>
					<?php if ($reprint): ?><p>*** Reprint ***</p><?php endif; ?>
					<?php if (!$ready): ?><p><?= (int)$closedCount ?> of <?= (int)$shiftCount ?> shifts closed</p><?php endif; ?>
				</div>

				<section class="cl-card" aria-labelledby="z-shifts-heading">
					<div class="cl-card-header"><h2 class="cl-card-title" id="z-shifts-heading">Shift breakdown (<?= (int)$shiftCount ?> <?= $shiftCount === 1 ? 'shift' : 'shifts' ?>)</h2></div>
					<div class="z-shifts">
						<?php for ($slot = 0; $slot < $slotCount; $slot++): ?>
							<?php $report = $state['shifts'][$slot] ?? null; ?>
							<div class="z-shift">
								<?php if ($report === null): ?>
									<h3>Shift <?= $slot + 1 ?> <span class="cl-tag cl-tag-neutral">Not opened</span></h3>
									<p class="z-empty">No cashier has opened this shift.</p>
								<?php else: ?>
									<?php $shift = $report['shift']; $isClosed = $report['isClosed']; ?>
									<h3>Shift <?= $slot + 1 ?> <span class="cl-tag <?= $isClosed ? 'cl-tag-neutral' : 'cl-tag-success' ?>"><?= kioskEscape($shift['szm-Status']) ?></span></h3>
									<dl class="ks-figures">
										<?= zFigure('Cashier', (string)$shift['cashierName']) ?>
										<?= zFigure('Opened', zTime($shift['szm-OpenedTime'])) ?>
										<?= zFigure('Closed', zTime($shift['szm-ClosedTime'])) ?>
										<?= zFigure('Opening cash', kioskMoneyCents($report['openingCashCents'])) ?>
										<?= zFigure('Expected cash', kioskMoneyCents($report['expectedCashCents'])) ?>
										<?= zFigure('Counted cash', $isClosed ? kioskMoneyCents($report['countedCashCents']) : '—') ?>
										<?= zFigure('Variance', $isClosed ? kioskMoneyCents($report['varianceCents']) : '—', $isClosed && $report['varianceCents'] < 0 ? 'z-negative' : '') ?>
										<?= zFigure('Net sales', kioskMoneyCents($report['netSalesCents']), 'z-total') ?>
									</dl>
								<?php endif; ?>
							</div>
						<?php endfor; ?>
					</div>
				</section>

				<div class="cl-grid cl-grid-3">
					<section class="cl-card" aria-labelledby="z-sales-heading">
						<div class="cl-card-header"><h2 class="cl-card-title" id="z-sales-heading">Daily sales summary</h2></div>
						<dl class="ks-figures">
							<?= zFigure('Transactions', number_format($summary['transactionCount'])) ?>
							<?= zFigure('Gross sales', kioskMoneyCents($summary['grossSalesCents'])) ?>
							<?= zFigure('Less voids (' . number_format($summary['voidCount']) . ')', kioskMoneyCents(-$summary['voidAmountCents'])) ?>
							<?= zFigure('Net sales', kioskMoneyCents($summary['netSalesCents']), 'z-total') ?>
						</dl>
					</section>

					<section class="cl-card" aria-labelledby="z-drawer-heading">
						<div class="cl-card-header"><h2 class="cl-card-title" id="z-drawer-heading">Payment &amp; drawer summary</h2></div>
						<dl class="ks-figures">
							<?= zFigure('Cash sales', kioskMoneyCents($summary['cashSalesCents'])) ?>
							<?= zFigure('E-wallet / bank', kioskMoneyCents($summary['otherSalesCents'])) ?>
							<?= zFigure('Opening cash', kioskMoneyCents($summary['openingCashCents'])) ?>
							<?= zFigure('Expected cash', kioskMoneyCents($summary['expectedCashCents'])) ?>
							<?= zFigure('Counted cash', kioskMoneyCents($summary['countedCashCents'])) ?>
							<?= zFigure('Variance', kioskMoneyCents($summary['varianceCents']), $summary['varianceCents'] < 0 ? 'z-negative' : '') ?>
						</dl>
						<?php if ($hasOpenShift): ?><p class="z-note">Counted cash and variance cover closed shifts only.</p><?php endif; ?>
					</section>

					<section class="cl-card" aria-labelledby="z-grand-heading">
						<div class="cl-card-header"><h2 class="cl-card-title" id="z-grand-heading">Accumulated grand total</h2></div>
						<?php if ($grandTotal !== null): ?>
							<dl class="ks-figures">
								<?= zFigure('Previous grand total', kioskMoneyCents($grandTotal['previousCents'])) ?>
								<?= zFigure('Net sales of the day', kioskMoneyCents($grandTotal['dayCents'])) ?>
								<?= zFigure('New grand total', kioskMoneyCents($grandTotal['newCents']), 'z-total') ?>
							</dl>
							<p class="z-note">Saved <?= kioskEscape(zTime($grandTotal['generated'])) ?><?= $hasOpenShift ? '; covers closed shifts only.' : '.' ?></p>
						<?php else: ?>
							<p class="z-empty">No shift of this date is closed yet. The grand total is saved when a shift closes.</p>
						<?php endif; ?>
					</section>
				</div>

				<div class="z-print-foot">
					<p>*** End of Z-Report ***</p>
				</div>
			</div>
		<?php endif; ?>
	</main>
	<?php if ($canPrint): ?>
	<script>
		document.getElementById('z-print-button').addEventListener('click', () => window.print());
		<?php if ($reprint): ?>
		// Opened from Records › Shifts to reprint: go straight to the print dialog.
		window.addEventListener('load', () => window.print());
		<?php endif; ?>
	</script>
	<?php endif; ?>
</body>
</html>
