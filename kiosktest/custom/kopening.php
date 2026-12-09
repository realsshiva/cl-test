<?php
// Opening Cash: a Bakeshop Cashier opens a shift (m17.2-shift_zmaster) right after signing in.
// Up to KIOSK_MAX_SHIFTS cashier shifts are allowed per business date; the owner never opens one.
require_once __DIR__ . '/../kiosk_auth.php';
kioskRequireLogin();

if (kioskIsOwner()) {
	header('Location: ' . KIOSK_BASE . '/custom/kmaster.php');
	exit;
}

$userId = kioskUserId();
if (kioskFindOpenShift($userId)) {
	header('Location: ' . KIOSK_BASE . '/posk/kcounter.php');
	exit;
}

$error = '';
$businessDate = '';
$shiftCount = 0;
$csrfToken = kioskCsrfToken();

$countShifts = static function (mysqli $conn, string $businessDate): int {
	$statement = $conn->prepare(
		'SELECT COUNT(*) AS `shiftCount` FROM `m17.2-shift_zmaster` WHERE `szm-BusinessDate` = ?'
	);
	$statement->bind_param('s', $businessDate);
	$statement->execute();
	$count = (int)$statement->get_result()->fetch_assoc()['shiftCount'];
	$statement->close();
	return $count;
};

try {
	$businessDate = kioskBusinessDate();

	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
		$openingCashCents = kioskMoneyInputToCents($_POST['cash_opening'] ?? null);
		if (!kioskCsrfIsValid($_POST['csrf_token'] ?? null)) {
			http_response_code(400);
			$error = 'This form expired. Reload the page and try again.';
		} elseif ($openingCashCents === null) {
			$error = 'Enter a valid opening cash amount.';
		} else {
			// One shift is opened at a time, so two cashiers cannot both take the last slot.
			$lockName = 'kiosk-shift-' . $businessDate;
			$lockQuery = $conn->prepare('SELECT GET_LOCK(?, 5) AS `lockAcquired`');
			$lockQuery->bind_param('s', $lockName);
			$lockQuery->execute();
			$lockAcquired = (int)$lockQuery->get_result()->fetch_assoc()['lockAcquired'] === 1;
			$lockQuery->close();
			if (!$lockAcquired) {
				throw new RuntimeException('Another shift is being opened. Wait a moment and try again.');
			}

			try {
				if (kioskFindOpenShift($userId)) {
					header('Location: ' . KIOSK_BASE . '/posk/kcounter.php');
					exit;
				}
				if ($countShifts($conn, $businessDate) >= KIOSK_MAX_SHIFTS) {
					$error = 'All ' . KIOSK_MAX_SHIFTS . ' cashier shifts for today are already recorded.';
				} else {
					$openingCash = kioskCentsToDecimal($openingCashCents);
					$insert = $conn->prepare(
						'INSERT INTO `m17.2-shift_zmaster`
						 (`ua-userID`, `szm-BusinessDate`, `szm-CashOpening`, `szm-CashExpected`,
						  `szm-OpenedTime`, `szm-Status`)
						 VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, \'Open\')'
					);
					$insert->bind_param('isss', $userId, $businessDate, $openingCash, $openingCash);
					$insert->execute();
					$_SESSION['kiosk_shift_id'] = (int)$conn->insert_id;
					$insert->close();
					header('Location: ' . KIOSK_BASE . '/posk/kcounter.php');
					exit;
				}
			} finally {
				$releaseLock = $conn->prepare('SELECT RELEASE_LOCK(?)');
				$releaseLock->bind_param('s', $lockName);
				$releaseLock->execute();
				$releaseLock->close();
			}
		}
	}

	$shiftCount = $countShifts($conn, $businessDate);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('Kiosk opening shift failed: ' . $exception->getMessage());
	http_response_code(500);
	$error = $exception instanceof mysqli_sql_exception
		? 'The shift could not be opened. Please try again.'
		: $exception->getMessage();
}
$nextShiftNumber = min(KIOSK_MAX_SHIFTS, $shiftCount + 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Opening Cash · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		.shift-facts { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin: 0 0 20px; }
		.cash-input { font-size: 1.35rem; font-weight: 700; text-align: center; font-variant-numeric: tabular-nums; min-height: 54px; }
		.shift-links { display: grid; gap: 8px; margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--cl-border); }
		.shift-links form { margin: 0; }
	</style>
</head>
<body>
	<main class="cl-auth">
		<section class="cl-auth-card" aria-labelledby="opening-cash-heading">
			<img class="cl-auth-logo" src="<?= clStaffLogo('kiosk') ?>" alt="CakeLab Kiosk">
			<h1 class="cl-auth-title" id="opening-cash-heading">Opening Cash</h1>
			<p class="cl-auth-subtitle">Welcome, <?= kioskEscape($_SESSION['kiosk_user_name'] ?? '') ?>. Enter the cash in the drawer to open today's shift.</p>
			<p class="shift-facts">
				<?php if ($shiftCount < KIOSK_MAX_SHIFTS): ?>
					<span class="cl-tag cl-tag-accent">Shift #<?= (int)$nextShiftNumber ?> of up to <?= KIOSK_MAX_SHIFTS ?></span>
				<?php endif; ?>
				<span class="cl-tag cl-tag-neutral cl-tag-plain">Business date <?= kioskEscape($businessDate) ?></span>
			</p>
			<?php if ($error !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($error) ?></p><?php endif; ?>
			<?php if ($shiftCount < KIOSK_MAX_SHIFTS): ?>
				<form method="post">
					<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
					<div class="cl-field">
						<label for="cash-opening">Cash opening amount</label>
						<input class="cash-input" id="cash-opening" name="cash_opening" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" placeholder="0.00" required autofocus>
					</div>
					<button class="cl-btn cl-btn-primary cl-btn-lg cl-btn-block" type="submit">Open Shift</button>
				</form>
			<?php else: ?>
				<p class="cl-alert cl-alert-warning">All <?= KIOSK_MAX_SHIFTS ?> cashier shifts for today are already recorded, so a new shift cannot be opened. Today's Z-report is available once they are all closed.</p>
			<?php endif; ?>
			<div class="shift-links">
				<a class="cl-btn cl-btn-secondary cl-btn-block" href="zmaster.php"><?= clIcon('receipt') ?>View today's Z-report</a>
				<form method="post" action="klogout.php">
					<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
					<input type="hidden" name="action" value="logout">
					<button class="cl-btn cl-btn-ghost cl-btn-block" type="submit"><?= clIcon('logout') ?>Log Out</button>
				</form>
			</div>
		</section>
	</main>
</body>
</html>
