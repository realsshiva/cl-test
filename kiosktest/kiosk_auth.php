<?php
// kiosk_auth.php - sign-in, cashier shifts and shared helpers for the kiosk STAFF pages
// (counter, order pending, supply, records, Z-report, setup). The customer-facing kiosk
// pages (landing, 4cards, standard/, custom/custom.php ..., cart, ticket) do not use it.
//
// Two roles may sign in: the owner and the Bakeshop Cashier. A cashier works inside a shift
// (m17.2-shift_zmaster): opening cash at sign-in, counted cash at log-out. There is no
// X-report here; the day's closed shifts (at least KIOSK_MIN_SHIFTS_FOR_Z) make its Z-report.

if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}

require_once __DIR__ . '/../invtest/db.php';
require_once __DIR__ . '/custom/coptions.php';   // how a custom cake's saved design is read

const KIOSK_ROLE_OWNER = 'owner';
const KIOSK_ROLE_CASHIER = 'Bakeshop Cashier';
const KIOSK_CHANNEL = 'POS-Kiosk';      // m8-dispatch_log.dl-Channel of kiosk dispatches
const KIOSK_SYSTEM_ID = 5;              // m18.2-branch_system: PoS-Kiosk
const KIOSK_MAX_SHIFTS = 4;             // cashier shifts per business date
const KIOSK_MIN_SHIFTS_FOR_Z = 1;       // closed shifts needed before the day's Z-report can be printed
const KIOSK_BASE = '/cl-test/kiosktest';

function kioskEscape($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function kioskIsOwner(): bool
{
	return ($_SESSION['kiosk_user_role'] ?? '') === KIOSK_ROLE_OWNER;
}

function kioskIsCashier(): bool
{
	return ($_SESSION['kiosk_user_role'] ?? '') === KIOSK_ROLE_CASHIER;
}

function kioskUserId(): int
{
	return (int)($_SESSION['kiosk_user_id'] ?? 0);
}

// Every staff page calls this first. Sends the visitor to the sign-in page unless an active
// owner or Bakeshop Cashier account is signed in.
function kioskRequireLogin(bool $jsonResponse = false): void
{
	static $verified = false;
	if ($verified) {
		return;
	}

	global $conn;

	// An owner already signed in to Inventory, Sales or the POS opens the kiosk without
	// signing in again (the header's system switcher relies on this).
	if (!isset($_SESSION['kiosk_user_id'])) {
		$ownerId = false;
		if (($_SESSION['invtest_user_role'] ?? '') === KIOSK_ROLE_OWNER) {
			$ownerId = filter_var($_SESSION['invtest_user_id'] ?? '', FILTER_VALIDATE_INT);
		} elseif (($_SESSION['pos_user_role'] ?? '') === KIOSK_ROLE_OWNER) {
			$ownerId = filter_var($_SESSION['pos_user_id'] ?? '', FILTER_VALIDATE_INT);
		}
		if ($ownerId !== false && $ownerId > 0) {
			$_SESSION['kiosk_user_id'] = $ownerId;
			$_SESSION['kiosk_user_role'] = KIOSK_ROLE_OWNER;
		}
	}

	$userId = filter_var($_SESSION['kiosk_user_id'] ?? '', FILTER_VALIDATE_INT);
	$role = $_SESSION['kiosk_user_role'] ?? '';
	if ($userId === false || $userId < 1
		|| !in_array($role, [KIOSK_ROLE_OWNER, KIOSK_ROLE_CASHIER], true)) {
		kioskRejectLogin($jsonResponse);
	}

	$statement = $conn->prepare(
		'SELECT `ua-fullName`, `ua-username`, `ua-userRole`, `ua-is_active`
		 FROM `m15-user_account`
		 WHERE `ua-userID` = ? LIMIT 1'
	);
	$statement->bind_param('i', $userId);
	$statement->execute();
	$account = $statement->get_result()->fetch_assoc();
	$statement->close();

	if (!$account
		|| (int)$account['ua-is_active'] !== 1
		|| $account['ua-userRole'] !== $role) {
		kioskRejectLogin($jsonResponse);
	}

	$_SESSION['kiosk_user_name'] = (string)$account['ua-fullName'];
	$_SESSION['kiosk_user_username'] = (string)$account['ua-username'];
	$verified = true;
}

function kioskRejectLogin(bool $jsonResponse): void
{
	unset(
		$_SESSION['kiosk_user_id'],
		$_SESSION['kiosk_user_name'],
		$_SESSION['kiosk_user_username'],
		$_SESSION['kiosk_user_role'],
		$_SESSION['kiosk_staff_csrf'],
		$_SESSION['kiosk_shift_id']
	);
	if ($jsonResponse) {
		http_response_code(401);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['message' => 'Sign in to the kiosk counter to continue.']);
		exit;
	}
	header('Location: ' . KIOSK_BASE . '/custom/login.php');
	exit;
}

function kioskRequireOwner(): void
{
	kioskRequireLogin();
	if (!kioskIsOwner()) {
		http_response_code(403);
		exit('This page is available to the owner only.');
	}
}

