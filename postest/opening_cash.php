<?php
require_once __DIR__ . '/pos_shift_helpers.php';
posRequireLogin();

if (posIsOwner()) {
	header('Location: /cl-test/postest/counter.php');
	exit;
}
if (posIsManager()) {
	http_response_code(403);
	exit('Retail Managers do not open cashier shifts.');
}

$userId = (int)$_SESSION['pos_user_id'];
$existingShift = posFindOpenShift($userId);
if ($existingShift) {
	$_SESSION['pos_shift_id'] = (int)$existingShift['sxm-shiftId'];
	header('Location: /cl-test/postest/counter.php');
	exit;
}

$error = '';
$businessDate = '';
$shiftCount = 0;
$nextShiftNumber = 1;
$dayClosed = false;   // today's Z-report is generated: the business day is finished
$csrfToken = posCsrfToken();

try {
	$dateResult = $conn->query('SELECT CURDATE() AS `businessDate`');
	$dateRow = $dateResult->fetch_assoc();
	if (!$dateRow || !isset($dateRow['businessDate'])) {
		throw new RuntimeException('The database did not return its current business date.');
	}
	$businessDate = (string)$dateRow['businessDate'];
	$zReportExists = static function (mysqli $conn, string $businessDate): bool {
		$statement = $conn->prepare('SELECT 1 FROM `m17-day_zmaster` WHERE `dzm-BusinessDate` = ? LIMIT 1');
		$statement->bind_param('s', $businessDate);
		$statement->execute();
		$exists = $statement->get_result()->num_rows > 0;
		$statement->close();
		return $exists;
	};

	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
		$submittedToken = $_POST['csrf_token'] ?? '';
		$openingCashCents = posMoneyInputToCents($_POST['cash_opening'] ?? null);
		if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
			http_response_code(400);
			$error = 'This form expired. Reload the page and try again.';
		} elseif ($openingCashCents === null) {
			$error = 'Enter a valid opening cash amount.';
		} else {
			$lockName = 'pos-shift-' . $businessDate;
			$lockQuery = $conn->prepare('SELECT GET_LOCK(?, 5) AS `lockAcquired`');
			$lockQuery->bind_param('s', $lockName);
			$lockQuery->execute();
			$lockAcquired = (int)$lockQuery->get_result()->fetch_assoc()['lockAcquired'] === 1;
			$lockQuery->close();
			if (!$lockAcquired) {
				throw new RuntimeException('Another shift is being opened. Wait a moment and try again.');
			}

			$transactionStarted = false;
			try {
				$conn->begin_transaction();
				$transactionStarted = true;
				$existingShift = posFindOpenShift($userId);
				if ($existingShift) {
					$conn->commit();
					$transactionStarted = false;
					$_SESSION['pos_shift_id'] = (int)$existingShift['sxm-shiftId'];
					header('Location: /cl-test/postest/counter.php');
					exit;
				}

				$countQuery = $conn->prepare(
					'SELECT COUNT(*) AS `shiftCount`
					 FROM `m16_shift_xmaster`
					 WHERE `sxm-businessDate` = ?'
				);
				$countQuery->bind_param('s', $businessDate);
				$countQuery->execute();
				$shiftCount = (int)$countQuery->get_result()->fetch_assoc()['shiftCount'];
				$countQuery->close();
				if ($shiftCount >= POS_MAX_SHIFTS) {
					$conn->rollback();
					$transactionStarted = false;
					$error = 'All ' . POS_MAX_SHIFTS . ' cashier shifts for today are already recorded.';
				} elseif ($zReportExists($conn, $businessDate)) {
					$conn->rollback();
					$transactionStarted = false;
					$error = "Today's Z-report has already been generated, so no new shift can be opened today.";
				} else {
					$openingCash = posCentsToDecimal($openingCashCents);
					$insert = $conn->prepare(
						'INSERT INTO `m16_shift_xmaster`
						 (`ua-userID`, `sxm-businessDate`, `sxm-cashOpening`,
						  `sxm-cashExpected`, `sxm-openedTime`, `sxm-status`)
						 VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, \'Open\')'
					);
					$insert->bind_param('isss', $userId, $businessDate, $openingCash, $openingCash);
					$insert->execute();
					$shiftId = (int)$conn->insert_id;
					$insert->close();
					$conn->commit();
					$transactionStarted = false;
					$_SESSION['pos_shift_id'] = $shiftId;
					header('Location: /cl-test/postest/counter.php');
					exit;
				}
			} finally {
				if ($transactionStarted) {
					$conn->rollback();
				}
				$releaseLock = $conn->prepare('SELECT RELEASE_LOCK(?)');
				$releaseLock->bind_param('s', $lockName);
				$releaseLock->execute();
				$releaseLock->close();
			}
		}
	}

	$countQuery = $conn->prepare(
		'SELECT COUNT(*) AS `shiftCount`
		 FROM `m16_shift_xmaster`
		 WHERE `sxm-businessDate` = ?'
	);
	$countQuery->bind_param('s', $businessDate);
	$countQuery->execute();
	$shiftCount = (int)$countQuery->get_result()->fetch_assoc()['shiftCount'];
	$countQuery->close();
	$nextShiftNumber = $shiftCount + 1;
	$dayClosed = $zReportExists($conn, $businessDate);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('POS opening shift failed: ' . $exception->getMessage());
	http_response_code(500);
	$error = $exception instanceof RuntimeException
		? $exception->getMessage()
		: 'The shift could not be opened. Check the PHP error log for database details.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Opening Cash · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.shift-facts { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin: 0 0 20px; }
		.cash-input { font-size: 1.35rem; font-weight: 700; text-align: center; font-variant-numeric: tabular-nums; min-height: 54px; }
		.shift-links { display: grid; gap: 8px; margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--cl-border); }
		.shift-links form { margin: 0; }
	</style>
