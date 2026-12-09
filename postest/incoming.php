<?php
require_once __DIR__ . '/pos_shift_helpers.php';
posRequireLogin();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = '';
$messageInput = $_GET['message'] ?? '';
$message = is_string($messageInput) ? $messageInput : '';
$embedded = ($_GET['embedded'] ?? '') === '1';
$csrfToken = posCsrfToken();
$managerUserId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$actionInput = $_POST['action'] ?? '';
	$dispatchIdInput = $_POST['dl-Id'] ?? '';
	$receivedInput = $_POST['dr-ReceivedQty'] ?? '';
	$action = is_string($actionInput) ? $actionInput : '';
	if ($action === 'accept_dispatch' && (posIsOwner() || posIsManager())) {
		$managerUserId = (int)($_SESSION['pos_user_id'] ?? 0);
	}
	$dispatchId = is_string($dispatchIdInput)
		? filter_var($dispatchIdInput, FILTER_VALIDATE_INT)
		: false;

	$submittedToken = $_POST['csrf_token'] ?? '';
	if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
		http_response_code(400);
		$error = 'This form expired. Reload the page and try again.';
	} elseif (!in_array($action, ['accept_dispatch', 'cancel_dispatch'], true)) {
		$error = 'Choose a valid dispatch action.';
	} elseif ($dispatchId === false || $dispatchId < 1) {
		$error = 'Select a valid dispatch record.';
	} elseif ($action === 'accept_dispatch'
		&& (!is_string($receivedInput)
			|| ($receivedQuantity = filter_var($receivedInput, FILTER_VALIDATE_INT)) === false
			|| $receivedQuantity < 0)) {
		$error = 'Received quantity must be a whole number greater than or equal to zero.';
	} elseif ($action === 'accept_dispatch' && posIsCashier()
		&& ($managerUserId = posManagerAccountId($_POST['manager_username'] ?? null, $_POST['manager_password'] ?? null)) === null) {
		http_response_code(403);
		$error = 'Valid active Retail Manager credentials are required to receive a dispatch.';
	} else {
		$dispatchShiftId = posIsCashier() ? posRequireActiveShift() : null;
		$transactionStarted = false;
		try {
			$conn->begin_transaction();
			$transactionStarted = true;
			if ($dispatchShiftId !== null) {
				$shiftGuard = $conn->prepare(
					'SELECT `sxm-shiftId` FROM `m16_shift_xmaster`
					 WHERE `sxm-shiftId` = ? AND `ua-userID` = ?
					   AND LOWER(`sxm-status`) = \'open\'
					 FOR UPDATE'
				);
				$actorUserId = (int)$_SESSION['pos_user_id'];
				$shiftGuard->bind_param('ii', $dispatchShiftId, $actorUserId);
				$shiftGuard->execute();
				$activeShift = $shiftGuard->get_result()->fetch_assoc();
				$shiftGuard->close();
				if (!$activeShift) {
					throw new RuntimeException('The cashier shift has closed. Reload and try again.');
				}
			}

			$dispatchLookup = $conn->prepare(
				'SELECT dl.`fgm-Id`, dl.`dl-QtyToSend`, dl.`rec-Id`,
				        dl.`dl-RecipeVariant`, r.`rec-Name`, r.`reccat-Id`,
				        v.`recvar-Type`
				 FROM `m8-dispatch_log` dl
				 JOIN `m22-recipe_master` r ON r.`rec-Id` = dl.`rec-Id`
				 LEFT JOIN `m222-recipe_variant3` v
				   ON v.`recvar-Id` = dl.`dl-RecipeVariant` AND v.`rec-Id` = dl.`rec-Id`
				 WHERE dl.`dl-Id` = ? AND dl.`dl-Status` = \'Pending\'
				   AND dl.`dl-Channel` = \'POS-Retail\'
				 FOR UPDATE'
			);
			$dispatchLookup->bind_param('i', $dispatchId);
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

				if (!$finishedGood) {
					$error = 'The finished-goods record for this dispatch could not be found.';
				} elseif ($action === 'accept_dispatch' && $receivedQuantity > $targetQuantity) {
					$error = 'Received quantity cannot exceed the dispatched target of ' . $targetQuantity . '.';
				} elseif ($action === 'accept_dispatch'
					&& $receivedQuantity > (int)$finishedGood['fgm-QtyStock']) {
					$error = 'There is not enough finished-goods stock to deduct the received quantity.';
				} else {
					$productId = null;
					if ($action === 'accept_dispatch' && $receivedQuantity > 0) {
						if ($dispatch['dl-RecipeVariant'] !== null && $dispatch['recvar-Type'] === null) {
							$error = 'The recipe variant for this dispatch could not be found.';
						} else {
							$productLookup = $conn->prepare(
								'SELECT p.`pti-Id`
								 FROM `m10.1-product_information` p
								 JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
								 WHERE c.`reccat-Id` = ?
								   AND p.`pti-Name` = ?
								   AND p.`pti-Variant` <=> ?
								 FOR UPDATE'
							);
							$recipeCategoryId = (string)$dispatch['reccat-Id'];
							$productName = (string)$dispatch['rec-Name'];
							$productVariant = $dispatch['recvar-Type'];
							$productLookup->bind_param('sss', $recipeCategoryId, $productName, $productVariant);
							$productLookup->execute();
							$productResult = $productLookup->get_result();
							if ($productResult->num_rows === 0) {
								$error = 'No POS product matches this recipe and variant. Add it under the matching product category before receiving this dispatch.';
							} elseif ($productResult->num_rows > 1) {
								$error = 'Multiple POS products match this recipe and variant. Resolve the duplicate products before receiving this dispatch.';
							} else {
								$product = $productResult->fetch_assoc();
								$productId = (int)$product['pti-Id'];
							}
							$productLookup->close();
						}
					}

					if ($error === '') {
						$status = $action === 'accept_dispatch' ? 'Received' : 'Cancelled';
						$recordQuantity = $action === 'accept_dispatch' ? $receivedQuantity : 0;
						$recordInsert = $conn->prepare(
							'INSERT INTO `m9-dispatch_record`
							 (`dl-Id`, `sxm-shiftId`, `ua-managerUserId`, `dr-Timestamp`,
							  `dr-ReceivedQty`, `dr-ExpiryDate`, `dr-Status`)
							 VALUES (?, ?, ?, CURRENT_TIMESTAMP, ?, ?, ?)'
						);
						$expiryDate = (string)$finishedGood['fgm-ExpiryDate'];
						$recordInsert->bind_param(
							'iiiiss',
							$dispatchId,
							$dispatchShiftId,
							$managerUserId,
							$recordQuantity,
							$expiryDate,
							$status
						);
						$recordInsert->execute();
						$recordInsert->close();

						if ($action === 'accept_dispatch' && $receivedQuantity > 0) {
							$stockUpdate = $conn->prepare(
								'UPDATE `m4-finishedgoods_master`
								 SET `fgm-QtyStock` = `fgm-QtyStock` - ?
								 WHERE `fgm-Id` = ? AND `fgm-QtyStock` >= ?'
							);
							$stockUpdate->bind_param('iii', $receivedQuantity, $finishedGoodId, $receivedQuantity);
							$stockUpdate->execute();
							if ($stockUpdate->affected_rows !== 1) {
								$stockUpdate->close();
								throw new RuntimeException('Finished-goods stock changed before the receipt could be applied.');
							}
							$stockUpdate->close();

							$productStockInsert = $conn->prepare(
								'INSERT INTO `m10.2-product_stock`
								 (`pti-Id`, `sxm-shiftId`, `ua-managerUserId`,
								  `pts-Quantity`, `pts-Expiry`)
								 VALUES (?, ?, ?, ?, ?)'
							);
							$productStockInsert->bind_param(
								'iiiis',
								$productId,
								$dispatchShiftId,
								$managerUserId,
								$receivedQuantity,
								$expiryDate
							);
							$productStockInsert->execute();
							$productStockInsert->close();
						}

						$dispatchUpdate = $conn->prepare(
							'UPDATE `m8-dispatch_log`
							 SET `dl-Received` = ?, `dl-Status` = ?
							 WHERE `dl-Id` = ? AND `dl-Status` = \'Pending\''
						);
						$dispatchUpdate->bind_param('isi', $recordQuantity, $status, $dispatchId);
						$dispatchUpdate->execute();
						if ($dispatchUpdate->affected_rows !== 1) {
							$dispatchUpdate->close();
							throw new RuntimeException('The dispatch status changed before it could be confirmed.');
						}
						$dispatchUpdate->close();

						$conn->commit();
						$transactionStarted = false;
						$redirectQuery = 'message=' . rawurlencode(strtolower($status));
						if ($embedded) {
							$redirectQuery .= '&embedded=1';
						}
						header('Location: incoming.php?' . $redirectQuery);
						exit;
					}
				}
			}

			$conn->rollback();
			$transactionStarted = false;
		} catch (mysqli_sql_exception | RuntimeException $exception) {
			if ($transactionStarted) {
				$conn->rollback();
			}
			$error = 'The dispatch could not be updated: ' . $exception->getMessage();
		}
	}
}