function kioskStartSession(array $account): void
{
	session_regenerate_id(true);
	$userId = (int)$account['ua-userID'];
	$fullName = (string)$account['ua-fullName'];
	$role = (string)$account['ua-userRole'];

	unset($_SESSION['kiosk_shift_id']);
	$_SESSION['kiosk_user_id'] = $userId;
	$_SESSION['kiosk_user_name'] = $fullName;
	$_SESSION['kiosk_user_username'] = (string)($account['ua-username'] ?? '');
	$_SESSION['kiosk_user_role'] = $role;
	$_SESSION['kiosk_staff_csrf'] = bin2hex(random_bytes(32));

	if ($role === KIOSK_ROLE_OWNER) {
		// Same as the POS sign-in: the owner's session also opens Inventory and Sales.
		$_SESSION['invtest_user_id'] = $userId;
		$_SESSION['invtest_user_name'] = $fullName;
		$_SESSION['invtest_user_role'] = 'owner';
		unset($_SESSION['invtest_after_login']);
	} else {
		// A cashier must not inherit someone else's session in the other systems.
		unset(
			$_SESSION['invtest_user_id'], $_SESSION['invtest_user_name'], $_SESSION['invtest_user_role'],
			$_SESSION['invtest_after_login'], $_SESSION['invtest_csrf_token'],
			$_SESSION['pos_user_id'], $_SESSION['pos_user_name'], $_SESSION['pos_user_username'],
			$_SESSION['pos_user_role'], $_SESSION['pos_csrf_token'], $_SESSION['pos_shift_id']
		);
	}
}

// Where a signed-in account lands: the owner on Order Pending, a cashier on the counter
// (through Opening Cash when no shift is open yet).
function kioskHomeUrl(): string
{
	if (kioskIsOwner()) {
		return KIOSK_BASE . '/custom/kmaster.php';
	}
	return kioskFindOpenShift(kioskUserId())
		? KIOSK_BASE . '/posk/kcounter.php'
		: KIOSK_BASE . '/custom/kopening.php';
}

function kioskCsrfToken(): string
{
	if (empty($_SESSION['kiosk_staff_csrf'])) {
		$_SESSION['kiosk_staff_csrf'] = bin2hex(random_bytes(32));
	}
	return $_SESSION['kiosk_staff_csrf'];
}

function kioskCsrfIsValid($submitted): bool
{
	return is_string($submitted) && hash_equals(kioskCsrfToken(), $submitted);
}

// ---------------------------------------------------------------------------
// Money
// ---------------------------------------------------------------------------

function kioskMoneyInputToCents($value): ?int
{
	if (!is_string($value) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', trim($value))) {
		return null;
	}
	$parts = explode('.', trim($value), 2);
	$fraction = isset($parts[1]) ? (int)str_pad($parts[1], 2, '0') : 0;
	return (int)$parts[0] * 100 + $fraction;
}

function kioskCentsToDecimal(int $cents): string
{
	$sign = $cents < 0 ? '-' : '';
	$cents = abs($cents);
	return $sign . intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

function kioskAmountToCents($amount): int
{
	return (int)round((float)$amount * 100, 0, PHP_ROUND_HALF_UP);
}

function kioskMoney($amount): string
{
	$amount = (float)$amount;
	return ($amount < 0 ? '-' : '') . '₱' . number_format(abs($amount), 2);
}

function kioskMoneyCents(int $cents): string
{
	return ($cents < 0 ? '-' : '') . '₱' . number_format(abs($cents) / 100, 2);
}

// ---------------------------------------------------------------------------
// Shifts (m17.2-shift_zmaster)
// ---------------------------------------------------------------------------

function kioskBusinessDate(): string
{
	global $conn;
	$row = $conn->query('SELECT CURDATE() AS `today`')->fetch_assoc();
	return (string)$row['today'];
}

function kioskFindOpenShift(int $userId): ?array
{
	global $conn;
	$statement = $conn->prepare(
		'SELECT `szm-zreportId`, `szm-BusinessDate`, `szm-CashOpening`, `szm-OpenedTime`
		 FROM `m17.2-shift_zmaster`
		 WHERE `ua-userID` = ? AND `szm-Status` = \'Open\'
		 ORDER BY `szm-zreportId` DESC
		 LIMIT 1'
	);
	$statement->bind_param('i', $userId);
	$statement->execute();
	$shift = $statement->get_result()->fetch_assoc();
	$statement->close();
	return $shift ?: null;
}

// The signed-in cashier's open shift, or null (always null for the owner).
function kioskOpenShiftId(): ?int
{
	if (!kioskIsCashier()) {
		return null;
	}
	$shift = kioskFindOpenShift(kioskUserId());
	if (!$shift) {
		unset($_SESSION['kiosk_shift_id']);
		return null;
	}
	$_SESSION['kiosk_shift_id'] = (int)$shift['szm-zreportId'];
	return (int)$shift['szm-zreportId'];
}

// Working pages call this instead of kioskRequireLogin(): a cashier without an open shift
// is sent to Opening Cash first. Returns the cashier's shift, or null for the owner.
function kioskRequireShift(bool $jsonResponse = false): ?int
{
	kioskRequireLogin($jsonResponse);
	if (kioskIsOwner()) {
		return null;
	}
	$shiftId = kioskOpenShiftId();
	if ($shiftId === null) {
		if ($jsonResponse) {
			http_response_code(409);
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['message' => 'Open a cashier shift before continuing.']);
			exit;
		}
		header('Location: ' . KIOSK_BASE . '/custom/kopening.php');
		exit;
	}
	return $shiftId;
}

