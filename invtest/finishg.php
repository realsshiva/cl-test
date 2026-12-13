<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/history_log.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = '';
// A dispatch refused by dispatchlog.php comes back here with its reason.
if (isset($_SESSION['invtest_dispatch_error'])) {
	$error = (string)$_SESSION['invtest_dispatch_error'];
	unset($_SESSION['invtest_dispatch_error']);
}
$message = $_GET['message'] ?? '';
$canManageInventory = invtestCanManageInventory();
// The per-row Edit button is hidden for now: editing a batch's quantity or expiry by hand
// creates inconsistencies. The dialog and its handler below are kept; set this to true to show it again.
$showEditButton = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_finished_good') {
    invtestRequireStaff();
	$finishedGoodId = filter_var($_POST['fgm-Id'] ?? '', FILTER_VALIDATE_INT);
	$quantity = filter_var($_POST['fgm-QtyStock'] ?? '', FILTER_VALIDATE_INT);
	$expiryDate = trim((string)($_POST['fgm-ExpiryDate'] ?? ''));
	$dateHasExpectedFormat = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $expiryDate) === 1;
	$date = $dateHasExpectedFormat ? DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate) : false;
	$dateErrors = $date !== false ? DateTimeImmutable::getLastErrors() : false;
	$dateIsValid = $dateHasExpectedFormat
		&& $date !== false
		&& $date->format('Y-m-d') === $expiryDate
		&& ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));

	if ($finishedGoodId === false || $finishedGoodId < 1) {
		$error = 'Select a valid finished-goods record.';
	} elseif ($quantity === false || $quantity < 1 || $quantity > 32767) {
		$error = 'Quantity must be a whole number between 1 and 32767.';
	} elseif (!$dateIsValid) {
		$error = 'Enter a valid expiration date.';
	} else {
		$transactionStarted = false;
		try {
			$conn->begin_transaction();
			$transactionStarted = true;

			$lookup = $conn->prepare(
				'SELECT fg.`fgm-Status`,
				        (SELECT COALESCE(SUM(dl.`dl-QtyToSend`), 0)
				         FROM `m8-dispatch_log` dl
				         WHERE dl.`fgm-Id` = fg.`fgm-Id` AND dl.`dl-Status` = \'Pending\') AS `pending-qty`
				 FROM `m4-finishedgoods_master` fg
				 WHERE fg.`fgm-Id` = ? FOR UPDATE'
			);
			$lookup->bind_param('i', $finishedGoodId);
			$lookup->execute();
			$record = $lookup->get_result()->fetch_assoc();
			$lookup->close();

			if (!$record || $record['fgm-Status'] === 'Dispatched') {
				$conn->rollback();
				$transactionStarted = false;
				$error = 'This finished-goods record cannot be edited.';
			} elseif ($quantity < (int)$record['pending-qty']) {
				// Pending dispatches reserve these units until the POS accepts or cancels them.
				$conn->rollback();
				$transactionStarted = false;
				$error = 'Quantity cannot be lower than the ' . (int)$record['pending-qty']
					. ' unit(s) already in pending dispatches. Cancel those dispatches first.';
			} else {
				$update = $conn->prepare(
					'UPDATE `m4-finishedgoods_master`
					 SET `fgm-QtyStock` = ?, `fgm-ExpiryDate` = ?,
					     `fgm-Status` = CASE WHEN ? <= CURDATE() THEN \'Expired\' ELSE \'In-Stock\' END
					 WHERE `fgm-Id` = ? AND `fgm-Status` <> \'Dispatched\''
				);
				$update->bind_param('issi', $quantity, $expiryDate, $expiryDate, $finishedGoodId);
				$update->execute();
				$update->close();

				recordHistory($conn, null, null, null, $finishedGoodId, 'Edited Batch Quantity/Expiration Date', 'Finished Goods');
				$conn->commit();
				$transactionStarted = false;
				header('Location: finishg.php?message=updated');
				exit;
			}
		} catch (mysqli_sql_exception $exception) {
			if ($transactionStarted) {
				$conn->rollback();
			}
			$error = 'The finished-goods record could not be updated: ' . $exception->getMessage();
		}
	}
}

