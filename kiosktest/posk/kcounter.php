<?php
// kcounter.php - the kiosk Counter. Orders placed on the kiosk wait here as "Payment Pending".
// The cashier on shift reviews the order (standard and custom cakes together), may change a
// quantity or void an item before payment (a Pre-Checkout void: no sales effect), then takes
// the payment. A paid order gets an invoice, its receipt is printed, and it moves to
// Order Pending (custom/kmaster.php).
// The owner can review and void here, but payments belong to a cashier's shift.
require_once __DIR__ . '/../kiosk_auth.php';
require_once __DIR__ . '/../custom/cpreview.php';
$shiftId = kioskRequireShift();
$canPay = kioskIsCashier() && $shiftId !== null;

const KIOSK_COUNTER_MAX_QUANTITY = 999;
const KIOSK_COUNTER_MAX_CENTS = 9999999999;

// Locks a kiosk order that is still waiting for payment (or throws if it isn't).
function kioskCounterLockOrder(mysqli $conn, int $orderId): array
{
	$statement = $conn->prepare(
		'SELECT `kcm-OrderId`, `kcm-OrderTicketNo`, `kcm-OrderStatus`
		 FROM `m14-kioskcart_master`
		 WHERE `kcm-OrderId` = ?
		 FOR UPDATE'
	);
	$statement->bind_param('i', $orderId);
	$statement->execute();
	$order = $statement->get_result()->fetch_assoc();
	$statement->close();
	if (!$order || (string)$order['kcm-OrderStatus'] !== 'Payment Pending') {
		throw new InvalidArgumentException('This order is no longer waiting for payment.');
	}
	return $order;
}

// The order's amount in cents, from its standard and custom lines.
function kioskCounterTotalCents(array $lines): int
{
	$total = 0;
	foreach ($lines as $line) {
		$total += kioskAmountToCents($line['unitPrice']) * $line['quantity'];
	}
	return $total;
}

function kioskCounterFindLine(array $lines, string $lineKey): array
{
	foreach ($lines as $line) {
		if ($line['key'] === $lineKey) {
			return $line;
		}
	}
	throw new InvalidArgumentException('The selected item is not part of this order.');
}

// Sets the quantity of a line (0 removes it; a custom cake's design row goes with it).
function kioskCounterSetQuantity(mysqli $conn, array $line, int $quantity): void
{
	$lineId = (int)$line['id'];
	if ($quantity <= 0) {
		if ($line['kind'] === 'custom') {
			$find = $conn->prepare('SELECT `cca-Id` FROM `m14.6-kcustom_cart_item` WHERE `kcc-Id` = ?');
			$find->bind_param('i', $lineId);
			$find->execute();
			$additionId = (int)($find->get_result()->fetch_assoc()['cca-Id'] ?? 0);
			$find->close();
			$delete = $conn->prepare('DELETE FROM `m14.6-kcustom_cart_item` WHERE `kcc-Id` = ?');
			$delete->bind_param('i', $lineId);
			$delete->execute();
			$delete->close();
			$deleteAddition = $conn->prepare(
				'DELETE FROM `m13.7-custom_cake_addition`
				 WHERE `cca-Id` = ?
				   AND NOT EXISTS (SELECT 1 FROM `m14.6-kcustom_cart_item` c WHERE c.`cca-Id` = ?)'
			);
			$deleteAddition->bind_param('ii', $additionId, $additionId);
			$deleteAddition->execute();
			$deleteAddition->close();
		} else {
			$delete = $conn->prepare('DELETE FROM `m14.2-kioskcart_item` WHERE `kci-ItemId` = ?');
			$delete->bind_param('i', $lineId);
			$delete->execute();
			$delete->close();
		}
		return;
	}

	$lineTotal = kioskCentsToDecimal(kioskAmountToCents($line['unitPrice']) * $quantity);
	$update = $conn->prepare($line['kind'] === 'custom'
		? 'UPDATE `m14.6-kcustom_cart_item` SET `kcc-Qty` = ?, `kcc-LineTotal` = ? WHERE `kcc-Id` = ?'
		: 'UPDATE `m14.2-kioskcart_item` SET `kci-Quantity` = ?, `kci-LineTotal` = ? WHERE `kci-ItemId` = ?');
	$update->bind_param('isi', $quantity, $lineTotal, $lineId);
	$update->execute();
	$update->close();
}

