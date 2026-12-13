<?php
require_once __DIR__ . '/pos_shift_helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
	http_response_code(405);
	exit('Use POST to log out.');
}

$action = $_POST['action'] ?? '';
if ($action === 'finish_logout') {
	$submittedToken = $_POST['token'] ?? '';
	if (!is_string($submittedToken) || !hash_equals($_SESSION['pos_print_token'] ?? '', $submittedToken)) {
		http_response_code(403);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['message' => 'The print session has expired.']);
		exit;
	}
	$_SESSION = [];
	session_regenerate_id(true);
	session_destroy();
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['message' => 'Logged out.']);
	exit;
}

// The end-shift dialog posts with fetch (ajax=1) so a wrong manager password can be
// corrected in place; it gets JSON back instead of a plain-text page.
$wantsJson = ($_POST['ajax'] ?? '') === '1';

function posLogoutFail(int $status, string $message): void
{
	global $wantsJson;
	http_response_code($status);
	if ($wantsJson) {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['message' => $message]);
		exit;
	}
	exit(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
}

posRequireLogin($wantsJson);
$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken)
	|| !hash_equals($_SESSION['pos_csrf_token'] ?? '', $submittedToken)) {
	posLogoutFail(400, 'This form expired. Reload and try again.');
}

if ($action === 'end_shift') {
	if (!posIsCashier()) {
		posLogoutFail(403, 'Only a Retail Cashier can close a cashier shift.');
	}
	$countedCashCents = posMoneyInputToCents($_POST['cash_counted'] ?? null);
	if ($countedCashCents === null) {
		posLogoutFail(400, 'Enter a valid actual cash count before closing the shift.');
	}
	// A Retail Manager confirms the close in person. This is a check only: nothing about
	// the manager is stored with the shift.
	if (!posVerifyManagerCredentials($_POST['manager_username'] ?? null, $_POST['manager_password'] ?? null)) {
		posLogoutFail(403, 'Valid active Retail Manager credentials are required to end a shift.');
	}

	$shiftId = posRequireActiveShift($wantsJson);
	$transactionStarted = false;
	try {
		$conn->begin_transaction();
		$transactionStarted = true;
		$shiftLock = $conn->prepare(
			'SELECT `sxm-shiftId`
			 FROM `m16_shift_xmaster`
			 WHERE `sxm-shiftId` = ? AND `ua-userID` = ?
			   AND LOWER(`sxm-status`) = \'open\'
			 FOR UPDATE'
		);
		$userId = (int)$_SESSION['pos_user_id'];
		$shiftLock->bind_param('ii', $shiftId, $userId);
		$shiftLock->execute();
		$shift = $shiftLock->get_result()->fetch_assoc();
		$shiftLock->close();
		if (!$shift) {
			throw new RuntimeException('This shift is already closed or no longer belongs to your account.');
		}

		$report = posGetShiftReport($shiftId);
		$expectedCashCents = $report['expectedCashCents'];
		$varianceCents = $countedCashCents - $expectedCashCents;
		$expectedCash = posCentsToDecimal($expectedCashCents);
		$countedCash = posCentsToDecimal($countedCashCents);
		$variance = posCentsToDecimal($varianceCents);
		$update = $conn->prepare(
			'UPDATE `m16_shift_xmaster`
			 SET `sxm-cashExpected` = ?, `sxm-cashCounted` = ?,
			     `sxm-cashVariance` = ?, `sxm-closedTime` = CURRENT_TIMESTAMP,
			     `sxm-status` = \'Closed\'
			 WHERE `sxm-shiftId` = ? AND LOWER(`sxm-status`) = \'open\''
		);
		$update->bind_param('sssi', $expectedCash, $countedCash, $variance, $shiftId);
		$update->execute();
		if ($update->affected_rows !== 1) {
			$update->close();
			throw new RuntimeException('The shift could not be closed.');
		}
		$update->close();
		$conn->commit();
		$transactionStarted = false;
	} catch (mysqli_sql_exception | RuntimeException $exception) {
		if ($transactionStarted) {
			$conn->rollback();
		}
		error_log('POS shift close failed: ' . $exception->getMessage());
		posLogoutFail(500, 'The shift could not be closed. ' . $exception->getMessage());
	}

	$printToken = bin2hex(random_bytes(32));
	$printedBy = (string)($_SESSION['pos_user_name'] ?? '');
	unset(
		$_SESSION['pos_user_id'],
		$_SESSION['pos_user_name'],
		$_SESSION['pos_user_username'],
		$_SESSION['pos_user_role'],
		$_SESSION['pos_csrf_token'],
		$_SESSION['pos_shift_id'],
		$_SESSION['invtest_user_id'],
		$_SESSION['invtest_user_name'],
		$_SESSION['invtest_user_role'],
		$_SESSION['invtest_after_login'],
		$_SESSION['invtest_csrf_token']
	);
	$_SESSION['pos_print_shift_id'] = $shiftId;
	$_SESSION['pos_print_token'] = $printToken;
	$_SESSION['pos_print_by_name'] = $printedBy;
	session_regenerate_id(true);
	$receiptUrl = '/cl-test/postest/xreceipt.php?shiftId=' . $shiftId
		. '&autoPrint=1&logout=1&token=' . rawurlencode($printToken);
	if ($wantsJson) {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['redirect' => $receiptUrl]);
		exit;
	}
	header('Location: ' . $receiptUrl);
	exit;
}

if ($action !== 'logout') {
	http_response_code(400);
	exit('Choose a valid logout action.');
}

if (posIsCashier() && posFindOpenShift((int)$_SESSION['pos_user_id']) !== null) {
	http_response_code(409);
	exit('Close your shift and enter the actual cash count before logging out.');
}

$_SESSION = [];
session_regenerate_id(true);
session_destroy();
header('Location: /cl-test/postest/plogin.php');
exit;
