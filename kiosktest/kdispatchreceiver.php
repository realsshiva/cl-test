<?php
// Dispatch Receiving: finished goods the Inventory system dispatched "For Kiosk Order".
// Nothing is deducted until a dispatch is received here. Receiving it
//   - saves a record in m19-kdispatch_record,
//   - deducts the received quantity from Inventory's finished goods (m4), and
//   - adds the batch to the kiosk stock: m13.4 for a standard cake, m10.3 for a custom base cake.
// No manager approval is needed; the dialog compares the received quantity with the dispatched one.
require_once __DIR__ . '/kiosk_auth.php';
kioskRequireShift();

$error = '';
$messageInput = $_GET['message'] ?? '';
$message = is_string($messageInput) ? $messageInput : '';
$csrfToken = kioskCsrfToken();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$actionInput = $_POST['action'] ?? '';
	$action = is_string($actionInput) ? $actionInput : '';
	$dispatchIdInput = $_POST['dl-Id'] ?? '';
	$dispatchId = is_string($dispatchIdInput) ? filter_var($dispatchIdInput, FILTER_VALIDATE_INT) : false;
	$receivedInput = $_POST['kdr-ReceivedQty'] ?? '';
	$receivedQuantity = is_string($receivedInput) ? filter_var($receivedInput, FILTER_VALIDATE_INT) : false;

	if (!kioskCsrfIsValid($_POST['csrf_token'] ?? null)) {
		http_response_code(400);
		$error = 'This form expired. Reload the page and try again.';
	} elseif (!in_array($action, ['accept_dispatch', 'cancel_dispatch'], true)) {
		$error = 'Choose a valid dispatch action.';
	} elseif ($dispatchId === false || $dispatchId < 1) {
		$error = 'Select a valid dispatch.';
	} elseif ($action === 'accept_dispatch' && ($receivedQuantity === false || $receivedQuantity < 0)) {
		$error = 'Received quantity must be a whole number, zero or more.';
	} else {
		$transactionStarted = false;
		try {
			$conn->begin_transaction();
			$transactionStarted = true;

			$channel = KIOSK_CHANNEL;
			$dispatchLookup = $conn->prepare(
				'SELECT dl.`fgm-Id`, dl.`dl-QtyToSend`, dl.`dl-RecipeVariant`
				 FROM `m8-dispatch_log` dl
				 WHERE dl.`dl-Id` = ? AND dl.`dl-Status` = \'Pending\' AND dl.`dl-Channel` = ?
				 FOR UPDATE'
			);
			$dispatchLookup->bind_param('is', $dispatchId, $channel);
			$dispatchLookup->execute();
			$dispatch = $dispatchLookup->get_result()->fetch_assoc();
			$dispatchLookup->close();

			if (!$dispatch) {
				$error = 'This dispatch is no longer pending.';
			} else {
				$finishedGoodId = (int)$dispatch['fgm-Id'];
				$targetQuantity = (int)$dispatch['dl-QtyToSend'];
				$finishedGoodLookup = $conn->prepare(
					'SELECT `fgm-QtyStock`, `fgm-ExpiryDate`
					 FROM `m4-finishedgoods_master`
					 WHERE `fgm-Id` = ?
					 FOR UPDATE'
				);
				$finishedGoodLookup->bind_param('i', $finishedGoodId);
				$finishedGoodLookup->execute();
				$finishedGood = $finishedGoodLookup->get_result()->fetch_assoc();
				$finishedGoodLookup->close();

				$isAccept = $action === 'accept_dispatch';
				$kioskProduct = null;
				if (!$finishedGood) {
					$error = 'The finished-goods record for this dispatch could not be found.';
				} elseif ($isAccept && $receivedQuantity > $targetQuantity) {
					$error = 'Received quantity cannot be more than the ' . $targetQuantity . ' dispatched.';
				} elseif ($isAccept && $receivedQuantity > (int)$finishedGood['fgm-QtyStock']) {
					$error = 'Inventory no longer has enough finished goods to cover the received quantity.';
				} elseif ($isAccept && $receivedQuantity > 0) {
					$kioskProduct = kioskMatchRecipeVariant($conn, (string)$dispatch['dl-RecipeVariant']);
					if ($kioskProduct === null) {
						$error = 'The kiosk has no standard or custom cake for this recipe variant. Add it before receiving this dispatch, or cancel the dispatch.';
					}
				}

				if ($error === '') {
					$status = $isAccept ? 'Received' : 'Cancelled';
					$recordQuantity = $isAccept ? (int)$receivedQuantity : 0;
					$expiryDate = (string)$finishedGood['fgm-ExpiryDate'];
					$userId = kioskUserId();

					$recordInsert = $conn->prepare(
						'INSERT INTO `m19-kdispatch_record`
						 (`dl-Id`, `kdr-Timestamp`, `kdr-ReceivedQty`, `kdr-Expiry`, `kdr-Status`, `ua-userID`)
						 VALUES (?, CURRENT_TIMESTAMP, ?, ?, ?, ?)'
					);
					$recordInsert->bind_param('iissi', $dispatchId, $recordQuantity, $expiryDate, $status, $userId);
					$recordInsert->execute();
					$recordId = (int)$conn->insert_id;
					$recordInsert->close();

					if ($isAccept && $recordQuantity > 0) {
						$stockUpdate = $conn->prepare(
							'UPDATE `m4-finishedgoods_master`
							 SET `fgm-QtyStock` = `fgm-QtyStock` - ?
							 WHERE `fgm-Id` = ? AND `fgm-QtyStock` >= ?'
						);
						$stockUpdate->bind_param('iii', $recordQuantity, $finishedGoodId, $recordQuantity);
						$stockUpdate->execute();
						$deducted = $stockUpdate->affected_rows === 1;
						$stockUpdate->close();
						if (!$deducted) {
							throw new RuntimeException('Finished-goods stock changed before the dispatch could be received.');
						}

						$productId = (int)$kioskProduct['id'];
						if ($kioskProduct['kind'] === 'standard') {
							$stockInsert = $conn->prepare(
								'INSERT INTO `m13.4-cakefamily_stock` (`cfv-Id`, `kdr-Id`, `cfs-Expiry`, `cfs-Qty`)
								 VALUES (?, ?, ?, ?)'
							);
							$stockInsert->bind_param('iisi', $productId, $recordId, $expiryDate, $recordQuantity);
						} else {
							$stockInsert = $conn->prepare(
								'INSERT INTO `m10.3-kproduct_stock` (`ccv-Id`, `kdr-Id`, `ptc-Expiry`, `kps-Qty`)
								 VALUES (?, ?, ?, ?)'
							);
							$stockInsert->bind_param('iisi', $productId, $recordId, $expiryDate, $recordQuantity);
						}
						$stockInsert->execute();
						$stockInsert->close();
					}

					$dispatchUpdate = $conn->prepare(
						'UPDATE `m8-dispatch_log`
						 SET `dl-Received` = ?, `dl-Status` = ?
						 WHERE `dl-Id` = ? AND `dl-Status` = \'Pending\''
					);
					$dispatchUpdate->bind_param('isi', $recordQuantity, $status, $dispatchId);
					$dispatchUpdate->execute();
					$updated = $dispatchUpdate->affected_rows === 1;
					$dispatchUpdate->close();
					if (!$updated) {
						throw new RuntimeException('The dispatch status changed before it could be confirmed.');
					}

					$conn->commit();
					$transactionStarted = false;
					header('Location: kdispatchreceiver.php?message=' . strtolower($status));
					exit;
				}
			}

			$conn->rollback();
			$transactionStarted = false;
		} catch (mysqli_sql_exception | RuntimeException $exception) {
			if ($transactionStarted) {
				$conn->rollback();
			}
			error_log('Kiosk dispatch receiving failed: ' . $exception->getMessage());
			$error = $exception instanceof mysqli_sql_exception
				? 'The dispatch could not be updated. Please try again.'
				: $exception->getMessage();
		}
	}
}