// Saves the order's amount due from its lines; an order with no lines left becomes Voided.
// The order date is kept. Returns true when the order is still waiting for payment.
function kioskCounterRefreshOrder(mysqli $conn, int $orderId): bool
{
	$lines = kioskOrderLines($conn, $orderId);
	$totalCents = kioskCounterTotalCents($lines);
	if ($totalCents > KIOSK_COUNTER_MAX_CENTS) {
		throw new InvalidArgumentException('The order exceeds the supported total amount.');
	}
	$amountDue = kioskCentsToDecimal($totalCents);
	$status = $lines === [] ? 'Voided' : 'Payment Pending';
	$update = $conn->prepare(
		'UPDATE `m14-kioskcart_master`
		 SET `kcm-OrderAmountDue` = ?, `kcm-OrderStatus` = ?, `kcm-OrderDate` = `kcm-OrderDate`
		 WHERE `kcm-OrderId` = ? AND `kcm-OrderStatus` = \'Payment Pending\''
	);
	$update->bind_param('ssi', $amountDue, $status, $orderId);
	$update->execute();
	$update->close();
	return $lines !== [];
}

$csrfToken = kioskCsrfToken();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
	$flash = ['type' => 'danger', 'text' => ''];
	$orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
	$redirect = 'kcounter.php' . ($orderId ? '?orderId=' . (int)$orderId : '');
	$transactionStarted = false;
	$lockName = '';
	try {
		if (!kioskCsrfIsValid($_POST['csrf_token'] ?? null)) {
			throw new InvalidArgumentException('Your session expired. Please try again.');
		}
		if (!$orderId || $orderId < 1) {
			throw new InvalidArgumentException('Select a valid order.');
		}
		$action = (string)($_POST['action'] ?? '');
		$lineKey = (string)($_POST['line_key'] ?? '');
		if (in_array($action, ['quantity', 'void_line'], true) && !preg_match('/^[sc]\d{1,10}$/', $lineKey)) {
			throw new InvalidArgumentException('Select an item of the order.');
		}

		if ($action === 'quantity') {
			// ---------- Change the quantity of an item ----------
			$quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
			if ($quantity === false || $quantity === null || $quantity < 1 || $quantity > KIOSK_COUNTER_MAX_QUANTITY) {
				throw new InvalidArgumentException('Enter a quantity from 1 to ' . KIOSK_COUNTER_MAX_QUANTITY . '.');
			}
			$conn->begin_transaction();
			$transactionStarted = true;
			kioskCounterLockOrder($conn, $orderId);
			$line = kioskCounterFindLine(kioskOrderLines($conn, $orderId), $lineKey);
			kioskCounterSetQuantity($conn, $line, $quantity);
			kioskCounterRefreshOrder($conn, $orderId);
			$conn->commit();
			$transactionStarted = false;
			$flash = null;
		} elseif ($action === 'void_line' || $action === 'void_order') {
			// ---------- Pre-checkout void: an item, or the whole unpaid order ----------
			$reason = kioskCleanReason($_POST['reason'] ?? null);
			if ($reason === null) {
				throw new InvalidArgumentException('Enter the reason for the void (3 to 255 characters).');
			}
			$conn->begin_transaction();
			$transactionStarted = true;
			$order = kioskCounterLockOrder($conn, $orderId);
			$lines = kioskOrderLines($conn, $orderId);
			if ($action === 'void_line') {
				$line = kioskCounterFindLine($lines, $lineKey);
				$quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
				if ($quantity === false || $quantity === null || $quantity < 1 || $quantity > $line['quantity']) {
					throw new InvalidArgumentException('Enter a quantity from 1 to ' . $line['quantity'] . '.');
				}
				$voids = [[$line, $quantity]];
			} else {
				// An order left with no items is simply cleared from the Counter.
				$voids = array_map(static fn(array $line): array => [$line, $line['quantity']], $lines);
			}
			foreach ($voids as [$line, $quantity]) {
				kioskRecordVoid($conn, $line, $quantity, 'Pre-Checkout', $reason, $orderId, null);
				kioskCounterSetQuantity($conn, $line, $line['quantity'] - $quantity);
			}
			$stillPending = kioskCounterRefreshOrder($conn, $orderId);
			$conn->commit();
			$transactionStarted = false;
			if (!$stillPending) {
				$redirect = 'kcounter.php';
				$flash = ['type' => 'success', 'text' => 'Order #' . (int)$order['kcm-OrderTicketNo'] . ' was voided before payment. Nothing was charged.'];
			} else {
				$flash = ['type' => 'success', 'text' => $voids[0][1] . ' × ' . $voids[0][0]['name'] . ' voided before payment.'];
			}
		} elseif ($action === 'pay') {
			// ---------- Take the payment ----------
			if (!$canPay) {
				throw new InvalidArgumentException('Payments are taken by the cashier on shift.');
			}
			$paymentMode = (string)($_POST['payment_mode'] ?? '');
			if (!in_array($paymentMode, ['Cash', 'E-Wallet', 'Bank'], true)) {
				throw new InvalidArgumentException('Choose a payment mode.');
			}
			$referenceNo = trim((string)($_POST['reference_no'] ?? ''));
			if ($paymentMode !== 'Cash' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-\/]{2,49}$/', $referenceNo)) {
				throw new InvalidArgumentException('Enter the reference number of the ' . $paymentMode . ' payment.');
			}

			// One invoice number at a time (KS-YYYYMMDD-001, KS-YYYYMMDD-002, ... per day).
			$invoiceDay = (string)$conn->query("SELECT DATE_FORMAT(CURDATE(), '%Y%m%d') AS `invoiceDay`")->fetch_assoc()['invoiceDay'];
			$lockName = 'kiosk_invoice_' . $invoiceDay;
			$lockStatement = $conn->prepare('SELECT GET_LOCK(?, 10) AS `acquired`');
			$lockStatement->bind_param('s', $lockName);
			$lockStatement->execute();
			$acquired = (int)($lockStatement->get_result()->fetch_assoc()['acquired'] ?? 0) === 1;
			$lockStatement->close();
			if (!$acquired) {
				$lockName = '';
				throw new RuntimeException('The counter is busy. Please try again.');
			}

			$conn->begin_transaction();
			$transactionStarted = true;
			$order = kioskCounterLockOrder($conn, $orderId);

			// The shift must still be open when the payment is saved.
			$shiftCheck = $conn->prepare(
				'SELECT `szm-zreportId` FROM `m17.2-shift_zmaster`
				 WHERE `szm-zreportId` = ? AND `ua-userID` = ? AND `szm-Status` = \'Open\' FOR UPDATE'
			);
			$userId = kioskUserId();
			$shiftCheck->bind_param('ii', $shiftId, $userId);
			$shiftCheck->execute();
			$shiftOpen = (bool)$shiftCheck->get_result()->fetch_assoc();
			$shiftCheck->close();
			if (!$shiftOpen) {
				throw new InvalidArgumentException('Your shift is closed. Open a shift before taking payments.');
			}

			$lines = kioskOrderLines($conn, $orderId);
			if ($lines === []) {
				throw new InvalidArgumentException('This order has no items.');
			}
			$amountDueCents = kioskCounterTotalCents($lines);
			if ($amountDueCents <= 0 || $amountDueCents > KIOSK_COUNTER_MAX_CENTS) {
				throw new InvalidArgumentException('The amount due must be more than ₱0.00.');
			}

			if ($paymentMode === 'Cash') {
				$tenderedCents = kioskMoneyInputToCents($_POST['amount_tendered'] ?? null);
				if ($tenderedCents === null) {
					throw new InvalidArgumentException('Enter the cash amount received.');
				}
				if ($tenderedCents < $amountDueCents) {
					throw new InvalidArgumentException('The cash received is less than the amount due.');
				}
				$referenceNo = '';
			} else {
				$tenderedCents = $amountDueCents;
			}

			$sequenceStatement = $conn->prepare(
				"SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`ktm-InvoiceNo`, '-', -1) AS UNSIGNED)), 0) AS `lastSequence`
				 FROM `m14.3-kiosktransaction_master`
				 WHERE `ktm-InvoiceNo` LIKE CONCAT('KS-', ?, '-%')"
			);
			$sequenceStatement->bind_param('s', $invoiceDay);
			$sequenceStatement->execute();
			$sequence = (int)$sequenceStatement->get_result()->fetch_assoc()['lastSequence'] + 1;
			$sequenceStatement->close();
			$invoiceNo = sprintf('KS-%s-%03d', $invoiceDay, $sequence);

			$amountDue = kioskCentsToDecimal($amountDueCents);
			$amountTendered = kioskCentsToDecimal($tenderedCents);
			$change = kioskCentsToDecimal($tenderedCents - $amountDueCents);
			$pendingStatus = 'Order Pending';
			$transactionInsert = $conn->prepare(
				'INSERT INTO `m14.3-kiosktransaction_master`
				 (`kcm-OrderId`, `ktm-InvoiceNo`, `ktm-AmountDue`, `ktm-AmountTendered`, `ktm-Change`,
				  `ktm-PaymentMode`, `ktm-ReferenceNo`, `ktm-Status`, `szm-zreportId`, `ua-userID`)
				 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
			);
			$transactionInsert->bind_param(
				'isssssssii',
				$orderId, $invoiceNo, $amountDue, $amountTendered, $change,
				$paymentMode, $referenceNo, $pendingStatus, $shiftId, $userId
			);
			$transactionInsert->execute();
			$transactionId = (int)$conn->insert_id;
			$transactionInsert->close();

			$orderInsert = $conn->prepare(
				'INSERT INTO `m14.4-kioskorder_master` (`ktm-TransactionId`, `kom-Status`) VALUES (?, ?)'
			);
			$orderInsert->bind_param('is', $transactionId, $pendingStatus);
			$orderInsert->execute();
			$orderInsert->close();

			$orderUpdate = $conn->prepare(
				'UPDATE `m14-kioskcart_master`
				 SET `kcm-OrderStatus` = \'Paid\', `kcm-OrderAmountDue` = ?, `kcm-OrderDate` = `kcm-OrderDate`
				 WHERE `kcm-OrderId` = ? AND `kcm-OrderStatus` = \'Payment Pending\''
			);
			$orderUpdate->bind_param('si', $amountDue, $orderId);
			$orderUpdate->execute();
			$orderUpdate->close();

			$conn->commit();
			$transactionStarted = false;

			// Back to the Counter: the receipt prints there from a hidden frame (assets/kprint.js).
			$redirect = 'kcounter.php';
			$flash = [
				'type' => 'success',
				'text' => 'Order #' . (int)$order['kcm-OrderTicketNo'] . ' paid (' . $invoiceNo . ') and moved to Order Pending.',
				'printTransactionId' => $transactionId,
			];
		} else {
			throw new InvalidArgumentException('That action is not available.');
		}
	} catch (InvalidArgumentException $exception) {
		$flash = ['type' => 'danger', 'text' => $exception->getMessage()];
	} catch (mysqli_sql_exception $exception) {
		error_log('Kiosk counter error: ' . $exception->getMessage());
		$flash = ['type' => 'danger', 'text' => 'The order could not be updated. Please try again.'];
	} catch (RuntimeException $exception) {
		$flash = ['type' => 'danger', 'text' => $exception->getMessage()];
	}
	if ($transactionStarted) {
		$conn->rollback();
	}
	if ($lockName !== '') {
		$release = $conn->prepare('SELECT RELEASE_LOCK(?)');
		$release->bind_param('s', $lockName);
		$release->execute();
		$release->close();
	}
	if ($flash !== null) {
		$_SESSION['kiosk_counter_flash'] = $flash;
	}
	header('Location: ' . $redirect);
	exit;
}

