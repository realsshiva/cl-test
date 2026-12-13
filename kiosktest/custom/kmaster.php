<?php
// kmaster.php - Order Pending (main table m14.4-kioskorder_master, with m14.3 transactions).
// An order lands here as "Order Pending" once it is paid at the Counter. Left: the paid
// orders. Right: the cakes of the chosen order with the kiosk stock for each. When every
// cake is in stock the order can be finished (stock is deducted, status "Completed") and it
// leaves this page; otherwise it waits for a dispatch from Inventory. A paid cake can also be
// voided here (a Post-Checkout void, deducted from sales).
require_once __DIR__ . '/../kiosk_auth.php';
require_once __DIR__ . '/../custom/cpreview.php';
kioskRequireShift();

$csrfToken = kioskCsrfToken();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
	$flash = ['type' => 'danger', 'text' => ''];
	$transactionId = filter_var($_POST['transaction_id'] ?? null, FILTER_VALIDATE_INT);
	$stayOnOrder = true;
	$transactionStarted = false;
	try {
		if (!kioskCsrfIsValid($_POST['csrf_token'] ?? null)) {
			throw new InvalidArgumentException('Your session expired. Please try again.');
		}
		if ($transactionId === false || $transactionId === null || $transactionId < 1) {
			throw new InvalidArgumentException('Select a valid order.');
		}
		$action = (string)($_POST['action'] ?? '');

		if ($action === 'finish_order') {
			$conn->begin_transaction();
			$transactionStarted = true;
			$order = kioskFinishOrder($conn, $transactionId);
			$conn->commit();
			$transactionStarted = false;
			$stayOnOrder = false;
			$flash = ['type' => 'success', 'text' => 'Order #' . (int)$order['kcm-OrderTicketNo'] . ' is completed. Its cakes were taken out of the kiosk stock.'];
		} elseif ($action === 'void_line') {
			$lineKey = (string)($_POST['line_key'] ?? '');
			$quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
			$reason = kioskCleanReason($_POST['reason'] ?? null);
			if (!preg_match('/^[sc]\d{1,10}$/', $lineKey)) {
				throw new InvalidArgumentException('Select the item to void.');
			}
			if ($quantity === false || $quantity === null) {
				throw new InvalidArgumentException('Enter the quantity to void.');
			}
			if ($reason === null) {
				throw new InvalidArgumentException('Enter the reason for the void (3 to 255 characters).');
			}
			$conn->begin_transaction();
			$transactionStarted = true;
			$order = kioskVoidPaidLine($conn, $transactionId, $lineKey, $quantity, $reason);
			$conn->commit();
			$transactionStarted = false;
			$stayOnOrder = !$order['orderVoided'];
			$flash = ['type' => 'success', 'text' => $order['orderVoided']
				? 'Order #' . (int)$order['kcm-OrderTicketNo'] . ' was voided: ' . kioskMoneyCents($order['voidCents']) . ' is deducted from sales and nothing is left on the order.'
				: $quantity . ' × ' . $order['lineName'] . ' voided. ' . kioskMoneyCents($order['voidCents']) . ' is deducted from sales.'];
		} else {
			throw new InvalidArgumentException('That action is not available.');
		}
	} catch (InvalidArgumentException $exception) {
		$flash['text'] = $exception->getMessage();
	} catch (mysqli_sql_exception $exception) {
		error_log('Kiosk order pending error: ' . $exception->getMessage());
		$flash['text'] = 'The order could not be updated. Please try again.';
	} catch (RuntimeException $exception) {
		$flash['text'] = $exception->getMessage();
	}
	if ($transactionStarted) {
		$conn->rollback();
	}
	$_SESSION['kiosk_master_flash'] = $flash;
	header('Location: kmaster.php' . ($stayOnOrder && $transactionId ? '?transactionId=' . (int)$transactionId : ''));
	exit;
}

$flash = $_SESSION['kiosk_master_flash'] ?? null;
unset($_SESSION['kiosk_master_flash']);