try {
	if ($canManageInventory) {
		$conn->query(
			'UPDATE `m4-finishedgoods_master`
			 SET `fgm-Status` = CASE WHEN `fgm-ExpiryDate` <= CURDATE() THEN \'Expired\' ELSE \'In-Stock\' END
			 WHERE `fgm-Status` <> \'Dispatched\' AND `fgm-QtyStock` > 0'
		);
	}
	$finishedGoods = $conn->query(
		'SELECT fg.`fgm-Id`, b.`prodbatch-Name`, r.`rec-PhotoPath`, fg.`fgm-QtyStock`, fg.`fgm-ExpiryDate`, fg.`fgm-Status`,
		        COALESCE(pd.`pending-qty`, 0) AS `pending-qty`,
		        fg.`fgm-QtyStock` - COALESCE(pd.`pending-qty`, 0) AS `available-qty`,
		        -- Where it can be dispatched: the same matches dispatchlog.php checks before logging.
		        (SELECT COUNT(*)
		         FROM `m10.1-product_information` p
		         JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
		         WHERE c.`reccat-Id` = r.`reccat-Id` AND p.`pti-Name` = r.`rec-Name`
		           AND p.`pti-Variant` <=> v.`recvar-Type`) AS `pos-matches`,
		        (SELECT COUNT(*) FROM `m13.3-cakefamily_variant` WHERE `recvar-Id` = b.`recvar-Id`)
		          + (SELECT COUNT(*) FROM `m13.6-custom_cake_variant` WHERE `recvar-Id` = b.`recvar-Id`) AS `kiosk-matches`
		 FROM `m4-finishedgoods_master` fg
		 JOIN `m33-production_log` pl ON pl.`prodlog-Id` = fg.`prodlog-Id`
		 JOIN `m3-production_batch` b ON b.`prodbatch-Id` = pl.`prodbatch-Id`
		 LEFT JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = b.`recvar-Id`
		 LEFT JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
		 LEFT JOIN (
		 	SELECT `fgm-Id`, SUM(`dl-QtyToSend`) AS `pending-qty`
		 	FROM `m8-dispatch_log`
		 	WHERE `dl-Status` = \'Pending\'
		 	GROUP BY `fgm-Id`
		 ) pd ON pd.`fgm-Id` = fg.`fgm-Id`
		 WHERE fg.`fgm-QtyStock` - COALESCE(pd.`pending-qty`, 0) > 0
		   AND fg.`fgm-ExpiryDate` > CURDATE()
		 ORDER BY fg.`fgm-ExpiryDate` ASC, fg.`fgm-Id` ASC'
	);
} catch (mysqli_sql_exception $exception) {
	http_response_code(500);
	die('Finished goods could not be loaded: ' . e($exception->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Finished Goods · CakeLab Inventory</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
	<style>
		.cl-table .cl-num { text-align: right; }
		.qty-cell { display: inline-flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 8px; }
		.actions { display: flex; flex-wrap: wrap; gap: 6px; }
		.dialog-title { margin: 0 0 16px; }
		.dispatch-options { display: grid; gap: 8px; }
		.dispatch-options[hidden], .dispatch-details[hidden], .dispatch-options [hidden] { display: none; }
		.cl-thumb-text { display: inline-flex; flex-direction: column; align-items: flex-start; gap: 4px; }
		.sold-at { display: inline-flex; flex-wrap: wrap; gap: 4px; font-weight: 500; }
	</style>
</head>
<body>
<?php include 'nav.php'; ?>
<main class="cl-main">
	<header class="cl-page-header">
		<div>
			<p class="cl-eyebrow">Inventory</p>
			<h1 class="cl-title">Finished Goods</h1>
			<p class="cl-subtitle">Finished goods in stock, soonest expiry first. <?php echo $showEditButton ? 'Edit a batch or dispatch it' : 'Dispatch a batch'; ?> to the POS or the kiosk.</p>
		</div>
	</header>
	<?php if ($error !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
	<?php if ($message === 'updated'): ?><div class="cl-alert cl-alert-success" role="status">Finished-goods record updated.</div><?php endif; ?>
	<?php if ($message === 'dispatch_logged'): ?><div class="cl-alert cl-alert-success" role="status">Dispatch recorded as Pending. Finished-goods stock has not been changed.</div><?php endif; ?>
	<div class="cl-table-wrap">
		<table class="cl-table">
			<thead><tr><th>Product</th><th class="cl-num">Quantity</th><th>Expiration date</th><th>Action</th></tr></thead>
			<tbody>
			<?php if ($finishedGoods->num_rows === 0): ?>
				<tr><td colspan="4" class="cl-empty"><strong>No finished goods</strong>No finished goods are currently in stock.</td></tr>
			<?php else: ?>
				<?php while ($finishedGood = $finishedGoods->fetch_assoc()): ?>
					<?php
					$soldAtPos = (int)$finishedGood['pos-matches'] > 0;
					$soldAtKiosk = (int)$finishedGood['kiosk-matches'] > 0;
					$soldAtTags = ($soldAtPos ? '<span class="cl-tag cl-tag-info">POS</span>' : '')
						. ($soldAtKiosk ? '<span class="cl-tag cl-tag-accent">Kiosk</span>' : '')
						. (!$soldAtPos && !$soldAtKiosk ? '<span class="cl-tag cl-tag-neutral">Not sold in the POS or kiosk</span>' : '');
					$canDispatch = $canManageInventory && ($soldAtPos || $soldAtKiosk);
					$dispatchBlockedTitle = !$canManageInventory
						? 'Only owners and admins can dispatch finished goods.'
						: 'Neither the POS nor the kiosk sells this product, so it cannot be dispatched.';
					?>
					<tr>
						<td class="cl-strong"><?php echo invtestRecipeThumbName($finishedGood['rec-PhotoPath'] ?? null, (string)$finishedGood['prodbatch-Name'], '<span class="sold-at" aria-label="Sold at">' . $soldAtTags . '</span>'); ?></td>
						<td class="cl-num">
							<span class="qty-cell">
								<?php if ((int)$finishedGood['pending-qty'] > 0): ?>
									<span class="cl-tag cl-tag-warning" title="Dispatched, awaiting confirmation"><?php echo e($finishedGood['pending-qty']); ?> pending</span>
								<?php endif; ?>
								<?php echo e($finishedGood['available-qty']); ?>
							</span>
						</td>
						<td><?php echo e($finishedGood['fgm-ExpiryDate']); ?></td>
						<td>
							<div class="actions">
								<?php if ($showEditButton): ?>
								<button class="cl-btn cl-btn-secondary cl-btn-sm edit-button" type="button"
									<?php echo $canManageInventory ? '' : 'disabled title="Only owners and admins can edit finished goods."'; ?>
									data-id="<?php echo e($finishedGood['fgm-Id']); ?>"
									data-product="<?php echo e($finishedGood['prodbatch-Name']); ?>"
									data-quantity="<?php echo e($finishedGood['fgm-QtyStock']); ?>"
									data-expiry="<?php echo e($finishedGood['fgm-ExpiryDate']); ?>">Edit</button>
								<?php endif; ?>
								<button class="cl-btn cl-btn-secondary cl-btn-sm dispatch-button" type="button"
									<?php echo $canDispatch ? '' : 'disabled title="' . e($dispatchBlockedTitle) . '"'; ?>
									data-id="<?php echo e($finishedGood['fgm-Id']); ?>"
									data-product="<?php echo e($finishedGood['prodbatch-Name']); ?>"
									data-quantity="<?php echo e($finishedGood['available-qty']); ?>"
									data-pos="<?php echo $soldAtPos ? '1' : '0'; ?>"
									data-kiosk="<?php echo $soldAtKiosk ? '1' : '0'; ?>"><?php echo clIcon('truck'); ?> Dispatch</button>
							</div>
						</td>
					</tr>
				<?php endwhile; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
</main>

<dialog class="cl-dialog modal" id="edit-modal" aria-labelledby="edit-title">
	<h2 id="edit-title" class="dialog-title">Edit finished goods</h2>
	<form method="post" action="finishg.php">
		<input type="hidden" name="action" value="update_finished_good">
		<input type="hidden" name="fgm-Id" id="edit-fgm-id">
		<p id="edit-product" class="cl-muted"></p>
		<div class="cl-field">
			<label for="edit-quantity">Quantity</label>
			<input id="edit-quantity" name="fgm-QtyStock" type="number" min="1" max="32767" step="1" required>
		</div>
		<div class="cl-field">
			<label for="edit-expiry">Expiration date</label>
			<input id="edit-expiry" name="fgm-ExpiryDate" type="date" required>
		</div>
		<div class="cl-dialog-actions">
			<button class="cl-btn cl-btn-secondary close-modal" type="button">Cancel</button>
			<button class="cl-btn cl-btn-primary" type="submit" <?php echo $canManageInventory ? '' : 'disabled'; ?>>Save</button>
		</div>
	</form>
</dialog>

<dialog class="cl-dialog modal" id="dispatch-modal" aria-labelledby="dispatch-title">
	<h2 id="dispatch-title" class="dialog-title">Choose dispatch destination</h2>
	<form method="post" action="dispatchlog.php">
		<input type="hidden" name="fgm-Id" id="dispatch-fgm-id">
		<input type="hidden" name="dispatch-Channel" id="dispatch-channel">
		<div class="dispatch-options" id="dispatch-options">
			<button class="cl-btn cl-btn-primary" id="choose-retail" type="button">For Retail</button>
			<button class="cl-btn cl-btn-secondary" id="choose-kiosk" type="button">For Kiosk Order</button>
			<button class="cl-btn cl-btn-ghost close-modal" type="button">Cancel</button>
		</div>
		<div class="dispatch-details" id="dispatch-details" hidden>
			<p id="dispatch-product" class="cl-muted"></p>
			<p>Available quantity: <strong id="dispatch-available"></strong></p>
			<div class="cl-field">
				<label for="dispatch-quantity">Quantity to dispatch</label>
				<input id="dispatch-quantity" name="dispatch-Qty" type="number" min="1" step="1" required>
			</div>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-ghost" id="back-to-destinations" type="button">Back</button>
				<button class="cl-btn cl-btn-secondary close-modal" type="button">Cancel</button>
				<button class="cl-btn cl-btn-primary" type="submit" <?php echo $canManageInventory ? '' : 'disabled'; ?>>Confirm</button>
			</div>
		</div>
	</form>
</dialog>

<script>
	const editModal = document.getElementById('edit-modal');
	document.querySelectorAll('.edit-button').forEach((button) => {
		button.addEventListener('click', () => {
			document.getElementById('edit-fgm-id').value = button.dataset.id;
			document.getElementById('edit-product').textContent = button.dataset.product;
			document.getElementById('edit-quantity').value = button.dataset.quantity;
			document.getElementById('edit-expiry').value = button.dataset.expiry;
			editModal.showModal();
		});
	});
	const dispatchModal = document.getElementById('dispatch-modal');
	const dispatchTitle = document.getElementById('dispatch-title');
	const dispatchOptions = document.getElementById('dispatch-options');
	const dispatchDetails = document.getElementById('dispatch-details');
	// Both destinations only log a Pending dispatch: stock is deducted when it is received
	// (POS-Retail in the POS, POS-Kiosk in the kiosk's Dispatch Receiving page).
	function chooseDestination(channel, title) {
		document.getElementById('dispatch-channel').value = channel;
		dispatchOptions.hidden = true;
		dispatchDetails.hidden = false;
		dispatchTitle.textContent = title;
		document.getElementById('dispatch-quantity').focus();
	}
	document.getElementById('choose-retail').addEventListener('click', () => chooseDestination('POS-Retail', 'Dispatch to PoS-Retail'));
	document.getElementById('choose-kiosk').addEventListener('click', () => chooseDestination('POS-Kiosk', 'Dispatch to PoS-Kiosk'));
	document.getElementById('back-to-destinations').addEventListener('click', () => {
		document.getElementById('dispatch-channel').value = '';
		dispatchDetails.hidden = true;
		dispatchOptions.hidden = false;
		dispatchTitle.textContent = 'Choose dispatch destination';
	});
	document.querySelectorAll('.dispatch-button').forEach((button) => {
		button.addEventListener('click', () => {
			const availableQuantity = button.dataset.quantity;
			document.getElementById('dispatch-fgm-id').value = button.dataset.id;
			document.getElementById('dispatch-product').textContent = button.dataset.product;
			document.getElementById('dispatch-available').textContent = availableQuantity;
			const quantityInput = document.getElementById('dispatch-quantity');
			quantityInput.max = availableQuantity;
			quantityInput.value = '';
			document.getElementById('dispatch-channel').value = '';
			// Offer only the destinations that sell this product.
			const retailButton = document.getElementById('choose-retail');
			const kioskButton = document.getElementById('choose-kiosk');
			retailButton.hidden = button.dataset.pos !== '1';
			kioskButton.hidden = button.dataset.kiosk !== '1';
			dispatchOptions.hidden = false;
			dispatchDetails.hidden = true;
			dispatchTitle.textContent = 'Choose dispatch destination';
			dispatchModal.showModal();
			(retailButton.hidden ? kioskButton : retailButton).focus();
		});
	});
	document.querySelectorAll('.close-modal').forEach((button) => {
		button.addEventListener('click', () => button.closest('.modal').close());
	});
	// Clicking the backdrop (outside the dialog box) closes it, as the old overlay did.
	[editModal, dispatchModal].forEach((dialog) => {
		dialog.addEventListener('click', (event) => {
			const box = dialog.getBoundingClientRect();
			const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
			if (event.target === dialog && outside) dialog.close();
		});
	});
</script>
</body>
</html>