// Figures of one shift, worked out from its transactions and their post-checkout voids.
function kioskShiftReport(int $shiftId): array
{
	global $conn;
	$shiftQuery = $conn->prepare(
		'SELECT s.*, COALESCE(u.`ua-fullName`, \'Not recorded\') AS `cashierName`,
		        (SELECT COUNT(*) FROM `m17.2-shift_zmaster` earlier
		         WHERE earlier.`szm-BusinessDate` = s.`szm-BusinessDate`
		           AND earlier.`szm-zreportId` <= s.`szm-zreportId`) AS `shiftNumber`
		 FROM `m17.2-shift_zmaster` s
		 LEFT JOIN `m15-user_account` u ON u.`ua-userID` = s.`ua-userID`
		 WHERE s.`szm-zreportId` = ? LIMIT 1'
	);
	$shiftQuery->bind_param('i', $shiftId);
	$shiftQuery->execute();
	$shift = $shiftQuery->get_result()->fetch_assoc();
	$shiftQuery->close();
	if (!$shift) {
		throw new RuntimeException('The requested shift does not exist.');
	}

	$salesQuery = $conn->prepare(
		'SELECT COUNT(*) AS `transactionCount`,
		        COALESCE(SUM(`ktm-AmountDue`), 0) AS `grossSales`,
		        COALESCE(SUM(CASE WHEN `ktm-PaymentMode` = \'Cash\' THEN `ktm-AmountDue` ELSE 0 END), 0) AS `cashSales`
		 FROM `m14.3-kiosktransaction_master`
		 WHERE `szm-zreportId` = ?'
	);
	$salesQuery->bind_param('i', $shiftId);
	$salesQuery->execute();
	$sales = $salesQuery->get_result()->fetch_assoc();
	$salesQuery->close();

	$voidQuery = $conn->prepare(
		'SELECT COUNT(v.`kvm-Id`) AS `voidCount`,
		        COALESCE(SUM(v.`kvm-LineTotal`), 0) AS `voidAmount`,
		        COALESCE(SUM(CASE WHEN t.`ktm-PaymentMode` = \'Cash\' THEN v.`kvm-LineTotal` ELSE 0 END), 0) AS `cashVoidAmount`
		 FROM `m14.5-kioskvoid_master` v
		 JOIN `m14.3-kiosktransaction_master` t ON t.`ktm-TransactionId` = v.`ktm-TransactionId`
		 WHERE t.`szm-zreportId` = ? AND v.`kvm-VoidType` = \'Post-Checkout\''
	);
	$voidQuery->bind_param('i', $shiftId);
	$voidQuery->execute();
	$voids = $voidQuery->get_result()->fetch_assoc();
	$voidQuery->close();

	$grossCents = kioskAmountToCents($sales['grossSales']);
	$cashSalesCents = kioskAmountToCents($sales['cashSales']);
	$voidCents = kioskAmountToCents($voids['voidAmount']);
	$cashVoidCents = kioskAmountToCents($voids['cashVoidAmount']);
	$openingCents = kioskAmountToCents($shift['szm-CashOpening']);
	$expectedCents = $openingCents + $cashSalesCents - $cashVoidCents;
	$isClosed = (string)$shift['szm-Status'] === 'Closed';
	$countedCents = kioskAmountToCents($shift['szm-CashCounted']);

	return [
		'shift' => $shift,
		'isClosed' => $isClosed,
		'transactionCount' => (int)$sales['transactionCount'],
		'grossSalesCents' => $grossCents,
		'voidCount' => (int)$voids['voidCount'],
		'voidAmountCents' => $voidCents,
		'netSalesCents' => $grossCents - $voidCents,
		'cashSalesCents' => $cashSalesCents - $cashVoidCents,
		'otherSalesCents' => ($grossCents - $cashSalesCents) - ($voidCents - $cashVoidCents),
		'openingCashCents' => $openingCents,
		'expectedCashCents' => $expectedCents,
		'countedCashCents' => $countedCents,
		'varianceCents' => $isClosed ? $countedCents - $expectedCents : 0,
	];
}

// Closes the cashier's shift with the counted cash and saves its Z figures. The grand total
// carries on from the shift closed before it. Runs inside its own transaction.
function kioskCloseShift(int $shiftId, int $userId, int $countedCents): void
{
	global $conn;
	$conn->begin_transaction();
	try {
		$lock = $conn->prepare(
			'SELECT `szm-zreportId` FROM `m17.2-shift_zmaster`
			 WHERE `szm-zreportId` = ? AND `ua-userID` = ? AND `szm-Status` = \'Open\'
			 FOR UPDATE'
		);
		$lock->bind_param('ii', $shiftId, $userId);
		$lock->execute();
		$open = $lock->get_result()->fetch_assoc();
		$lock->close();
		if (!$open) {
			throw new RuntimeException('This shift is already closed or does not belong to your account.');
		}

		$report = kioskShiftReport($shiftId);
		$previous = $conn->query(
			'SELECT `szm-NewGrandTotal` FROM `m17.2-shift_zmaster`
			 WHERE `szm-Status` = \'Closed\'
			 ORDER BY `szm-ClosedTime` DESC, `szm-zreportId` DESC
			 LIMIT 1'
		)->fetch_assoc();
		$previousCents = $previous ? kioskAmountToCents($previous['szm-NewGrandTotal']) : 0;

		$lastTransaction = $conn->prepare(
			'SELECT MAX(`ktm-TransactionId`) AS `lastId`
			 FROM `m14.3-kiosktransaction_master` WHERE `szm-zreportId` = ?'
		);
		$lastTransaction->bind_param('i', $shiftId);
		$lastTransaction->execute();
		$lastTransactionId = $lastTransaction->get_result()->fetch_assoc()['lastId'];
		$lastTransaction->close();
		$lastTransactionId = $lastTransactionId === null ? null : (int)$lastTransactionId;

		$expected = kioskCentsToDecimal($report['expectedCashCents']);
		$counted = kioskCentsToDecimal($countedCents);
		$variance = kioskCentsToDecimal($countedCents - $report['expectedCashCents']);
		$previousTotal = kioskCentsToDecimal($previousCents);
		$netSales = kioskCentsToDecimal($report['netSalesCents']);
		$newTotal = kioskCentsToDecimal($previousCents + $report['netSalesCents']);

		$update = $conn->prepare(
			'UPDATE `m17.2-shift_zmaster`
			 SET `ktm-TransactionId` = ?, `szm-CashExpected` = ?, `szm-CashCounted` = ?,
			     `szm-CashVariance` = ?, `szm-ClosedTime` = CURRENT_TIMESTAMP,
			     `szm-PrevGrandTotal` = ?, `szm-DayNetSales` = ?, `szm-NewGrandTotal` = ?,
			     `szm-GeneratedDate` = CURRENT_TIMESTAMP, `szm-Status` = \'Closed\'
			 WHERE `szm-zreportId` = ? AND `szm-Status` = \'Open\''
		);
		$update->bind_param(
			'issssssi',
			$lastTransactionId, $expected, $counted, $variance,
			$previousTotal, $netSales, $newTotal, $shiftId
		);
		$update->execute();
		$closed = $update->affected_rows === 1;
		$update->close();
		if (!$closed) {
			throw new RuntimeException('The shift could not be closed.');
		}
		$conn->commit();
	} catch (Throwable $exception) {
		$conn->rollback();
		throw $exception;
	}
}

// The day's Z-report: its shifts (up to KIOSK_MAX_SHIFTS), their totals and the accumulated grand total.
// 'ready' is true once at least KIOSK_MIN_SHIFTS_FOR_Z shifts of the date are closed and none is still open.
function kioskDailyZState(string $businessDate): array
{
	global $conn;
	$shiftQuery = $conn->prepare(
		'SELECT `szm-zreportId` FROM `m17.2-shift_zmaster`
		 WHERE `szm-BusinessDate` = ?
		 ORDER BY `szm-zreportId` ASC'
	);
	$shiftQuery->bind_param('s', $businessDate);
	$shiftQuery->execute();
	$shiftIds = array_column($shiftQuery->get_result()->fetch_all(MYSQLI_ASSOC), 'szm-zreportId');
	$shiftQuery->close();

	$reports = [];
	foreach ($shiftIds as $shiftId) {
		$reports[] = kioskShiftReport((int)$shiftId);
	}

	$summary = [
		'transactionCount' => 0, 'grossSalesCents' => 0, 'voidCount' => 0, 'voidAmountCents' => 0,
		'netSalesCents' => 0, 'cashSalesCents' => 0, 'otherSalesCents' => 0, 'openingCashCents' => 0,
		'expectedCashCents' => 0, 'countedCashCents' => 0, 'varianceCents' => 0,
	];
	$closedReports = [];
	foreach ($reports as $report) {
		foreach ($summary as $key => $unused) {
			$summary[$key] += $report[$key];
		}
		if ($report['isClosed']) {
			$closedReports[] = $report;
		}
	}

	$grandTotal = null;
	if ($closedReports !== []) {
		$first = $closedReports[0]['shift'];
		$last = $closedReports[count($closedReports) - 1]['shift'];
		$previousCents = kioskAmountToCents($first['szm-PrevGrandTotal']);
		$newCents = kioskAmountToCents($last['szm-NewGrandTotal']);
		$grandTotal = [
			'previousCents' => $previousCents,
			'dayCents' => $newCents - $previousCents,
			'newCents' => $newCents,
			'generated' => (string)$last['szm-GeneratedDate'],
		];
	}

	return [
		'businessDate' => $businessDate,
		'shifts' => $reports,
		'summary' => $summary,
		'grandTotal' => $grandTotal,
		'closedCount' => count($closedReports),
		'ready' => count($reports) >= KIOSK_MIN_SHIFTS_FOR_Z && count($closedReports) === count($reports),
	];
}

// ---------------------------------------------------------------------------
// Orders: lines of a kiosk order (standard cakes in m14.2, custom cakes in m14.6 + m13.7)
// ---------------------------------------------------------------------------

// Each line: kind ('standard' | 'custom'), id (kci-ItemId or kcc-Id), key ('s12' / 'c4'),
// productId (the recipe variant, recvar-Id), name, quantity, unitPrice, lineTotal, details and
// preview (a custom cake designed in the Cake Builder: what custom/cpreview.php draws; else null).
function kioskOrderLines(mysqli $conn, int $orderId): array
{
	$lines = [];

	$standard = $conn->prepare(
		'SELECT `kci-ItemId`, `kci-ProductId`, `kci-ProductName`, `kci-Quantity`,
		        `kci-UnitPrice`, `kci-LineTotal`
		 FROM `m14.2-kioskcart_item`
		 WHERE `kcm-OrderId` = ?
		 ORDER BY `kci-ItemId`'
	);
	$standard->bind_param('i', $orderId);
	$standard->execute();
	$result = $standard->get_result();
	while ($row = $result->fetch_assoc()) {
		$lines[] = [
			'kind' => 'standard',
			'id' => (int)$row['kci-ItemId'],
			'key' => 's' . (int)$row['kci-ItemId'],
			'productId' => (string)$row['kci-ProductId'],
			'name' => (string)$row['kci-ProductName'],
			'quantity' => (int)$row['kci-Quantity'],
			'unitPrice' => (string)$row['kci-UnitPrice'],
			'lineTotal' => (string)$row['kci-LineTotal'],
			'details' => [],
			'preview' => null,
		];
	}
	$standard->close();

	$custom = $conn->prepare(
		'SELECT c.`kcc-Id`, c.`kcc-Qty`, c.`kcc-UnitPrice`, c.`kcc-LineTotal`,
		        a.`cca-Product-Id`, a.`cca-ProductName`, a.`cca-side`, a.`cca-Color`,
		        a.`cca-Toppings`, a.`cca-Message`, a.`cca-Design`,
		        f.`rec-Id`, f.`ccf-Name`
		 FROM `m14.6-kcustom_cart_item` c
		 JOIN `m13.7-custom_cake_addition` a ON a.`cca-Id` = c.`cca-Id`
		 LEFT JOIN `m13.6-custom_cake_variant` v
		        ON v.`ccv-Id` = (SELECT MIN(x.`ccv-Id`) FROM `m13.6-custom_cake_variant` x
		                         WHERE x.`recvar-Id` = a.`cca-Product-Id`)
		 LEFT JOIN `m13.5-custom_cake_family` f ON f.`ccf-Id` = v.`ccf-Id`
		 WHERE c.`kcm-OrderId` = ?
		 ORDER BY c.`kcc-Id`'
	);
	$custom->bind_param('i', $orderId);
	$custom->execute();
	$result = $custom->get_result();
	while ($row = $result->fetch_assoc()) {
		$details = [];
		foreach (['Color' => 'cca-Color', 'Side' => 'cca-side', 'Toppings' => 'cca-Toppings', 'Message' => 'cca-Message'] as $label => $column) {
			if (trim((string)$row[$column]) !== '') {
				$details[$label] = (string)$row[$column];
			}
		}
		// A cake from the Cake Builder also has its full design: the extra choices, and a picture.
		$preview = null;
		if ($row['cca-Design'] !== null) {
			$design = cakeDecodeDesign((string)$row['cca-Design']);
			$message = (string)$row['cca-Message'];
			$cake = kioskCustomCake(
				(string)($row['rec-Id'] ?? ''),
				(string)($row['ccf-Name'] ?? $row['cca-ProductName']),
				kioskCustomVariantOfName((string)$row['cca-ProductName'])
			);
			$details += kioskCustomExtraDetails($design, $cake['finish'], $message);
			$preview = kioskCustomPreview($cake, $design, $message);
		}
		$lines[] = [
			'kind' => 'custom',
			'id' => (int)$row['kcc-Id'],
			'key' => 'c' . (int)$row['kcc-Id'],
			'productId' => (string)$row['cca-Product-Id'],
			'name' => (string)$row['cca-ProductName'],
			'quantity' => (int)$row['kcc-Qty'],
			'unitPrice' => (string)$row['kcc-UnitPrice'],
			'lineTotal' => (string)$row['kcc-LineTotal'],
			'details' => $details,
			'preview' => $preview,
		];
	}
	$custom->close();

	return $lines;
}

// Quantity already voided after checkout, per order line key ('s12' / 'c4').
function kioskVoidedQuantities(mysqli $conn, int $transactionId): array
{
	$statement = $conn->prepare(
		'SELECT `kci-ItemId`, `kcc-Id`, SUM(`kvm-Quantity`) AS `quantity`
		 FROM `m14.5-kioskvoid_master`
		 WHERE `ktm-TransactionId` = ? AND `kvm-VoidType` = \'Post-Checkout\'
		 GROUP BY `kci-ItemId`, `kcc-Id`'
	);
	$statement->bind_param('i', $transactionId);
	$statement->execute();
	$result = $statement->get_result();
	$voided = [];
	while ($row = $result->fetch_assoc()) {
		if ($row['kci-ItemId'] !== null) {
			$voided['s' . (int)$row['kci-ItemId']] = (int)$row['quantity'];
		} elseif ($row['kcc-Id'] !== null) {
			$voided['c' . (int)$row['kcc-Id']] = (int)$row['quantity'];
		}
	}
	$statement->close();
	return $voided;
}

// ---------------------------------------------------------------------------
// Stock: standard cakes in m13.4 (by cfv-Id), custom base cakes in m10.3 (by ccv-Id).
// Both are matched to an order line through the recipe variant (recvar-Id).
// A batch counts until the day before its expiry date, as in the POS.
// ---------------------------------------------------------------------------

// Which kiosk product a recipe variant is: ['kind' => 'standard'|'custom', 'id' => cfv-Id|ccv-Id].
function kioskMatchRecipeVariant(mysqli $conn, string $recipeVariantId): ?array
{
	$standard = $conn->prepare(
		'SELECT `cfv-Id` FROM `m13.3-cakefamily_variant` WHERE `recvar-Id` = ? ORDER BY `cfv-Id` LIMIT 1'
	);
	$standard->bind_param('s', $recipeVariantId);
	$standard->execute();
	$row = $standard->get_result()->fetch_assoc();
	$standard->close();
	if ($row) {
		return ['kind' => 'standard', 'id' => (int)$row['cfv-Id']];
	}

	$custom = $conn->prepare(
		'SELECT `ccv-Id` FROM `m13.6-custom_cake_variant` WHERE `recvar-Id` = ? ORDER BY `ccv-Id` LIMIT 1'
	);
	$custom->bind_param('s', $recipeVariantId);
	$custom->execute();
	$row = $custom->get_result()->fetch_assoc();
	$custom->close();
	return $row ? ['kind' => 'custom', 'id' => (int)$row['ccv-Id']] : null;
}

function kioskStockAvailable(mysqli $conn, string $kind, string $recipeVariantId): int
{
	$sql = $kind === 'custom'
		? 'SELECT COALESCE(SUM(s.`kps-Qty`), 0) AS `available`
		   FROM `m10.3-kproduct_stock` s
		   JOIN `m13.6-custom_cake_variant` v ON v.`ccv-Id` = s.`ccv-Id`
		   WHERE v.`recvar-Id` = ? AND s.`kps-Qty` > 0 AND s.`ptc-Expiry` > CURDATE()'
		: 'SELECT COALESCE(SUM(s.`cfs-Qty`), 0) AS `available`
		   FROM `m13.4-cakefamily_stock` s
		   JOIN `m13.3-cakefamily_variant` v ON v.`cfv-Id` = s.`cfv-Id`
		   WHERE v.`recvar-Id` = ? AND s.`cfs-Qty` > 0 AND s.`cfs-Expiry` > CURDATE()';
	$statement = $conn->prepare($sql);
	$statement->bind_param('s', $recipeVariantId);
	$statement->execute();
	$available = (int)$statement->get_result()->fetch_assoc()['available'];
	$statement->close();
	return $available;
}

// Takes $quantity units out of stock, soonest expiry first. Call inside a transaction;
// throws when there is not enough unexpired stock.
function kioskDeductStock(mysqli $conn, string $kind, string $recipeVariantId, int $quantity): void
{
	if ($kind === 'custom') {
		$select = 'SELECT s.`kps-Id` AS `stockId`, s.`kps-Qty` AS `quantity`
		           FROM `m10.3-kproduct_stock` s
		           JOIN `m13.6-custom_cake_variant` v ON v.`ccv-Id` = s.`ccv-Id`
		           WHERE v.`recvar-Id` = ? AND s.`kps-Qty` > 0 AND s.`ptc-Expiry` > CURDATE()
		           ORDER BY s.`ptc-Expiry` ASC, s.`kps-Id` ASC
		           FOR UPDATE';
		$update = 'UPDATE `m10.3-kproduct_stock` SET `kps-Qty` = `kps-Qty` - ? WHERE `kps-Id` = ? AND `kps-Qty` >= ?';
	} else {
		$select = 'SELECT s.`cfs-Id` AS `stockId`, s.`cfs-Qty` AS `quantity`
		           FROM `m13.4-cakefamily_stock` s
		           JOIN `m13.3-cakefamily_variant` v ON v.`cfv-Id` = s.`cfv-Id`
		           WHERE v.`recvar-Id` = ? AND s.`cfs-Qty` > 0 AND s.`cfs-Expiry` > CURDATE()
		           ORDER BY s.`cfs-Expiry` ASC, s.`cfs-Id` ASC
		           FOR UPDATE';
		$update = 'UPDATE `m13.4-cakefamily_stock` SET `cfs-Qty` = `cfs-Qty` - ? WHERE `cfs-Id` = ? AND `cfs-Qty` >= ?';
	}

	$batchQuery = $conn->prepare($select);
	$batchQuery->bind_param('s', $recipeVariantId);
	$batchQuery->execute();
	$batches = $batchQuery->get_result()->fetch_all(MYSQLI_ASSOC);
	$batchQuery->close();

	$remaining = $quantity;
	$deduct = $conn->prepare($update);
	foreach ($batches as $batch) {
		if ($remaining <= 0) {
			break;
		}
		$take = min($remaining, (int)$batch['quantity']);
		$stockId = (int)$batch['stockId'];
		$deduct->bind_param('iii', $take, $stockId, $take);
		$deduct->execute();
		if ($deduct->affected_rows !== 1) {
			$deduct->close();
			throw new RuntimeException('Stock changed while the order was being finished. Please try again.');
		}
		$remaining -= $take;
	}
	$deduct->close();
	if ($remaining > 0) {
		throw new RuntimeException('There is not enough stock to finish this order.');
	}
}

// ---------------------------------------------------------------------------
// Record pages: timeframe filter (Today / This week / This month / a date) and paging
// ---------------------------------------------------------------------------

// Reads ?range= and ?date=. Returns range, date, start and end (datetime strings, end
// exclusive), label and error.
function kioskTimeframe(): array
{
	$rangeInput = $_GET['range'] ?? 'today';
	$range = is_string($rangeInput) ? $rangeInput : 'today';
	$dateInput = $_GET['date'] ?? '';
	$selectedDate = is_string($dateInput) ? $dateInput : '';
	$error = '';
	$today = new DateTimeImmutable(kioskBusinessDate());

	if ($range === 'day') {
		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate);
		if (!$parsed || $parsed->format('Y-m-d') !== $selectedDate) {
			$error = 'Choose a valid date.';
			$range = 'today';
			$selectedDate = '';
		}
	}
	if (!in_array($range, ['today', 'week', 'month', 'day'], true)) {
		$range = 'today';
	}

	if ($range === 'week') {
		$start = $today->modify('monday this week');
		$end = $start->modify('+1 week');
		$label = 'This week';
	} elseif ($range === 'month') {
		$start = $today->modify('first day of this month');
		$end = $start->modify('+1 month');
		$label = 'This month';
	} elseif ($range === 'day') {
		$start = new DateTimeImmutable($selectedDate);
		$end = $start->modify('+1 day');
		$label = $start->format('F j, Y');
	} else {
		$start = $today;
		$end = $today->modify('+1 day');
		$label = 'Today';
	}

	return [
		'range' => $range,
		'date' => $range === 'day' ? $selectedDate : '',
		'start' => $start->format('Y-m-d 00:00:00'),
		'end' => $end->format('Y-m-d 00:00:00'),
		'label' => $label,
		'error' => $error,
	];
}

// The timeframe tabs and the date picker. $query: other parameters to keep (view, type, embedded).
function kioskTimeframeToolbar(string $page, array $timeframe, array $query = []): string
{
	$link = static function (string $range) use ($page, $query): string {
		return kioskEscape($page . '?' . http_build_query($query + ['range' => $range]));
	};
	$html = '<div class="cl-toolbar"><nav class="cl-tabs" aria-label="Timeframe">';
	foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month'] as $range => $label) {
		$html .= '<a href="' . $link($range) . '"' . ($timeframe['range'] === $range ? ' aria-current="page"' : '') . '>' . $label . '</a>';
	}
	$html .= '</nav><form class="kiosk-date-filter" method="get" action="' . kioskEscape($page) . '">';
	foreach ($query as $name => $value) {
		$html .= '<input type="hidden" name="' . kioskEscape($name) . '" value="' . kioskEscape($value) . '">';
	}
	$html .= '<input type="hidden" name="range" value="day">'
		. '<div class="cl-field"><label for="kiosk-date">Specific date</label>'
		. '<input id="kiosk-date" name="date" type="date" value="' . kioskEscape($timeframe['date']) . '" required></div>'
		. '<button class="cl-btn cl-btn-secondary" type="submit">Show date</button></form></div>';
	return $html;
}

// Previous / Next links under a table. $query: the page's current parameters without 'page'.
function kioskPager(string $page, array $query, int $current, int $totalPages): string
{
	if ($totalPages <= 1) {
		return '';
	}
	$url = static fn(int $number): string => kioskEscape($page . '?' . http_build_query($query + ['page' => $number]));
	$previous = $current <= 1
		? '<span class="cl-btn cl-btn-secondary cl-btn-sm" aria-disabled="true">Previous</span>'
		: '<a class="cl-btn cl-btn-secondary cl-btn-sm" href="' . $url($current - 1) . '">Previous</a>';
	$next = $current >= $totalPages
		? '<span class="cl-btn cl-btn-secondary cl-btn-sm" aria-disabled="true">Next</span>'
		: '<a class="cl-btn cl-btn-secondary cl-btn-sm" href="' . $url($current + 1) . '">Next</a>';
	return '<nav class="kiosk-pager" aria-label="Pages">' . $previous
		. '<span class="cl-muted">Page ' . $current . ' of ' . $totalPages . '</span>' . $next . '</nav>';
}

function kioskPageNumber(): int
{
	$page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT);
	return $page !== false && $page > 0 ? (int)$page : 1;
}

// ---------------------------------------------------------------------------
// Page head: the staff design system in the kiosk's colours, plus kstaff.css.
// ---------------------------------------------------------------------------
function kioskStaffHead(): void
{
	require_once __DIR__ . '/../assets/staff.php';
	clStaffHead('kiosk');
	$version = @filemtime(__DIR__ . '/assets/kstaff.css') ?: 1;
	echo '<link rel="stylesheet" href="' . KIOSK_BASE . '/assets/kstaff.css?v=' . $version . '">' . "\n";
	// Background receipt printing (checkout, Reprint copy) without leaving the page.
	$printVersion = @filemtime(__DIR__ . '/assets/kprint.js') ?: 1;
	echo '<script src="' . KIOSK_BASE . '/assets/kprint.js?v=' . $printVersion . '" defer></script>' . "\n";
}

// ---------------------------------------------------------------------------
// Voids (m14.5-kioskvoid_master). $line is one entry of kioskOrderLines().
//   Pre-Checkout:  the order is still waiting for payment; no transaction, no sales effect.
//   Post-Checkout: the order was paid; the amount is deducted from sales and shows on the receipt.
// ---------------------------------------------------------------------------
function kioskRecordVoid(
	mysqli $conn,
	array $line,
	int $quantity,
	string $voidType,
	string $reason,
	int $orderId,
	?int $transactionId
): void {
	$unitPriceCents = kioskAmountToCents($line['unitPrice']);
	$unitPrice = kioskCentsToDecimal($unitPriceCents);
	$lineTotal = kioskCentsToDecimal($unitPriceCents * $quantity);
	$productId = substr((string)$line['productId'], 0, 100);
	$productName = mb_substr((string)$line['name'], 0, 100);
	$itemId = $line['kind'] === 'standard' ? (int)$line['id'] : null;
	$customId = $line['kind'] === 'custom' ? (int)$line['id'] : null;
	$userId = kioskUserId() ?: null;
	$insert = $conn->prepare(
		'INSERT INTO `m14.5-kioskvoid_master`
		 (`ktm-TransactionId`, `kcm-OrderId`, `kvm-Transactiondate`, `kvm-UnitPrice`, `kvm-LineTotal`,
		  `kvm-Quantity`, `kvm-ProductId`, `kvm-ProductName`, `kvm-VoidType`, `kvm-Reason`,
		  `kci-ItemId`, `kcc-Id`, `ua-userID`)
		 VALUES (?, ?, CURRENT_TIMESTAMP, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
	);
	$insert->bind_param(
		'iississssiii',
		$transactionId, $orderId, $unitPrice, $lineTotal, $quantity,
		$productId, $productName, $voidType, $reason, $itemId, $customId, $userId
	);
	$insert->execute();
	$insert->close();
}

// A void reason typed by staff: trimmed, 3 to 255 characters. Returns null when it is not valid.
function kioskCleanReason($value): ?string
{
	if (!is_string($value)) {
		return null;
	}
	$reason = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
	return mb_strlen($reason) >= 3 && mb_strlen($reason) <= 255 ? $reason : null;
}

// ---------------------------------------------------------------------------
// Paid orders waiting in Order Pending (m14.4-kioskorder_master)
// ---------------------------------------------------------------------------

// Locks a paid order that is still in Order Pending. Call inside a transaction.
function kioskLockPendingOrder(mysqli $conn, int $transactionId): array
{
	$statement = $conn->prepare(
		'SELECT o.`kom-OrderId`, t.`ktm-TransactionId`, t.`kcm-OrderId`, t.`ktm-InvoiceNo`,
		        t.`ktm-PaymentMode`, t.`szm-zreportId`, m.`kcm-OrderTicketNo`
		 FROM `m14.4-kioskorder_master` o
		 JOIN `m14.3-kiosktransaction_master` t ON t.`ktm-TransactionId` = o.`ktm-TransactionId`
		 JOIN `m14-kioskcart_master` m ON m.`kcm-OrderId` = t.`kcm-OrderId`
		 WHERE o.`ktm-TransactionId` = ? AND o.`kom-Status` = \'Order Pending\'
		 FOR UPDATE'
	);
	$statement->bind_param('i', $transactionId);
	$statement->execute();
	$order = $statement->get_result()->fetch_assoc();
	$statement->close();
	if (!$order) {
		throw new InvalidArgumentException('This order is no longer pending.');
	}
	return $order;
}

// Moves a pending order out of the queue: 'Completed' or 'Voided' in m14.4, and the matching
// status on its transaction (the payment date is kept).
function kioskCloseOrder(mysqli $conn, int $transactionId, bool $completed): void
{
	$orderStatus = $completed ? 'Completed' : 'Voided';
	$transactionStatus = $completed ? 'Completed' : 'Voided Order';
	$userId = kioskUserId() ?: null;

	$order = $conn->prepare(
		'UPDATE `m14.4-kioskorder_master`
		 SET `kom-Status` = ?, `kom-CompletedAt` = CURRENT_TIMESTAMP, `ua-userID` = ?
		 WHERE `ktm-TransactionId` = ? AND `kom-Status` = \'Order Pending\''
	);
	$order->bind_param('sii', $orderStatus, $userId, $transactionId);
	$order->execute();
	$order->close();

	$transaction = $conn->prepare(
		'UPDATE `m14.3-kiosktransaction_master`
		 SET `ktm-Status` = ?, `ktm-TransactionDate` = `ktm-TransactionDate`
		 WHERE `ktm-TransactionId` = ?'
	);
	$transaction->bind_param('si', $transactionStatus, $transactionId);
	$transaction->execute();
	$transaction->close();
}

// Finishes a pending order: takes every cake that is still on it out of the kiosk stock and
// marks the order Completed. Throws when a cake is short. Call inside a transaction.
function kioskFinishOrder(mysqli $conn, int $transactionId): array
{
	$order = kioskLockPendingOrder($conn, $transactionId);
	$lines = kioskOrderLines($conn, (int)$order['kcm-OrderId']);
	$voided = kioskVoidedQuantities($conn, $transactionId);

	$needs = [];
	foreach ($lines as $line) {
		$remaining = $line['quantity'] - ($voided[$line['key']] ?? 0);
		if ($remaining > 0) {
			$needKey = $line['kind'] . '|' . $line['productId'];
			$needs[$needKey] = ($needs[$needKey] ?? 0) + $remaining;
		}
	}
	if ($needs === []) {
		throw new InvalidArgumentException('This order has nothing left to finish.');
	}
	foreach ($needs as $needKey => $quantity) {
		[$kind, $recipeVariantId] = explode('|', $needKey, 2);
		kioskDeductStock($conn, $kind, $recipeVariantId, $quantity);
	}
	kioskCloseOrder($conn, $transactionId, true);
	return $order;
}

// Voids $quantity of one line of a paid, pending order (a Post-Checkout void). The amount is
// deducted from the sales of the shift that took the payment; when that shift is already
// closed its saved Z figures, and the grand totals after it, are corrected too. When nothing
// is left on the order it becomes a voided order. Call inside a transaction.
// Returns the order row plus 'orderVoided', 'lineName' and 'voidCents'.
function kioskVoidPaidLine(mysqli $conn, int $transactionId, string $lineKey, int $quantity, string $reason): array
{
	$order = kioskLockPendingOrder($conn, $transactionId);
	$lines = kioskOrderLines($conn, (int)$order['kcm-OrderId']);
	$voided = kioskVoidedQuantities($conn, $transactionId);

	$target = null;
	$unitsLeft = 0;
	foreach ($lines as $line) {
		$remaining = $line['quantity'] - ($voided[$line['key']] ?? 0);
		$unitsLeft += max(0, $remaining);
		if ($line['key'] === $lineKey) {
			$target = $line;
			$targetRemaining = $remaining;
		}
	}
	if ($target === null) {
		throw new InvalidArgumentException('The selected item is not part of this order.');
	}
	if ($quantity < 1 || $quantity > $targetRemaining) {
		throw new InvalidArgumentException('Enter a quantity from 1 to ' . max(1, $targetRemaining) . '.');
	}

	kioskRecordVoid($conn, $target, $quantity, 'Post-Checkout', $reason, (int)$order['kcm-OrderId'], $transactionId);
	$voidCents = kioskAmountToCents($target['unitPrice']) * $quantity;

	if ($order['szm-zreportId'] !== null && $voidCents > 0) {
		$shiftId = (int)$order['szm-zreportId'];
		$amount = kioskCentsToDecimal($voidCents);
		$cashAmount = (string)$order['ktm-PaymentMode'] === 'Cash' ? $amount : '0.00';
		$shiftQuery = $conn->prepare(
			'SELECT `szm-ClosedTime` FROM `m17.2-shift_zmaster`
			 WHERE `szm-zreportId` = ? AND `szm-Status` = \'Closed\' FOR UPDATE'
		);
		$shiftQuery->bind_param('i', $shiftId);
		$shiftQuery->execute();
		$closedShift = $shiftQuery->get_result()->fetch_assoc();
		$shiftQuery->close();
		if ($closedShift) {
			$own = $conn->prepare(
				'UPDATE `m17.2-shift_zmaster`
				 SET `szm-DayNetSales` = `szm-DayNetSales` - ?, `szm-NewGrandTotal` = `szm-NewGrandTotal` - ?,
				     `szm-CashExpected` = `szm-CashExpected` - ?, `szm-CashVariance` = `szm-CashVariance` + ?
				 WHERE `szm-zreportId` = ?'
			);
			$own->bind_param('ssssi', $amount, $amount, $cashAmount, $cashAmount, $shiftId);
			$own->execute();
			$own->close();

			$closedTime = (string)$closedShift['szm-ClosedTime'];
			$later = $conn->prepare(
				'UPDATE `m17.2-shift_zmaster`
				 SET `szm-PrevGrandTotal` = `szm-PrevGrandTotal` - ?, `szm-NewGrandTotal` = `szm-NewGrandTotal` - ?
				 WHERE `szm-Status` = \'Closed\'
				   AND (`szm-ClosedTime` > ? OR (`szm-ClosedTime` = ? AND `szm-zreportId` > ?))'
			);
			$later->bind_param('ssssi', $amount, $amount, $closedTime, $closedTime, $shiftId);
			$later->execute();
			$later->close();
		}
	}

	$orderVoided = $unitsLeft - $quantity <= 0;
	if ($orderVoided) {
		kioskCloseOrder($conn, $transactionId, false);
	}
	$order['orderVoided'] = $orderVoided;
	$order['lineName'] = $target['name'];
	$order['voidCents'] = $voidCents;
	return $order;
}
