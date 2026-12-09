<?php
// Kiosk counter log-out. A cashier with an open shift closes it with the counted cash
// (action=end_shift); there is no X-report to print. Everyone else just logs out.
require_once __DIR__ . '/../kiosk_auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
	http_response_code(405);
	exit('Use POST to log out.');
}

kioskRequireLogin();
if (!kioskCsrfIsValid($_POST['csrf_token'] ?? null)) {
	http_response_code(400);
	exit('This form expired. Reload and try again.');
}

$action = $_POST['action'] ?? '';
$message = 'logged_out';

if ($action === 'end_shift') {
	if (!kioskIsCashier()) {
		http_response_code(403);
		exit('Only a Bakeshop Cashier can close a cashier shift.');
	}
	$countedCashCents = kioskMoneyInputToCents($_POST['cash_counted'] ?? null);
	if ($countedCashCents === null) {
		http_response_code(400);
		exit('Enter a valid actual cash count before closing the shift.');
	}
	$shiftId = kioskOpenShiftId();
	if ($shiftId !== null) {
		try {
			kioskCloseShift($shiftId, kioskUserId(), $countedCashCents);
		} catch (mysqli_sql_exception | RuntimeException $exception) {
			error_log('Kiosk shift close failed: ' . $exception->getMessage());
			http_response_code(500);
			exit('The shift could not be closed. ' . kioskEscape(
				$exception instanceof mysqli_sql_exception ? 'Please try again.' : $exception->getMessage()
			));
		}
		$message = 'shift_closed';
	}
} elseif ($action === 'logout') {
	if (kioskIsCashier() && kioskOpenShiftId() !== null) {
		http_response_code(409);
		exit('Close your shift and enter the actual cash count before logging out.');
	}
} else {
	http_response_code(400);
	exit('Choose a valid logout action.');
}

// Ends the staff session. The customer's kiosk cart, if this browser has one, is cleared too.
$_SESSION = [];
session_regenerate_id(true);
session_destroy();
header('Location: ' . KIOSK_BASE . '/custom/login.php?message=' . $message);
exit;