</head>
<body>
	<main class="cl-auth">
		<section class="cl-auth-card" id="opening-cash-dialog" aria-labelledby="opening-cash-heading">
			<img class="cl-auth-logo" src="<?= clStaffLogo('pos') ?>" alt="CakeLab Point of Sale">
			<h1 class="cl-auth-title" id="opening-cash-heading">Opening Cash</h1>
			<p class="cl-auth-subtitle">Welcome, <?= posEscape($_SESSION['pos_user_name'] ?? '') ?>. Enter the cash in the drawer to open today's shift.</p>
			<p class="shift-facts">
				<?php if ($shiftCount < POS_MAX_SHIFTS && !$dayClosed): ?>
					<span class="cl-tag cl-tag-accent">Shift #<?= (int)$nextShiftNumber ?> of up to <?= POS_MAX_SHIFTS ?></span>
				<?php endif; ?>
				<span class="cl-tag cl-tag-neutral cl-tag-plain">Business date <?= posEscape($businessDate) ?></span>
			</p>
			<?php if ($error !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= posEscape($error) ?></p><?php endif; ?>
			<?php if ($dayClosed): ?>
				<p class="cl-alert cl-alert-warning">Today's Z-report has already been generated, so the business day is closed. Contact the Owner if a shift needs assistance.</p>
			<?php elseif ($shiftCount < POS_MAX_SHIFTS): ?>
				<form method="post">
					<input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
					<div class="cl-field">
						<label for="cash-opening">Cash opening amount</label>
						<input class="cash-input" id="cash-opening" name="cash_opening" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" placeholder="0.00" required autofocus>
					</div>
					<button class="cl-btn cl-btn-primary cl-btn-lg cl-btn-block" type="submit">Open Shift</button>
				</form>
			<?php else: ?>
				<p class="cl-alert cl-alert-warning">Only <?= POS_MAX_SHIFTS ?> cashier shifts are allowed per business date. Contact the Owner if a shift needs assistance.</p>
			<?php endif; ?>
			<div class="shift-links">
				<a class="cl-btn cl-btn-secondary cl-btn-block" href="pxreport.php?range=today"><?= clIcon('receipt') ?>View today's X-reports</a>
				<form method="post" action="pos_logout.php">
					<input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
					<input type="hidden" name="action" value="logout">
					<button class="cl-btn cl-btn-ghost cl-btn-block logout" type="submit"><?= clIcon('logout') ?>Log Out</button>
				</form>
			</div>
		</section>
	</main>
</body>
</html>