try {
	$pendingDispatches = $conn->query(
		'SELECT dl.`dl-Id`, dl.`dl-Timestamp`, dl.`dl-QtyToSend`,
		        r.`rec-Name`, v.`recvar-Type`, fg.`fgm-ExpiryDate`
		 FROM `m8-dispatch_log` dl
		 JOIN `m22-recipe_master` r ON r.`rec-Id` = dl.`rec-Id`
		 LEFT JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = dl.`dl-RecipeVariant`
		 JOIN `m4-finishedgoods_master` fg ON fg.`fgm-Id` = dl.`fgm-Id`
		 WHERE dl.`dl-Status` = \'Pending\' AND dl.`dl-Channel` = \'POS-Retail\'
		 ORDER BY dl.`dl-Timestamp` DESC, dl.`dl-Id` DESC'
	);
} catch (mysqli_sql_exception $exception) {
	http_response_code(500);
	die('Pending dispatches could not be loaded: ' . e($exception->getMessage()));
}

$successMessages = [
	'received' => 'Dispatch receipt confirmed. Finished-goods stock was deducted and the received batch was added to POS inventory.',
	'cancelled' => 'Dispatch cancelled. Finished-goods stock was not changed.',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Incoming Dispatches · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.actions { display: flex; flex-wrap: wrap; gap: 6px; }
		.dispatch-target { margin: 0 0 4px; }
	</style>
</head>
<body<?= $embedded ? ' class="cl-embedded"' : '' ?>>
	<?php if (!$embedded): ?>
		<?php include __DIR__ . '/pos_nav.php'; ?>
	<?php endif; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Supply</p>
				<h1 class="cl-title">Incoming Dispatches</h1>
				<p class="cl-subtitle">Dispatches from the kitchen waiting to be received at this branch.</p>
			</div>
			<div class="cl-page-actions">
				<a class="cl-btn cl-btn-secondary" href="<?= $embedded ? 'records.php?view=dispatches" target="_top' : 'dprecords.php' ?>"><?= clIcon('history') ?>Dispatch records</a>
			</div>
		</header>
		<?php if ($error !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
		<?php if (isset($successMessages[$message])): ?><div class="cl-alert cl-alert-success" role="status"><?php echo e($successMessages[$message]); ?></div><?php endif; ?>
		<div class="cl-table-wrap">
			<table class="cl-table">
				<thead>
					<tr>
						<th>Timestamp</th>
						<th>Product name</th>
						<th>Product variant</th>
						<th class="cl-num">Quantity</th>
						<th>Expiration date</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
				<?php if ($pendingDispatches->num_rows === 0): ?>
					<tr><td colspan="6" class="cl-empty"><strong>No pending dispatches</strong>New dispatches from the kitchen will appear here.</td></tr>
				<?php else: ?>
					<?php while ($dispatch = $pendingDispatches->fetch_assoc()): ?>
						<tr>
							<td class="cl-muted"><?php echo e($dispatch['dl-Timestamp']); ?></td>
							<td class="cl-strong"><?php echo e($dispatch['rec-Name']); ?></td>
							<td><?php echo e($dispatch['recvar-Type'] ?? 'Unknown variant'); ?></td>
							<td class="cl-num"><?php echo e($dispatch['dl-QtyToSend']); ?></td>
							<td><?php echo e($dispatch['fgm-ExpiryDate']); ?></td>
							<td>
								<div class="actions">
									<button class="cl-btn cl-btn-primary cl-btn-sm accept-button" type="button"
										data-id="<?php echo e($dispatch['dl-Id']); ?>"
										data-product="<?php echo e($dispatch['rec-Name']); ?>"
										data-variant="<?php echo e($dispatch['recvar-Type'] ?? 'Unknown variant'); ?>"
										data-quantity="<?php echo e($dispatch['dl-QtyToSend']); ?>">Accept</button>
									<button class="cl-btn cl-btn-danger-outline cl-btn-sm cancel-button" type="button"
										data-id="<?php echo e($dispatch['dl-Id']); ?>"
										data-product="<?php echo e($dispatch['rec-Name']); ?>"
										data-variant="<?php echo e($dispatch['recvar-Type'] ?? 'Unknown variant'); ?>">Cancel</button>
								</div>
							</td>
						</tr>
					<?php endwhile; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
	</main>

	<dialog class="cl-dialog modal" id="accept-modal" aria-labelledby="accept-title">
		<h2 id="accept-title">Confirm received dispatch</h2>
		<p id="accept-product" class="cl-muted"></p>
		<p class="dispatch-target">Dispatched quantity: <strong id="accept-target"></strong></p>
		<form method="post" action="incoming.php<?php echo $embedded ? '?embedded=1' : ''; ?>">
			<input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
			<input type="hidden" name="action" value="accept_dispatch">
			<input type="hidden" name="dl-Id" id="accept-dispatch-id">
			<div class="cl-field">
				<label for="received-quantity">Received quantity</label>
				<input id="received-quantity" name="dr-ReceivedQty" type="number" min="0" step="1" required>
			</div>
			<?php if (posIsCashier()): ?>
				<div class="cl-field">
					<label for="accept-manager-username">Retail Manager username</label>
					<input id="accept-manager-username" name="manager_username" autocomplete="username" required>
				</div>
				<div class="cl-field">
					<label for="accept-manager-password">Retail Manager password</label>
					<input id="accept-manager-password" name="manager_password" type="password" autocomplete="current-password" required>
				</div>
			<?php endif; ?>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Cancel</button>
				<button class="cl-btn cl-btn-primary" type="submit">Confirm</button>
			</div>
		</form>
	</dialog>

	<dialog class="cl-dialog modal" id="cancel-modal" aria-labelledby="cancel-title">
		<h2 id="cancel-title">Cancel this dispatch?</h2>
		<p id="cancel-product" class="cl-muted"></p>
		<form method="post" action="incoming.php<?php echo $embedded ? '?embedded=1' : ''; ?>">
			<input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
			<input type="hidden" name="action" value="cancel_dispatch">
			<input type="hidden" name="dl-Id" id="cancel-dispatch-id">
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Keep pending</button>
				<button class="cl-btn cl-btn-danger" type="submit">Confirm cancel</button>
			</div>
		</form>
	</dialog>
	<script>
		const acceptModal = document.getElementById('accept-modal');
		const cancelModal = document.getElementById('cancel-modal');
		document.querySelectorAll('.accept-button').forEach((button) => {
			button.addEventListener('click', () => {
				const quantity = button.dataset.quantity;
				document.getElementById('accept-dispatch-id').value = button.dataset.id;
				document.getElementById('accept-product').textContent =
					button.dataset.product + ' — ' + button.dataset.variant;
				document.getElementById('accept-target').textContent = quantity;
				const receivedInput = document.getElementById('received-quantity');
				receivedInput.max = quantity;
				receivedInput.value = quantity;
				acceptModal.showModal();
				receivedInput.focus();
			});
		});
		document.querySelectorAll('.cancel-button').forEach((button) => {
			button.addEventListener('click', () => {
				document.getElementById('cancel-dispatch-id').value = button.dataset.id;
				document.getElementById('cancel-product').textContent =
					button.dataset.product + ' — ' + button.dataset.variant;
				cancelModal.showModal();
			});
		});
		document.querySelectorAll('.close-modal').forEach((button) => {
			button.addEventListener('click', () => button.closest('.modal').close());
		});
		document.querySelectorAll('.modal').forEach((modal) => {
			modal.addEventListener('click', (event) => {
				// A click on the backdrop lands on the dialog itself, outside its box.
				if (event.target !== modal) return;
				const box = modal.getBoundingClientRect();
				if (event.clientX < box.left || event.clientX > box.right
					|| event.clientY < box.top || event.clientY > box.bottom) modal.close();
			});
		});
	</script>
</body>
</html>