$orders = [];
$loadError = '';
$stockCache = [];
try {
	$result = $conn->query(
		'SELECT t.`ktm-TransactionId`, t.`ktm-InvoiceNo`, t.`ktm-TransactionDate`, t.`ktm-AmountDue`,
		        t.`ktm-PaymentMode`, m.`kcm-OrderId`, m.`kcm-OrderTicketNo`,
		        m.`kcm-ClientName`, m.`kcm-ClientContact`, m.`kcm-ClientAddress`
		 FROM `m14.4-kioskorder_master` o
		 JOIN `m14.3-kiosktransaction_master` t ON t.`ktm-TransactionId` = o.`ktm-TransactionId`
		 JOIN `m14-kioskcart_master` m ON m.`kcm-OrderId` = t.`kcm-OrderId`
		 WHERE o.`kom-Status` = \'Order Pending\'
		 ORDER BY t.`ktm-TransactionDate` ASC, t.`ktm-TransactionId` ASC'
	);
	while ($row = $result->fetch_assoc()) {
		$transactionId = (int)$row['ktm-TransactionId'];
		$voided = kioskVoidedQuantities($conn, $transactionId);
		$lines = [];
		$needs = [];
		$voidCents = 0;
		$unitsLeft = 0;
		foreach (kioskOrderLines($conn, (int)$row['kcm-OrderId']) as $line) {
			$line['voided'] = min($line['quantity'], $voided[$line['key']] ?? 0);
			$line['remaining'] = $line['quantity'] - $line['voided'];
			$line['needKey'] = $line['kind'] . '|' . $line['productId'];
			$voidCents += kioskAmountToCents($line['unitPrice']) * $line['voided'];
			$unitsLeft += $line['remaining'];
			if ($line['remaining'] > 0) {
				$needs[$line['needKey']] = ($needs[$line['needKey']] ?? 0) + $line['remaining'];
			}
			$lines[] = $line;
		}
		$ready = $needs !== [];
		foreach ($needs as $needKey => $needed) {
			if (!isset($stockCache[$needKey])) {
				[$kind, $recipeVariantId] = explode('|', $needKey, 2);
				$stockCache[$needKey] = kioskStockAvailable($conn, $kind, $recipeVariantId);
			}
			$ready = $ready && $stockCache[$needKey] >= $needed;
		}
		$row['lines'] = $lines;
		$row['needs'] = $needs;
		$row['ready'] = $ready;
		$row['unitsLeft'] = $unitsLeft;
		$row['voidCents'] = $voidCents;
		$row['netCents'] = kioskAmountToCents($row['ktm-AmountDue']) - $voidCents;
		$orders[$transactionId] = $row;
	}
} catch (mysqli_sql_exception $exception) {
	error_log('Kiosk order pending could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Pending orders could not be loaded. Please try again.';
}

$selectedId = filter_var($_GET['transactionId'] ?? null, FILTER_VALIDATE_INT);
if (!$selectedId || !isset($orders[$selectedId])) {
	$selectedId = $orders === [] ? null : array_key_first($orders);
}
$selected = $selectedId !== null ? $orders[$selectedId] : null;
$readyCount = count(array_filter($orders, static fn(array $order): bool => $order['ready']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Order Pending · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		.ks-line.is-voided { background: var(--cl-surface-2); }
		.ks-line.is-voided .ks-line-name { color: var(--cl-muted); text-decoration: line-through; }
		.ks-line-tags { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 6px; }
		.ks-order-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 14px; margin-bottom: 14px; }
		.ks-order-head h2 { margin: 0; }
		.ks-order-head p { margin: 2px 0 0; }
		.ks-wait { margin: 16px 0 0; }
		.ks-list-title { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin: 0 0 10px; }
		.ks-list-title h2 { margin: 0; font-size: 1rem; }
		.void-amount { margin: 0 0 14px; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/../kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Orders</p>
				<h1 class="cl-title">Order Pending</h1>
				<p class="cl-subtitle">Paid orders waiting to be handed over. Finish an order once all of its cakes are in the kiosk stock.</p>
			</div>
			<div class="cl-page-actions">
				<a class="cl-btn cl-btn-secondary" href="<?= KIOSK_BASE ?>/kdispatchreceiver.php"><?= clIcon('truck') ?>Dispatch Receiving</a>
			</div>
		</header>
		<?php if ($flash && $flash['text'] !== ''): ?>
			<div class="cl-alert cl-alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="<?= $flash['type'] === 'success' ? 'status' : 'alert' ?>"><?= kioskEscape($flash['text']) ?></div>
		<?php endif; ?>
		<?php if ($loadError !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></div><?php endif; ?>

		<div class="ks-split">
			<section aria-labelledby="pending-heading">
				<div class="ks-list-title">
					<h2 id="pending-heading">Paid orders</h2>
					<span class="cl-muted"><?= count($orders) ?> pending · <?= $readyCount ?> ready</span>
				</div>
				<div class="ks-list">
				<?php if ($orders === []): ?>
					<p class="cl-card cl-empty"><strong>No pending orders</strong>Orders appear here after they are paid at the Counter.</p>
				<?php else: ?>
					<?php foreach ($orders as $transactionId => $order): ?>
						<a class="ks-order" href="kmaster.php?transactionId=<?= $transactionId ?>"<?= $transactionId === $selectedId ? ' aria-current="true"' : '' ?>>
							<span class="ks-order-top">
								<span class="ks-order-ticket">Order #<?= (int)$order['kcm-OrderTicketNo'] ?></span>
								<span class="ks-order-amount"><?= kioskMoneyCents($order['netCents']) ?></span>
							</span>
							<span class="ks-order-meta">
								<span><?= kioskEscape(trim((string)$order['kcm-ClientName']) !== '' ? $order['kcm-ClientName'] : 'No client name') ?></span>
								<span><?= (int)$order['unitsLeft'] ?> cake<?= (int)$order['unitsLeft'] === 1 ? '' : 's' ?></span>
							</span>
							<span class="ks-order-meta">
								<span>Paid <?= kioskEscape(date('M j, g:i A', strtotime((string)$order['ktm-TransactionDate']))) ?></span>
								<span class="cl-tag <?= $order['ready'] ? 'cl-tag-success' : 'cl-tag-warning' ?>"><?= $order['ready'] ? 'Ready to finish' : 'Waiting for stock' ?></span>
							</span>
						</a>
					<?php endforeach; ?>
				<?php endif; ?>
				</div>
			</section>

			<section class="cl-card" aria-labelledby="order-heading">
			<?php if (!$selected): ?>
				<h2 class="cl-sr-only" id="order-heading">Order</h2>
				<p class="cl-empty"><strong>Nothing to prepare</strong>Choose a paid order on the left to see its cakes and their stock.</p>
			<?php else: ?>
				<div class="ks-order-head">
					<div>
						<h2 id="order-heading">Order #<?= (int)$selected['kcm-OrderTicketNo'] ?></h2>
						<p class="cl-muted">Invoice <?= kioskEscape($selected['ktm-InvoiceNo']) ?> · Order Pending</p>
					</div>
					<span class="cl-tag <?= $selected['ready'] ? 'cl-tag-success' : 'cl-tag-warning' ?>"><?= $selected['ready'] ? 'Ready to finish' : 'Waiting for stock' ?></span>
				</div>
				<dl class="ks-client">
					<div><dt>Client</dt><dd><?= kioskEscape(trim((string)$selected['kcm-ClientName']) !== '' ? $selected['kcm-ClientName'] : '—') ?></dd></div>
					<div><dt>Contact number</dt><dd><?= kioskEscape(trim((string)$selected['kcm-ClientContact']) !== '' ? $selected['kcm-ClientContact'] : '—') ?></dd></div>
					<div><dt>Address</dt><dd><?= kioskEscape(trim((string)$selected['kcm-ClientAddress']) !== '' ? $selected['kcm-ClientAddress'] : '—') ?></dd></div>
					<div><dt>Paid</dt><dd><?= kioskEscape(date('M j, Y g:i A', strtotime((string)$selected['ktm-TransactionDate']))) ?> · <?= kioskEscape($selected['ktm-PaymentMode']) ?></dd></div>
				</dl>

				<div class="ks-lines">
				<?php foreach ($selected['lines'] as $line): ?>
					<?php
					$needed = $selected['needs'][$line['needKey']] ?? 0;
					$available = $stockCache[$line['needKey']] ?? 0;
					$isShort = $line['remaining'] > 0 && $available < $needed;
					?>
					<article class="ks-line<?= $line['remaining'] === 0 ? ' is-voided' : '' ?>">
						<div class="ks-line-top">
							<div>
								<h3 class="ks-line-name"><?= kioskEscape($line['name']) ?></h3>
								<p class="ks-line-sub">
									<?= (int)$line['quantity'] ?> ordered × <?= kioskMoney($line['unitPrice']) ?>
									<?php if ($line['voided'] > 0): ?> · <?= (int)$line['voided'] ?> voided<?php endif; ?>
								</p>
							</div>
							<div class="ks-line-tags">
								<span class="cl-tag <?= $line['kind'] === 'custom' ? 'cl-tag-accent' : 'cl-tag-info' ?>"><?= $line['kind'] === 'custom' ? 'Custom cake' : 'Standard cake' ?></span>
								<?php if ($line['remaining'] === 0): ?><span class="cl-tag cl-tag-danger">Voided</span><?php endif; ?>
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
						<?php if ($line['remaining'] > 0): ?>
							<div class="ks-line-foot">
								<p class="ks-stock <?= $isShort ? 'is-short' : 'is-ok' ?>">
									<span class="ks-stock-dot" aria-hidden="true"></span>
									<?= $isShort
										? 'Short by ' . ($needed - $available) . ': ' . $available . ' in stock, ' . $needed . ' needed'
										: $available . ' in stock, ' . $needed . ' needed' ?>
								</p>
								<button class="cl-btn cl-btn-danger-outline cl-btn-sm void-button" type="button"
									data-key="<?= kioskEscape($line['key']) ?>"
									data-name="<?= kioskEscape($line['name']) ?>"
									data-remaining="<?= (int)$line['remaining'] ?>"
									data-price-cents="<?= kioskAmountToCents($line['unitPrice']) ?>">Void</button>
							</div>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
				</div>

				<?php if ($selected['voidCents'] > 0): ?>
					<p class="ks-line-sub">Paid <?= kioskMoney($selected['ktm-AmountDue']) ?> · voided <?= kioskMoneyCents($selected['voidCents']) ?></p>
				<?php endif; ?>
				<p class="ks-total"><span>Order total</span><span><?= kioskMoneyCents($selected['netCents']) ?></span></p>

				<?php if (!$selected['ready']): ?>
					<div class="cl-alert cl-alert-warning ks-wait" role="status">
						<span><strong>Waiting for stock.</strong> Ask the kitchen to dispatch the missing cakes to the kiosk (they choose "For Kiosk Order"), then confirm them on the
						<a href="<?= KIOSK_BASE ?>/kdispatchreceiver.php">Dispatch Receiving</a> page.</span>
					</div>
				<?php endif; ?>
				<p class="cl-alert cl-alert-info" id="reprint-status" role="status" aria-live="polite" hidden></p>
				<div class="ks-footer-actions">
					<button class="cl-btn cl-btn-secondary" type="button" data-print-receipt="<?= KIOSK_BASE ?>/posk/kreceipt.php?transactionId=<?= (int)$selectedId ?>&amp;copy=1" data-print-status="reprint-status"><?= clIcon('print') ?>Reprint copy</button>
					<button class="cl-btn cl-btn-primary" type="button" id="finish-button" <?= $selected['ready'] ? '' : 'disabled' ?>><?= clIcon('check') ?>Finish order</button>
				</div>
			<?php endif; ?>
			</section>
		</div>
	</main>

	<?php if ($selected): ?>
	<dialog class="cl-dialog modal" id="finish-modal" aria-labelledby="finish-title">
		<h2 id="finish-title">Finish order #<?= (int)$selected['kcm-OrderTicketNo'] ?>?</h2>
		<p><?= (int)$selected['unitsLeft'] ?> cake<?= (int)$selected['unitsLeft'] === 1 ? ' is' : 's are' ?> taken out of the kiosk stock and the order is marked Completed. It will no longer show on this page.</p>
		<form method="post" action="kmaster.php">
			<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
			<input type="hidden" name="action" value="finish_order">
			<input type="hidden" name="transaction_id" value="<?= (int)$selectedId ?>">
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Back</button>
				<button class="cl-btn cl-btn-primary" type="submit">Finish order</button>
			</div>
		</form>
	</dialog>

	<dialog class="cl-dialog modal" id="void-modal" aria-labelledby="void-title">
		<h2 id="void-title">Void a paid item</h2>
		<p id="void-product" class="cl-muted"></p>
		<form method="post" action="kmaster.php">
			<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
			<input type="hidden" name="action" value="void_line">
			<input type="hidden" name="transaction_id" value="<?= (int)$selectedId ?>">
			<input type="hidden" name="line_key" id="void-line-key">
			<div class="cl-field">
				<label for="void-quantity">Quantity to void</label>
				<input id="void-quantity" name="quantity" type="number" min="1" step="1" inputmode="numeric" required>
			</div>
			<div class="cl-field">
				<label for="void-reason">Reason</label>
				<textarea id="void-reason" name="reason" rows="3" minlength="3" maxlength="255" required></textarea>
			</div>
			<p class="cl-alert cl-alert-warning void-amount" id="void-amount" role="status"></p>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Back</button>
				<button class="cl-btn cl-btn-danger" type="submit" id="void-submit">Void item</button>
			</div>
		</form>
	</dialog>

	<script>
		const finishModal = document.getElementById('finish-modal');
		const voidModal = document.getElementById('void-modal');
		const voidQuantity = document.getElementById('void-quantity');
		let voidPriceCents = 0;
		let voidRemaining = 0;

		function peso(cents) {
			return '₱' + (cents / 100).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
		}
		// The order was already paid, so the void comes off the sales: show how much.
		function showVoidAmount() {
			const quantity = Number.parseInt(voidQuantity.value, 10);
			const valid = Number.isInteger(quantity) && quantity >= 1 && quantity <= voidRemaining;
			document.getElementById('void-amount').textContent = valid
				? peso(voidPriceCents * quantity) + ' will be deducted from sales and shown on the receipt.'
				: 'Enter a quantity from 1 to ' + voidRemaining + '.';
			document.getElementById('void-submit').disabled = !valid;
		}
		voidQuantity.addEventListener('input', showVoidAmount);

		document.getElementById('finish-button').addEventListener('click', () => finishModal.showModal());
		document.querySelectorAll('.void-button').forEach((button) => {
			button.addEventListener('click', () => {
				voidPriceCents = Number.parseInt(button.dataset.priceCents, 10);
				voidRemaining = Number.parseInt(button.dataset.remaining, 10);
				document.getElementById('void-line-key').value = button.dataset.key;
				document.getElementById('void-product').textContent = button.dataset.name + ' — ' + voidRemaining + ' on the order';
				voidQuantity.max = voidRemaining;
				voidQuantity.value = voidRemaining;
				document.getElementById('void-reason').value = '';
				showVoidAmount();
				voidModal.showModal();
			});
		});
		document.querySelectorAll('.close-modal').forEach((button) => {
			button.addEventListener('click', () => button.closest('.modal').close());
		});
	</script>
	<?php endif; ?>
	<?php kioskCakePreviewScripts(); ?>
</body>
</html>