$pendingDispatches = [];
$loadError = '';
try {
	$channel = KIOSK_CHANNEL;
	$pendingQuery = $conn->prepare(
		'SELECT dl.`dl-Id`, dl.`dl-Timestamp`, dl.`dl-QtyToSend`, dl.`dl-RecipeVariant`,
		        r.`rec-Name`, v.`recvar-Type`, fg.`fgm-ExpiryDate`,
		        EXISTS (SELECT 1 FROM `m13.3-cakefamily_variant` s WHERE s.`recvar-Id` = dl.`dl-RecipeVariant`) AS `isStandard`,
		        EXISTS (SELECT 1 FROM `m13.6-custom_cake_variant` c WHERE c.`recvar-Id` = dl.`dl-RecipeVariant`) AS `isCustom`
		 FROM `m8-dispatch_log` dl
		 JOIN `m22-recipe_master` r ON r.`rec-Id` = dl.`rec-Id`
		 LEFT JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = dl.`dl-RecipeVariant`
		 JOIN `m4-finishedgoods_master` fg ON fg.`fgm-Id` = dl.`fgm-Id`
		 WHERE dl.`dl-Status` = \'Pending\' AND dl.`dl-Channel` = ?
		 ORDER BY dl.`dl-Timestamp` ASC, dl.`dl-Id` ASC'
	);
	$pendingQuery->bind_param('s', $channel);
	$pendingQuery->execute();
	$pendingDispatches = $pendingQuery->get_result()->fetch_all(MYSQLI_ASSOC);
	$pendingQuery->close();
} catch (mysqli_sql_exception $exception) {
	error_log('Kiosk pending dispatches could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Pending dispatches could not be loaded. Please try again.';
}

$successMessages = [
	'received' => 'Dispatch received. The received quantity was deducted from Inventory and added to the kiosk stock.',
	'cancelled' => 'Dispatch cancelled. Inventory stock was not changed.',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Dispatch Receiving · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		.compare { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: 0 0 14px; }
		.compare div { padding: 10px 12px; border: 1px solid var(--cl-border); border-radius: var(--cl-radius-sm); background: var(--cl-surface-2); text-align: center; }
		.compare dt { color: var(--cl-muted); font-size: .78rem; }
		.compare dd { margin: 2px 0 0; color: var(--cl-ink); font-size: 1.35rem; font-weight: 700; font-variant-numeric: tabular-nums; }
		.compare .is-short dd { color: var(--cl-danger-dark); }
		.compare .is-match dd { color: var(--cl-success); }
		.compare-note { margin: 0 0 14px; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Supply</p>
				<h1 class="cl-title">Dispatch Receiving</h1>
				<p class="cl-subtitle">Cakes the kitchen dispatched for kiosk orders. Stock moves only when you receive a dispatch here.</p>
			</div>
			<div class="cl-page-actions">
				<a class="cl-btn cl-btn-secondary" href="posk/krecords.php?view=stock"><?= clIcon('history') ?>Receiving records</a>
			</div>
		</header>
		<?php if ($error !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($error) ?></div><?php endif; ?>
		<?php if ($loadError !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></div><?php endif; ?>
		<?php if ($error === '' && isset($successMessages[$message])): ?><div class="cl-alert cl-alert-success" role="status"><?= kioskEscape($successMessages[$message]) ?></div><?php endif; ?>
		<div class="cl-table-wrap">
			<table class="cl-table">
				<thead>
					<tr>
						<th>Dispatched</th>
						<th>Product</th>
						<th>Variant</th>
						<th>Goes to</th>
						<th class="cl-num">Quantity</th>
						<th>Expiration date</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
				<?php if ($pendingDispatches === []): ?>
					<tr><td colspan="7" class="cl-empty"><strong>No pending dispatches</strong>Dispatches sent "For Kiosk Order" from Finished Goods appear here.</td></tr>
				<?php else: ?>
					<?php foreach ($pendingDispatches as $dispatch): ?>
						<?php
						$variantLabel = (string)($dispatch['recvar-Type'] ?? 'Unknown variant');
						$destination = (int)$dispatch['isStandard'] === 1
							? ['Standard cake stock', 'cl-tag-info']
							: ((int)$dispatch['isCustom'] === 1 ? ['Custom cake stock', 'cl-tag-accent'] : ['No kiosk cake', 'cl-tag-danger']);
						?>
						<tr>
							<td class="cl-muted kiosk-nowrap"><?= kioskEscape(date('M j, Y g:i A', strtotime((string)$dispatch['dl-Timestamp']))) ?></td>
							<td class="cl-strong"><?= kioskEscape($dispatch['rec-Name']) ?></td>
							<td><?= kioskEscape($variantLabel) ?></td>
							<td><span class="cl-tag <?= $destination[1] ?>"><?= kioskEscape($destination[0]) ?></span></td>
							<td class="cl-num"><?= (int)$dispatch['dl-QtyToSend'] ?></td>
							<td class="kiosk-nowrap"><?= kioskEscape(date('M j, Y', strtotime((string)$dispatch['fgm-ExpiryDate']))) ?></td>
							<td>
								<div class="kiosk-actions">
									<button class="cl-btn cl-btn-primary cl-btn-sm accept-button" type="button"
										data-id="<?= (int)$dispatch['dl-Id'] ?>"
										data-product="<?= kioskEscape($dispatch['rec-Name'] . ' — ' . $variantLabel) ?>"
										data-quantity="<?= (int)$dispatch['dl-QtyToSend'] ?>">Receive</button>
									<button class="cl-btn cl-btn-danger-outline cl-btn-sm cancel-button" type="button"
										data-id="<?= (int)$dispatch['dl-Id'] ?>"
										data-product="<?= kioskEscape($dispatch['rec-Name'] . ' — ' . $variantLabel) ?>">Cancel</button>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
	</main>

	<dialog class="cl-dialog modal" id="accept-modal" aria-labelledby="accept-title">
		<h2 id="accept-title">Receive dispatch</h2>
		<p id="accept-product" class="cl-muted"></p>
		<form method="post" action="kdispatchreceiver.php">
			<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
			<input type="hidden" name="action" value="accept_dispatch">
			<input type="hidden" name="dl-Id" id="accept-dispatch-id">
			<div class="cl-field">
				<label for="received-quantity">Quantity received</label>
				<input id="received-quantity" name="kdr-ReceivedQty" type="number" min="0" step="1" inputmode="numeric" required>
			</div>
			<dl class="compare" aria-live="polite">
				<div><dt>Dispatched</dt><dd id="compare-dispatched">0</dd></div>
				<div><dt>Received</dt><dd id="compare-received">0</dd></div>
				<div id="compare-difference-box"><dt>Difference</dt><dd id="compare-difference">0</dd></div>
			</dl>
			<p class="cl-alert compare-note" id="compare-note" role="status"></p>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Back</button>
				<button class="cl-btn cl-btn-primary" type="submit" id="accept-submit">Confirm receipt</button>
			</div>
		</form>
	</dialog>

	<dialog class="cl-dialog modal" id="cancel-modal" aria-labelledby="cancel-title">
		<h2 id="cancel-title">Cancel this dispatch?</h2>
		<p id="cancel-product" class="cl-muted"></p>
		<p>Nothing is received and Inventory keeps the stock.</p>
		<form method="post" action="kdispatchreceiver.php">
			<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
			<input type="hidden" name="action" value="cancel_dispatch">
			<input type="hidden" name="dl-Id" id="cancel-dispatch-id">
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Keep pending</button>
				<button class="cl-btn cl-btn-danger" type="submit">Cancel dispatch</button>
			</div>
		</form>
	</dialog>

	<script>
		const acceptModal = document.getElementById('accept-modal');
		const cancelModal = document.getElementById('cancel-modal');
		const receivedInput = document.getElementById('received-quantity');
		let dispatchedQuantity = 0;

		// Received vs dispatched, updated as the quantity is typed.
		function compareQuantities() {
			const received = Number.parseInt(receivedInput.value, 10);
			const valid = Number.isInteger(received) && received >= 0 && received <= dispatchedQuantity;
			const difference = valid ? dispatchedQuantity - received : null;
			const box = document.getElementById('compare-difference-box');
			const note = document.getElementById('compare-note');
			document.getElementById('compare-dispatched').textContent = dispatchedQuantity;
			document.getElementById('compare-received').textContent = valid ? received : '—';
			document.getElementById('compare-difference').textContent = difference === null ? '—' : (difference === 0 ? '0' : '−' + difference);
			box.className = difference === null ? '' : (difference === 0 ? 'is-match' : 'is-short');
			note.className = 'cl-alert compare-note ' + (difference === null ? 'cl-alert-danger' : (difference === 0 ? 'cl-alert-success' : 'cl-alert-warning'));
			if (difference === null) {
				note.textContent = 'Enter a quantity from 0 to ' + dispatchedQuantity + '.';
			} else if (difference === 0) {
				note.textContent = 'Everything dispatched was received.';
			} else if (received === 0) {
				note.textContent = 'Nothing was received: no stock is added and Inventory keeps all ' + dispatchedQuantity + '.';
			} else {
				note.textContent = 'Short by ' + difference + '. Only ' + received + ' is added to the kiosk stock; Inventory keeps the other ' + difference + '.';
			}
			document.getElementById('accept-submit').disabled = difference === null;
		}
		receivedInput.addEventListener('input', compareQuantities);

		document.querySelectorAll('.accept-button').forEach((button) => {
			button.addEventListener('click', () => {
				dispatchedQuantity = Number.parseInt(button.dataset.quantity, 10);
				document.getElementById('accept-dispatch-id').value = button.dataset.id;
				document.getElementById('accept-product').textContent = button.dataset.product;
				receivedInput.max = dispatchedQuantity;
				receivedInput.value = dispatchedQuantity;
				compareQuantities();
				acceptModal.showModal();
				receivedInput.select();
			});
		});
		document.querySelectorAll('.cancel-button').forEach((button) => {
			button.addEventListener('click', () => {
				document.getElementById('cancel-dispatch-id').value = button.dataset.id;
				document.getElementById('cancel-product').textContent = button.dataset.product;
				cancelModal.showModal();
			});
		});
		document.querySelectorAll('.close-modal').forEach((button) => {
			button.addEventListener('click', () => button.closest('.modal').close());
		});
	</script>
</body>
</html>
