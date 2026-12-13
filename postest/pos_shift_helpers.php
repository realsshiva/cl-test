<?php
require_once __DIR__ . '/pos_auth.php';

const POS_MAX_SHIFTS = 4;          // cashier shifts per business date
const POS_MIN_SHIFTS_FOR_Z = 1;    // closed shifts needed before the day's Z-report can be printed

// "at least 1 cashier shift is closed" / "at least 2 cashier shifts are closed", for messages.
function posMinShiftsForZPhrase(): string
{
	return 'at least ' . POS_MIN_SHIFTS_FOR_Z
		. (POS_MIN_SHIFTS_FOR_Z === 1 ? ' cashier shift is closed' : ' cashier shifts are closed');
}

function posFindOpenShift(int $userId): ?array
{
	global $conn;
	$statement = $conn->prepare(
		'SELECT `sxm-shiftId`, `sxm-businessDate`, `sxm-cashOpening`,
		        `sxm-cashExpected`, `sxm-openedTime`, `sxm-status`
		 FROM `m16_shift_xmaster`
		 WHERE `ua-userID` = ? AND LOWER(`sxm-status`) = \'open\'
		 ORDER BY `sxm-openedTime` DESC, `sxm-shiftId` DESC
		 LIMIT 1'
	);
	$statement->bind_param('i', $userId);
	$statement->execute();
	$shift = $statement->get_result()->fetch_assoc();
	$statement->close();
	return $shift ?: null;
}

function posRequireActiveShift(bool $jsonResponse = false): int
{
	if (posIsOwner() || posIsManager()) {
		$message = posIsOwner()
			? 'The Owner account cannot make POS transactions.'
			: 'Retail Managers do not have cashier shifts or checkout access.';
		if ($jsonResponse) {
			http_response_code(403);
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['message' => $message]);
			exit;
		}
		http_response_code(403);
		exit($message);
	}

	$userId = (int)($_SESSION['pos_user_id'] ?? 0);
	$sessionShiftId = filter_var($_SESSION['pos_shift_id'] ?? '', FILTER_VALIDATE_INT);
	global $conn;
	$shift = null;
	if ($sessionShiftId !== false && $sessionShiftId > 0) {
		$statement = $conn->prepare(
			'SELECT `sxm-shiftId`
			 FROM `m16_shift_xmaster`
			 WHERE `sxm-shiftId` = ? AND `ua-userID` = ?
			   AND LOWER(`sxm-status`) = \'open\'
			 LIMIT 1'
		);
		$statement->bind_param('ii', $sessionShiftId, $userId);
		$statement->execute();
		$shift = $statement->get_result()->fetch_assoc();
		$statement->close();
	}

	if (!$shift) {
		$shift = posFindOpenShift($userId);
	}

	if (!$shift) {
		unset($_SESSION['pos_shift_id']);
		if ($jsonResponse) {
			http_response_code(409);
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['message' => 'Open a cashier shift before completing this action.']);
			exit;
		}
		header('Location: /cl-test/postest/opening_cash.php');
		exit;
	}

	$shiftId = (int)$shift['sxm-shiftId'];
	$_SESSION['pos_shift_id'] = $shiftId;
	return $shiftId;
}

function posMoneyInputToCents($value): ?int
{
	if (!is_string($value) || !preg_match('/^\\d{1,8}(?:\\.\\d{1,2})?$/', trim($value))) {
		return null;
	}
	$parts = explode('.', trim($value), 2);
	$whole = (int)$parts[0];
	$fraction = isset($parts[1]) ? (int)str_pad($parts[1], 2, '0') : 0;
	return $whole * 100 + $fraction;
}