$flash = $_SESSION['kiosk_counter_flash'] ?? null;
unset($_SESSION['kiosk_counter_flash']);

$orders = [];
$selected = null;
$lines = [];
$loadError = '';
$selectedId = filter_var($_GET['orderId'] ?? null, FILTER_VALIDATE_INT) ?: null;

try {
	$result = $conn->query(
		'SELECT m.`kcm-OrderId`, m.`kcm-OrderTicketNo`, m.`kcm-OrderDate`, m.`kcm-OrderAmountDue`,
		        m.`kcm-ClientName`, m.`kcm-ClientContact`, m.`kcm-ClientAddress`,
		        (SELECT COALESCE(SUM(i.`kci-Quantity`), 0) FROM `m14.2-kioskcart_item` i WHERE i.`kcm-OrderId` = m.`kcm-OrderId`) AS `standardCount`,
		        (SELECT COALESCE(SUM(c.`kcc-Qty`), 0) FROM `m14.6-kcustom_cart_item` c WHERE c.`kcm-OrderId` = m.`kcm-OrderId`) AS `customCount`
		 FROM `m14-kioskcart_master` m
		 WHERE m.`kcm-OrderStatus` = \'Payment Pending\'
		 ORDER BY m.`kcm-OrderDate` ASC, m.`kcm-OrderId` ASC'
	);
	while ($row = $result->fetch_assoc()) {
		$orders[(int)$row['kcm-OrderId']] = $row;
	}
	if ($selectedId !== null && isset($orders[$selectedId])) {
		$selected = $orders[$selectedId];
		$lines = kioskOrderLines($conn, $selectedId);
	} else {
		$selectedId = null;
	}
} catch (mysqli_sql_exception $exception) {
	error_log('Kiosk counter load error: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Pending orders could not be loaded. Please try again.';
}

$totalCents = kioskCounterTotalCents($lines);
$canCheckout = $canPay && $selected && $lines !== [] && $totalCents > 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Counter · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		.ks-list-title { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin: 0 0 10px; }
		.ks-list-title h2 { margin: 0; font-size: 1rem; }
		.ks-order-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 14px; margin-bottom: 14px; }
		.ks-order-head h2 { margin: 0; }
		.ks-order-head p { margin: 2px 0 0; }
		.ks-line-side { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
		.ks-line-total { color: var(--cl-ink); font-weight: 700; }
		.pay-due { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin: 0 0 14px; padding: 10px 14px; border-radius: var(--cl-radius-sm); background: var(--cl-surface-2); color: var(--cl-ink); font-weight: 700; }
		.pay-due strong { font-size: 1.35rem; }
		.pay-modes { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: 0 0 14px; }
		.pay-keypad { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin: 0 0 14px; }
		.pay-change { margin: 0 0 12px; color: var(--cl-ink); font-weight: 700; }
		#cash-entry[hidden], #reference-field[hidden] { display: none; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/../kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Orders</p>
				<h1 class="cl-title">Counter</h1>
				<p class="cl-subtitle">Orders placed on the kiosk wait here for payment. A paid order prints its receipt and moves to Order Pending.</p>
			</div>
			<div class="cl-page-actions">
				<a class="cl-btn cl-btn-secondary" href="kcounter.php<?= $selectedId ? '?orderId=' . (int)$selectedId : '' ?>"><?= clIcon('history') ?>Refresh</a>
			</div>
		</header>
		<?php if ($flash && $flash['text'] !== ''): ?>
			<div class="cl-alert cl-alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> ks-flash" role="<?= $flash['type'] === 'success' ? 'status' : 'alert' ?>">
				<span><?= kioskEscape($flash['text']) ?></span>
				<?php if (!empty($flash['printTransactionId'])):
					$receiptUrl = KIOSK_BASE . '/posk/kreceipt.php?transactionId=' . (int)$flash['printTransactionId']; ?>
					<span data-auto-print-receipt="<?= kioskEscape($receiptUrl) ?>" data-print-status="checkout-print-status"></span>
					<button class="cl-btn cl-btn-secondary cl-btn-sm" type="button" data-print-receipt="<?= kioskEscape($receiptUrl) ?>" data-print-status="checkout-print-status" title="Use when the printer jammed or ran out of paper"><?= clIcon('print') ?>Reprint</button>
				<?php endif; ?>
			</div>
			<?php if (!empty($flash['printTransactionId'])): ?>
				<p class="cl-alert cl-alert-info" id="checkout-print-status" role="status" aria-live="polite" hidden></p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ($loadError !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></div><?php endif; ?>
		<?php if (!$canPay): ?>
			<div class="cl-alert cl-alert-info" role="note">Payments are taken by the Bakeshop Cashier on shift, so they count in that shift's Z-report. As the owner you can review orders and void them here.</div>
		<?php endif; ?>

		<div class="ks-split">
			<section aria-labelledby="pending-heading">
				<div class="ks-list-title">
					<h2 id="pending-heading">Waiting for payment</h2>
					<span class="cl-muted"><?= count($orders) ?> order<?= count($orders) === 1 ? '' : 's' ?></span>
				</div>
				<div class="ks-list">
				<?php if ($orders === []): ?>
					<p class="cl-card cl-empty"><strong>No orders waiting</strong>New kiosk orders appear here.</p>
				<?php else: ?>
					<?php foreach ($orders as $orderId => $order): ?>
						<?php $cakeCount = (int)$order['standardCount'] + (int)$order['customCount']; ?>
						<a class="ks-order" href="kcounter.php?orderId=<?= $orderId ?>"<?= $orderId === $selectedId ? ' aria-current="true"' : '' ?>>
							<span class="ks-order-top">
								<span class="ks-order-ticket">Order #<?= (int)$order['kcm-OrderTicketNo'] ?></span>
								<span class="ks-order-amount"><?= kioskMoney($order['kcm-OrderAmountDue']) ?></span>
							</span>
							<span class="ks-order-meta">
								<span><?= kioskEscape(trim((string)$order['kcm-ClientName']) !== '' ? $order['kcm-ClientName'] : 'No client name') ?></span>
								<span><?= $cakeCount ?> cake<?= $cakeCount === 1 ? '' : 's' ?><?= (int)$order['customCount'] > 0 ? ' · custom' : '' ?></span>
							</span>
							<span class="ks-order-meta">
								<span><?= kioskEscape(date('M j, g:i A', strtotime((string)$order['kcm-OrderDate']))) ?></span>
								<span>Payment Pending</span>
							</span>
						</a>
					<?php endforeach; ?>
				<?php endif; ?>
				</div>
			</section>

			<section class="cl-card" aria-labelledby="order-heading">
			<?php if (!$selected): ?>
				<h2 class="cl-sr-only" id="order-heading">Order</h2>
				<p class="cl-empty"><strong>No order selected</strong>Choose an order on the left to review it and take the payment.</p>
			<?php else: ?>
				<div class="ks-order-head">
					<div>
						<h2 id="order-heading">Order #<?= (int)$selected['kcm-OrderTicketNo'] ?></h2>
						<p class="cl-muted">Placed <?= kioskEscape(date('M j, Y g:i A', strtotime((string)$selected['kcm-OrderDate']))) ?></p>
					</div>
					<span class="cl-tag cl-tag-warning">Payment Pending</span>
				</div>
				<dl class="ks-client">
					<div><dt>Client</dt><dd><?= kioskEscape(trim((string)$selected['kcm-ClientName']) !== '' ? $selected['kcm-ClientName'] : '—') ?></dd></div>
					<div><dt>Contact number</dt><dd><?= kioskEscape(trim((string)$selected['kcm-ClientContact']) !== '' ? $selected['kcm-ClientContact'] : '—') ?></dd></div>
					<div><dt>Address</dt><dd><?= kioskEscape(trim((string)$selected['kcm-ClientAddress']) !== '' ? $selected['kcm-ClientAddress'] : '—') ?></dd></div>
				</dl>

				<div class="ks-lines">
				<?php if ($lines === []): ?>
					<p class="cl-empty"><strong>This order has no items</strong>Void the order to clear it from the list.</p>
				<?php endif; ?>
				<?php foreach ($lines as $line): ?>
					<?php $lineCents = kioskAmountToCents($line['unitPrice']) * $line['quantity']; ?>
					<article class="ks-line">
						<div class="ks-line-top">
							<div>
								<h3 class="ks-line-name"><?= kioskEscape($line['name']) ?></h3>
								<p class="ks-line-sub"><?= kioskMoney($line['unitPrice']) ?> each</p>
							</div>
							<div class="ks-line-side">
								<span class="cl-tag <?= $line['kind'] === 'custom' ? 'cl-tag-accent' : 'cl-tag-info' ?>"><?= $line['kind'] === 'custom' ? 'Custom cake' : 'Standard cake' ?></span>
							</div>
						</div>
						<?php if ($line['details'] !== []): ?>
							<div class="ks-design">
								<?php kioskCakePreview($line['preview']); ?>
								<dl class="ks-details">
									<?php foreach ($line['details'] as $label => $value): ?>
										<dt><?= kioskEscape($label) ?></dt><dd><?= kioskEscape($value) ?></dd>
									<?php endforeach; ?>
								</dl>
							</div>
						<?php endif; ?>
						<div class="ks-line-foot">
							<div class="ks-qty" aria-label="Quantity">
								<?php foreach ([[-1, 'Decrease quantity', '−'], [1, 'Increase quantity', '+']] as [$step, $label, $symbol]): ?>
									<?php $newQuantity = $line['quantity'] + $step; ?>
									<?php if ($step === 1): ?><output><?= (int)$line['quantity'] ?></output><?php endif; ?>
									<form method="post" action="kcounter.php">
										<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
										<input type="hidden" name="action" value="quantity">
										<input type="hidden" name="order_id" value="<?= (int)$selectedId ?>">
										<input type="hidden" name="line_key" value="<?= kioskEscape($line['key']) ?>">
										<input type="hidden" name="quantity" value="<?= $newQuantity ?>">
										<button class="cl-btn cl-btn-secondary" type="submit" aria-label="<?= $label ?>" <?= $newQuantity < 1 || $newQuantity > KIOSK_COUNTER_MAX_QUANTITY ? 'disabled' : '' ?>><?= $symbol ?></button>
									</form>
								<?php endforeach; ?>
							</div>
							<div class="kiosk-actions">
								<span class="ks-line-total"><?= kioskMoneyCents($lineCents) ?></span>
								<button class="cl-btn cl-btn-danger-outline cl-btn-sm void-button" type="button"
									data-key="<?= kioskEscape($line['key']) ?>"
									data-name="<?= kioskEscape($line['name']) ?>"
									data-quantity="<?= (int)$line['quantity'] ?>">Void</button>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
				</div>

				<p class="ks-total"><span>Total amount due</span><span><?= kioskMoneyCents($totalCents) ?></span></p>
				<div class="ks-footer-actions">
					<button class="cl-btn cl-btn-danger-outline" type="button" id="void-order-button">Void order</button>
					<?php if ($canPay): ?>
						<button class="cl-btn cl-btn-primary" type="button" id="checkout-button" <?= $canCheckout ? '' : 'disabled' ?>><?= clIcon('receipt') ?>Checkout</button>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			</section>
		</div>
	</main>

	<?php if ($selected): ?>
	<dialog class="cl-dialog modal" id="void-modal" aria-labelledby="void-title">
		<h2 id="void-title">Void before payment</h2>
		<p id="void-product" class="cl-muted"></p>
		<form method="post" action="kcounter.php">
			<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
			<input type="hidden" name="action" id="void-action" value="void_line">
			<input type="hidden" name="order_id" value="<?= (int)$selectedId ?>">
			<input type="hidden" name="line_key" id="void-line-key">
			<div class="cl-field" id="void-quantity-field">
				<label for="void-quantity">Quantity to void</label>
				<input id="void-quantity" name="quantity" type="number" min="1" step="1" inputmode="numeric">
			</div>
			<div class="cl-field">
				<label for="void-reason">Reason</label>
				<textarea id="void-reason" name="reason" rows="3" minlength="3" maxlength="255" required></textarea>
			</div>
			<p class="cl-hint">The order is not paid yet, so nothing is deducted from sales. The void is kept in the void records.</p>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Back</button>
				<button class="cl-btn cl-btn-danger" type="submit" id="void-submit">Void item</button>
			</div>
		</form>
	</dialog>

	<?php if ($canPay): ?>
	<dialog class="cl-dialog modal" id="checkout-modal" aria-labelledby="checkout-title">
		<h2 id="checkout-title">Checkout · Order #<?= (int)$selected['kcm-OrderTicketNo'] ?></h2>
		<form method="post" action="kcounter.php" id="checkout-form">
			<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
			<input type="hidden" name="action" value="pay">
			<input type="hidden" name="order_id" value="<?= (int)$selectedId ?>">
			<input type="hidden" name="payment_mode" id="payment-mode" value="Cash">
			<p class="pay-due"><span>Total amount due</span><strong><?= kioskMoneyCents($totalCents) ?></strong></p>
			<div class="pay-modes" role="group" aria-label="Payment mode">
				<button class="cl-btn cl-btn-primary" type="button" data-payment-mode="Cash" aria-pressed="true">Cash</button>
				<button class="cl-btn cl-btn-secondary" type="button" data-payment-mode="E-Wallet" aria-pressed="false">E-Wallet</button>
				<button class="cl-btn cl-btn-secondary" type="button" data-payment-mode="Bank" aria-pressed="false">Bank</button>
			</div>
			<div id="cash-entry">
				<div class="cl-field">
					<label for="amount-tendered">Amount tendered</label>
					<input id="amount-tendered" name="amount_tendered" type="text" inputmode="decimal" autocomplete="off" placeholder="0.00">
				</div>
				<p class="pay-change">Change: <span id="pay-change">₱0.00</span></p>
				<div class="pay-keypad" id="cash-keypad" aria-label="Amount keypad">
					<?php foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', '.', '0'] as $key): ?>
						<button class="cl-btn cl-btn-secondary" type="button" data-cash-key="<?= $key ?>"><?= $key ?></button>
					<?php endforeach; ?>
					<button class="cl-btn cl-btn-secondary" type="button" data-cash-backspace aria-label="Backspace">⌫</button>
				</div>
			</div>
			<div class="cl-field" id="reference-field" hidden>
				<label for="payment-reference">Reference number</label>
				<input id="payment-reference" name="reference_no" type="text" maxlength="50" autocomplete="off">
			</div>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Back</button>
				<button class="cl-btn cl-btn-primary" type="submit" id="pay-submit" disabled>Complete and print receipt</button>
			</div>
		</form>
	</dialog>
	<?php endif; ?>

	<script>
		const voidModal = document.getElementById('void-modal');
		const voidQuantity = document.getElementById('void-quantity');

		function openVoid(action, title, description, lineKey, quantity) {
			const wholeOrder = action === 'void_order';
			document.getElementById('void-action').value = action;
			document.getElementById('void-title').textContent = title;
			document.getElementById('void-product').textContent = description;
			document.getElementById('void-line-key').value = lineKey;
			document.getElementById('void-quantity-field').hidden = wholeOrder;
			voidQuantity.required = !wholeOrder;
			voidQuantity.disabled = wholeOrder;
			voidQuantity.max = quantity;
			voidQuantity.value = quantity;
			document.getElementById('void-reason').value = '';
			document.getElementById('void-submit').textContent = wholeOrder ? 'Void order' : 'Void item';
			voidModal.showModal();
		}
		document.querySelectorAll('.void-button').forEach((button) => {
			button.addEventListener('click', () => openVoid(
				'void_line', 'Void an item before payment',
				button.dataset.name + ' — ' + button.dataset.quantity + ' on the order',
				button.dataset.key, button.dataset.quantity
			));
		});
		document.getElementById('void-order-button').addEventListener('click', () => openVoid(
			'void_order', 'Void this whole order?',
			'Every item of order #<?= (int)$selected['kcm-OrderTicketNo'] ?> is voided and the order leaves the Counter.',
			'', 1
		));
		document.querySelectorAll('.close-modal').forEach((button) => {
			button.addEventListener('click', () => button.closest('.modal').close());
		});

		<?php if ($canPay): ?>
		const checkoutModal = document.getElementById('checkout-modal');
		const amountInput = document.getElementById('amount-tendered');
		const referenceInput = document.getElementById('payment-reference');
		const paySubmit = document.getElementById('pay-submit');
		const amountDueCents = <?= (int)$totalCents ?>;

		function parseCents(value) {
			if (!/^\d{1,8}(?:\.\d{1,2})?$/.test(value)) return null;
			const parts = value.split('.');
			return Number(parts[0]) * 100 + Number((parts[1] || '').padEnd(2, '0'));
		}
		function updatePayment() {
			const tendered = parseCents(amountInput.value.trim());
			const change = tendered === null ? 0 : Math.max(0, tendered - amountDueCents);
			document.getElementById('pay-change').textContent =
				'₱' + (change / 100).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
			paySubmit.disabled = document.getElementById('payment-mode').value === 'Cash'
				? tendered === null || tendered < amountDueCents
				: referenceInput.value.trim().length < 3;
		}
		document.getElementById('checkout-button').addEventListener('click', () => {
			checkoutModal.showModal();
			amountInput.focus();
		});
		document.querySelectorAll('[data-payment-mode]').forEach((button) => {
			button.addEventListener('click', () => {
				const isCash = button.dataset.paymentMode === 'Cash';
				document.querySelectorAll('[data-payment-mode]').forEach((modeButton) => {
					const chosen = modeButton === button;
					modeButton.setAttribute('aria-pressed', chosen ? 'true' : 'false');
					modeButton.classList.toggle('cl-btn-primary', chosen);
					modeButton.classList.toggle('cl-btn-secondary', !chosen);
				});
				document.getElementById('cash-entry').hidden = !isCash;
				document.getElementById('reference-field').hidden = isCash;
				document.getElementById('payment-mode').value = button.dataset.paymentMode;
				updatePayment();
			});
		});
		amountInput.addEventListener('input', updatePayment);
		referenceInput.addEventListener('input', updatePayment);
		document.getElementById('cash-keypad').addEventListener('click', (event) => {
			const button = event.target.closest('button');
			if (!button) return;
			if (button.hasAttribute('data-cash-backspace')) {
				amountInput.value = amountInput.value.slice(0, -1);
			} else {
				const key = button.dataset.cashKey;
				if (key === '.' && amountInput.value.includes('.')) return;
				if (amountInput.value.includes('.') && amountInput.value.split('.')[1].length >= 2) return;
				amountInput.value += key;
			}
			updatePayment();
		});
		document.getElementById('checkout-form').addEventListener('submit', () => {
			paySubmit.disabled = true;
			paySubmit.textContent = 'Saving…';
		});
		<?php endif; ?>
	</script>
	<?php endif; ?>

	<script>
		// New kiosk orders show up without a manual refresh (never while a dialog is open).
		setInterval(() => {
			if (!document.querySelector('dialog[open]') && document.visibilityState === 'visible') {
				window.location.reload();
			}
		}, 30000);
	</script>
	<?php kioskCakePreviewScripts(); ?>
</body>
</html>