function posCentsToDecimal(int $cents): string
{
	$sign = $cents < 0 ? '-' : '';
	$cents = abs($cents);
	return $sign . intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

function posAmountToCents($amount): int
{
	return (int)round((float)$amount * 100, 0, PHP_ROUND_HALF_UP);
}

function posGetShiftReport(int $shiftId): array
{
	global $conn;
	$shiftQuery = $conn->prepare(
		'SELECT s.`sxm-shiftId`, s.`ua-userID`, s.`dzm-zReportID`,
		        s.`sxm-businessDate`, s.`sxm-cashOpening`, s.`sxm-cashExpected`,
		        s.`sxm-cashCounted`, s.`sxm-cashVariance`, s.`sxm-openedTime`,
		        s.`sxm-closedTime`, s.`sxm-status`, u.`ua-fullName`,
		        (SELECT COUNT(*) FROM `m16_shift_xmaster` earlier
		         WHERE earlier.`sxm-businessDate` = s.`sxm-businessDate`
		           AND earlier.`sxm-shiftId` <= s.`sxm-shiftId`) AS `sxm-shiftNumber`
		 FROM `m16_shift_xmaster` s
		 JOIN `m15-user_account` u ON u.`ua-userID` = s.`ua-userID`
		 WHERE s.`sxm-shiftId` = ? LIMIT 1'
	);
	$shiftQuery->bind_param('i', $shiftId);
	$shiftQuery->execute();
	$shift = $shiftQuery->get_result()->fetch_assoc();
	$shiftQuery->close();
	if (!$shift) {
		throw new RuntimeException('The requested shift does not exist.');
	}

	$transactionQuery = $conn->prepare(
		'SELECT COUNT(*) AS `transactionCount`,
		        COALESCE(SUM(t.`tm-GrossPrice`), 0) AS `grossSales`,
		        COALESCE(SUM(t.`tm-ScDiscount`), 0) AS `scDiscounts`,
		        COALESCE(SUM(t.`tm-AmountDue`), 0) AS `amountDue`,
		        COALESCE(SUM(CASE WHEN t.`tm-PaymentMode` = \'Cash\'
		                          THEN t.`tm-AmountDue` ELSE 0 END), 0) AS `cashSales`,
		        COALESCE(SUM(CASE WHEN t.`tm-PaymentMode` IN (\'E-Wallet\', \'Bank\')
		                          THEN t.`tm-AmountDue` ELSE 0 END), 0) AS `otherSales`
		 FROM `m11.1-transaction_master2` t
		 WHERE t.`sxm-shiftId` = ?
		   AND t.`tm-Status` IN (\'Completed\', \'Voided Order\')'
	);
	$transactionQuery->bind_param('i', $shiftId);
	$transactionQuery->execute();
	$totals = $transactionQuery->get_result()->fetch_assoc();
	$transactionQuery->close();

	$voidQuery = $conn->prepare(
		'SELECT COUNT(vm.`vm-Id`) AS `voidCount`,
		        COALESCE(SUM(vm.`vm-LineTotal`), 0) AS `voidAmount`,
		        COALESCE(SUM(CASE WHEN t.`tm-PaymentMode` = \'Cash\'
		                          THEN vm.`vm-LineTotal` ELSE 0 END), 0) AS `cashVoidAmount`
		 FROM `m12-void_master` vm
		 JOIN `m11.2-order_items2` oi ON oi.`oi-OrderId` = vm.`tm-ItemId`
		 JOIN `m11.1-transaction_master2` t
		   ON t.`tm-TransactionId` = oi.`tm-TransactionId`
		 WHERE t.`sxm-shiftId` = ? AND vm.`vm-VoidType` = \'Post-Checkout\''
	);
	$voidQuery->bind_param('i', $shiftId);
	$voidQuery->execute();
	$voids = $voidQuery->get_result()->fetch_assoc();
	$voidQuery->close();

	$openingCashCents = posAmountToCents($shift['sxm-cashOpening']);
	$cashSalesCents = posAmountToCents($totals['cashSales']);
	$cashVoidCents = posAmountToCents($voids['cashVoidAmount']);
	$expectedCashCents = $openingCashCents + $cashSalesCents - $cashVoidCents;
	$countedCashCents = posAmountToCents($shift['sxm-cashCounted']);
	$varianceCents = $countedCashCents - $expectedCashCents;

	return [
		'shift' => $shift,
		'transactionCount' => (int)$totals['transactionCount'],
		'grossSalesCents' => posAmountToCents($totals['grossSales']),
		'scDiscountCents' => posAmountToCents($totals['scDiscounts']),
		'amountDueCents' => posAmountToCents($totals['amountDue']),
		'cashSalesCents' => $cashSalesCents,
		'otherSalesCents' => posAmountToCents($totals['otherSales']),
		'voidCount' => (int)$voids['voidCount'],
		'voidAmountCents' => posAmountToCents($voids['voidAmount']),
		'cashVoidCents' => $cashVoidCents,
		'netSalesCents' => posAmountToCents($totals['amountDue']) - posAmountToCents($voids['voidAmount']),
		'openingCashCents' => $openingCashCents,
		'expectedCashCents' => $expectedCashCents,
		'countedCashCents' => $countedCashCents,
		'varianceCents' => $varianceCents,
	];
}
