<?php
require_once __DIR__ . '/pos_shift_helpers.php';
posRequireLogin();
require_once __DIR__ . '/product_stock_helpers.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$productIdInput = $_GET['pti-Id'] ?? '';
$embedded = ($_GET['embedded'] ?? '') === '1';
$productId = is_string($productIdInput)
	? filter_var($productIdInput, FILTER_VALIDATE_INT)
	: false;

if ($productId === false || $productId < 1) {
	http_response_code(400);
	exit('A valid product is required.');
}

$productQuery = $conn->prepare(
	'SELECT p.`pti-Id`, p.`pti-Name`, p.`pti-Variant`, p.`pti-Price`, p.`pti-Photo`,
	        p.`ptc-Id`, c.`ptc-Category`, p.`pti-CutFrom`, p.`pti-CutYield`,
	        whole.`pti-Name` AS `whole-Name`, whole.`pti-Variant` AS `whole-Variant`, whole.`pti-Price` AS `whole-Price`,
	        slice.`pti-Id` AS `slice-Id`, slice.`pti-Name` AS `slice-Name`, slice.`pti-Variant` AS `slice-Variant`,
	        slice.`pti-Price` AS `slice-Price`, slice.`pti-CutYield` AS `slice-Yield`,
	        NOT EXISTS (
	            SELECT 1
	            FROM `m22-recipe_master` r
	            LEFT JOIN `m222-recipe_variant3` v ON v.`rec-Id` = r.`rec-Id`
	            WHERE r.`reccat-Id` = c.`reccat-Id`
	              AND r.`rec-Name` = p.`pti-Name`
	              AND (
	                  (v.`recvar-Id` IS NULL AND p.`pti-Variant` IS NULL)
	                  OR v.`recvar-Type` <=> p.`pti-Variant`
	              )
	        ) AS `is-external`
	 FROM `m10.1-product_information` p
	 LEFT JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
	 LEFT JOIN `m10.1-product_information` whole ON whole.`pti-Id` = p.`pti-CutFrom`
	 LEFT JOIN `m10.1-product_information` slice ON slice.`pti-CutFrom` = p.`pti-Id`
	 WHERE p.`pti-Id` = ?
	 LIMIT 1'
);
$productQuery->bind_param('i', $productId);
$productQuery->execute();
$product = $productQuery->get_result()->fetch_assoc();
$productQuery->close();

if (!$product) {
	http_response_code(404);
	exit('Product not found.');
}

$error = '';
$stockQuantityInput = '';
$stockExpiryInput = '';
$openStockDialog = false;
$stockAdded = ($_GET['stock-added'] ?? '') === '1';
$canAddStock = (bool)$product['is-external'];
$managerUserId = posIsOwner() || posIsManager()
	? (int)($_SESSION['pos_user_id'] ?? 0)
	: null;
$actorShiftId = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$actionInput = $_POST['action'] ?? '';
	$quantityInput = $_POST['pts-Quantity'] ?? '';
	$expiryInput = $_POST['pts-Expiry'] ?? '';
	$submittedToken = $_POST['csrf_token'] ?? '';
	$action = is_string($actionInput) ? $actionInput : '';
	$stockQuantityInput = is_string($quantityInput) ? trim($quantityInput) : '';
	$stockExpiryInput = is_string($expiryInput) ? trim($expiryInput) : '';
	$openStockDialog = true;

	if (!is_string($submittedToken) || !hash_equals(posCsrfToken(), $submittedToken)) {
		http_response_code(400);
		$error = 'This form expired. Reload the page and try again.';
	} elseif ($action !== 'add_stock') {
		$error = 'Choose a valid stock action.';
	} elseif (!$canAddStock) {
		http_response_code(403);
		$error = 'Stock can only be added manually for external POS products.';
	} elseif (posIsCashier()
		&& ($managerUserId = posManagerAccountId($_POST['manager_username'] ?? null, $_POST['manager_password'] ?? null)) === null) {
		http_response_code(403);
		$error = 'Valid active Retail Manager credentials are required to add stock.';
	} else {
		if (posIsCashier()) {
			$actorShiftId = posRequireActiveShift();
		}
		$quantity = filter_var(
			$stockQuantityInput,
			FILTER_VALIDATE_INT,
			['options' => ['min_range' => 1, 'max_range' => 2147483647]]
		);
		if ($quantity === false) {
			$error = 'Quantity must be a whole number greater than zero.';
		} else {
			$expiryDate = DateTimeImmutable::createFromFormat('!Y-m-d', $stockExpiryInput);
			$dateErrors = DateTimeImmutable::getLastErrors();
			if ($expiryDate === false
				|| $expiryDate->format('Y-m-d') !== $stockExpiryInput
				|| ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
				|| $expiryDate <= new DateTimeImmutable('today')) {
				$error = 'Enter a valid expiration date after today.';
			} else {
				$stockTransactionStarted = false;
				try {
					$conn->begin_transaction();
					$stockTransactionStarted = true;
					if ($actorShiftId !== null) {
						$shiftGuard = $conn->prepare(
							'SELECT `sxm-shiftId` FROM `m16_shift_xmaster`
							 WHERE `sxm-shiftId` = ? AND `ua-userID` = ?
							   AND LOWER(`sxm-status`) = \'open\'
							 FOR UPDATE'
						);
						$actorUserId = (int)$_SESSION['pos_user_id'];
						$shiftGuard->bind_param('ii', $actorShiftId, $actorUserId);
						$shiftGuard->execute();
						$activeShift = $shiftGuard->get_result()->fetch_assoc();
						$shiftGuard->close();
						if (!$activeShift) {
							throw new RuntimeException('The cashier shift has closed. Reload the product page and try again.');
						}
					}
					$stockInsert = $conn->prepare(
						'INSERT INTO `m10.2-product_stock`
						 (`pti-Id`, `sxm-shiftId`, `ua-managerUserId`, `pts-Quantity`, `pts-Expiry`)
						 VALUES (?, ?, ?, ?, ?)'
					);
					$stockQuantityExpiry = $expiryDate->format('Y-m-d');
					$stockInsert->bind_param(
						'iiiis',
						$productId,
						$actorShiftId,
						$managerUserId,
						$quantity,
						$stockQuantityExpiry
					);
					$stockInsert->execute();
					$stockInsert->close();
					$conn->commit();
					$stockTransactionStarted = false;

					$redirect = 'pinfo.php?pti-Id=' . rawurlencode((string)$productId) . '&stock-added=1';
					if ($embedded) {
						$redirect .= '&embedded=1';
					}
					header('Location: ' . $redirect);
					exit;
				} catch (mysqli_sql_exception | RuntimeException $exception) {
					if ($stockTransactionStarted) {
						$conn->rollback();
					}
					$error = 'Stock could not be saved: ' . $exception->getMessage();
				}
			}
		}
	}
}

try {
	recordExpiredProductStock($conn, (int)$productId);
	$stockQuery = $conn->prepare(
		'SELECT stock.`pts-Id`, stock.`pts-Quantity`, stock.`pts-Expiry`, stock.`pts-CutFromId`, stock.`pts-CutAt`,
		        COALESCE(cashier.`ua-fullName`, \'Not recorded\') AS `cashierName`,
		        COALESCE(manager.`ua-fullName`, \'Not recorded\') AS `managerName`,
		        \'In Stock\' AS `stock-status`
		 FROM `m10.2-product_stock` stock
		 LEFT JOIN `m16_shift_xmaster` shift ON shift.`sxm-shiftId` = stock.`sxm-shiftId`
		 LEFT JOIN `m15-user_account` cashier ON cashier.`ua-userID` = shift.`ua-userID`
		 LEFT JOIN `m15-user_account` manager ON manager.`ua-userID` = stock.`ua-managerUserId`
		 WHERE stock.`pti-Id` = ?
		   AND (stock.`pts-Expiry` IS NULL OR stock.`pts-Expiry` > CURDATE())
		   AND stock.`pts-Quantity` > 0
		 ORDER BY stock.`pts-Expiry` IS NULL, stock.`pts-Expiry` ASC, stock.`pts-Id` DESC'
	);
	$stockQuery->bind_param('i', $productId);
	$stockQuery->execute();
	$stockResult = $stockQuery->get_result();

	// Whole cakes in stock that slices can still be cut from.
	$isSlice = $product['pti-CutFrom'] !== null && (int)$product['pti-CutYield'] > 0;
	$wholeCakesToCut = 0;
	if ($isSlice) {
		$wholeQuery = $conn->prepare(
			'SELECT COALESCE(SUM(`pts-Quantity`), 0) AS `whole`
			 FROM `m10.2-product_stock`
			 WHERE `pti-Id` = ? AND (`pts-Expiry` IS NULL OR `pts-Expiry` > CURDATE()) AND `pts-Quantity` > 0'
		);
		$wholeProductId = (int)$product['pti-CutFrom'];
		$wholeQuery->bind_param('i', $wholeProductId);
		$wholeQuery->execute();
		$wholeCakesToCut = (int)$wholeQuery->get_result()->fetch_assoc()['whole'];
		$wholeQuery->close();
	}
} catch (mysqli_sql_exception | RuntimeException $exception) {
	http_response_code(500);
	die('Product stock could not be loaded: ' . e($exception->getMessage()));
}

$categoryUrl = $product['ptc-Id'] !== null
	? 'pmaster.php?ptc-Id=' . rawurlencode((string)$product['ptc-Id']) . '&view=inventory' . ($embedded ? '&embedded=1' : '')
	: 'inventory.php' . ($embedded ? '?embedded=1' : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php echo e($product['pti-Name']); ?> Stock · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.product-facts { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 8px 0 0; color: var(--cl-muted); }
		.product-facts strong { color: var(--cl-text-2); font-weight: 600; }
		.product-heading { display: flex; align-items: center; gap: 18px; min-width: 0; }
		.product-hero { flex: 0 0 auto; width: 132px; aspect-ratio: 4 / 3; border-radius: var(--cl-radius, 12px); object-fit: cover; background: var(--cl-surface-2); border: 1px solid var(--cl-border); display: grid; place-items: center; color: var(--cl-faint); }
		.product-hero .cl-icon { width: 34px; height: 34px; }
		@media (max-width: 640px) { .product-heading { align-items: flex-start; } .product-hero { width: 88px; } }
		.inline-stock-form .cl-field { min-width: 170px; }
	</style>
</head>
<body<?= $embedded ? ' class="cl-embedded"' : '' ?>>
	<?php if (!$embedded): ?>
		<?php include __DIR__ . '/pos_nav.php'; ?>
	<?php endif; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div class="product-heading">
				<?php $productPhoto = clPhotoUrl($product['pti-Photo'] ?? null); ?>
				<?php if ($productPhoto !== ''): ?>
					<img class="product-hero" src="<?= e($productPhoto) ?>" alt="">
				<?php else: ?>
					<span class="product-hero" aria-hidden="true"><?= clIcon('box') ?></span>
				<?php endif; ?>
			<div>
				<?= clCrumbs([
					['Product categories', 'pcat.php?view=inventory' . ($embedded ? '&embedded=1' : '')],
					[$product['ptc-Category'] ?? 'Uncategorized', $categoryUrl],
					[$product['pti-Name']],
				]) ?>
				<h1 class="cl-title"><?php echo e($product['pti-Name']); ?></h1>
				<p class="product-facts">
					<?php if ($product['pti-Variant'] !== null && $product['pti-Variant'] !== ''): ?>
						<span><strong>Variant:</strong> <?php echo e($product['pti-Variant']); ?></span>
					<?php endif; ?>
					<span><strong>Category:</strong> <?php echo e($product['ptc-Category'] ?? 'Uncategorized'); ?></span>
					<span><strong>Price:</strong> ₱<?php echo e(number_format((float)$product['pti-Price'], 2)); ?></span>
				</p>
				<?php if ($isSlice): ?>
					<p class="product-facts">
						<span><strong>Cut from:</strong>
							<a href="pinfo.php?pti-Id=<?= (int)$product['pti-CutFrom'] ?><?= $embedded ? '&amp;embedded=1' : '' ?>"><?= e(trim($product['whole-Name'] . ' ' . ($product['whole-Variant'] ?? ''))) ?></a>,
							<?= (int)$product['pti-CutYield'] ?> slices per cake (₱<?= e(number_format((float)$product['whole-Price'], 2)) ?> whole)</span>
						<span><strong>Whole cakes ready to cut:</strong> <?= $wholeCakesToCut ?> (<?= $wholeCakesToCut * (int)$product['pti-CutYield'] ?> slices)</span>
					</p>
				<?php elseif ($product['slice-Id'] !== null): ?>
					<p class="product-facts">
						<span><strong>Also sold by the slice:</strong>
							<a href="pinfo.php?pti-Id=<?= (int)$product['slice-Id'] ?><?= $embedded ? '&amp;embedded=1' : '' ?>"><?= e(trim($product['slice-Name'] . ' ' . ($product['slice-Variant'] ?? ''))) ?></a>,
							<?= (int)$product['slice-Yield'] ?> × ₱<?= e(number_format((float)$product['slice-Price'], 2)) ?></span>
					</p>
				<?php endif; ?>
			</div>
			</div>
			<div class="cl-page-actions stock-actions">
				<a class="cl-btn cl-btn-secondary" href="pos_waste.php?pti-Id=<?php echo (int)$product['pti-Id']; ?><?php echo $embedded ? '&amp;embedded=1' : ''; ?>">Expired stock</a>
				<?php if ($canAddStock && !posIsManager()): ?>
					<button class="cl-btn cl-btn-primary" id="open-stock-dialog" type="button"><?= clIcon('plus') ?>Add stock</button>
				<?php endif; ?>
			</div>
		</header>
		<?php if ($error !== '' && (!$canAddStock || posIsManager())): ?>
			<p class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></p>
		<?php endif; ?>
		<?php if ($stockAdded): ?>
			<p class="cl-alert cl-alert-success" role="status">Stock batch added.</p>
		<?php endif; ?>
		<?php if ($canAddStock && posIsManager()): ?>
			<form class="inline-stock-form cl-toolbar" method="post">
				<input type="hidden" name="csrf_token" value="<?php echo e(posCsrfToken()); ?>">
				<input type="hidden" name="action" value="add_stock">
				<div class="cl-field">
					<label for="manager-stock-quantity">Quantity</label>
					<input id="manager-stock-quantity" name="pts-Quantity" type="number" min="1" step="1" value="<?php echo e($stockQuantityInput); ?>" required>
				</div>
				<div class="cl-field">
					<label for="manager-stock-expiry">Expiration date</label>
					<input id="manager-stock-expiry" name="pts-Expiry" type="date" min="<?php echo e((new DateTimeImmutable('tomorrow'))->format('Y-m-d')); ?>" value="<?php echo e($stockExpiryInput); ?>" required>
				</div>
				<button class="cl-btn cl-btn-primary" type="submit">Add stock</button>
			</form>
		<?php endif; ?>
		<section class="cl-card cl-card-flush">
			<div class="cl-card-header">
				<h2 class="cl-card-title">Stock batches</h2>
			</div>
			<div class="cl-table-wrap">
				<table class="cl-table">
					<thead><tr><th>Stock ID</th><th class="cl-num">Quantity</th><th>Expiration date</th><th>Retail cashier</th><th><?= $isSlice ? 'Source' : 'Approved by' ?></th><th>Status</th></tr></thead>
					<tbody>
					<?php if ($stockResult->num_rows === 0): ?>
						<tr><td colspan="6" class="cl-empty"><strong>No stock batches</strong>No stock batches have been received for this product.</td></tr>
					<?php else: ?>
						<?php while ($stock = $stockResult->fetch_assoc()): ?>
							<tr>
								<td class="cl-muted"><?php echo e($stock['pts-Id']); ?></td>
								<td class="cl-num cl-strong"><?php echo e($stock['pts-Quantity'] ?? 0); ?></td>
								<td><?php echo e($stock['pts-Expiry'] ?? 'Not set'); ?></td>
								<td><?php echo e($stock['cashierName']); ?></td>
								<?php if ($stock['pts-CutFromId'] !== null): ?>
									<td>Cut from whole cake batch #<?= e($stock['pts-CutFromId']) ?> on <?= e(date('M j, Y g:i A', strtotime((string)$stock['pts-CutAt']))) ?></td>
								<?php else: ?>
									<td><?php echo e($stock['managerName']); ?></td>
								<?php endif; ?>
								<td><span class="cl-tag cl-tag-success status-stock"><?php echo e($stock['stock-status']); ?></span></td>
							</tr>
						<?php endwhile; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</section>
	</main>
	<?php if ($canAddStock && !posIsManager()): ?>
		<dialog class="cl-dialog" id="stock-dialog" aria-labelledby="stock-dialog-title">
			<form method="post">
				<input type="hidden" name="csrf_token" value="<?php echo e(posCsrfToken()); ?>">
				<input type="hidden" name="action" value="add_stock">
				<h2 id="stock-dialog-title">Add stock</h2>
				<?php if ($error !== ''): ?>
					<p class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></p>
				<?php endif; ?>
				<div class="cl-field">
					<label for="stock-quantity">Quantity</label>
					<input id="stock-quantity" name="pts-Quantity" type="number" min="1" step="1" value="<?php echo e($stockQuantityInput); ?>" required>
				</div>
				<div class="cl-field">
					<label for="stock-expiry">Expiration date</label>
					<input id="stock-expiry" name="pts-Expiry" type="date" min="<?php echo e((new DateTimeImmutable('tomorrow'))->format('Y-m-d')); ?>" value="<?php echo e($stockExpiryInput); ?>" required>
				</div>
				<?php if (posIsCashier()): ?>
					<div class="cl-field">
						<label for="stock-manager-username">Retail Manager username</label>
						<input id="stock-manager-username" name="manager_username" autocomplete="username" required>
					</div>
					<div class="cl-field">
						<label for="stock-manager-password">Retail Manager password</label>
						<input id="stock-manager-password" name="manager_password" type="password" autocomplete="current-password" required>
					</div>
				<?php endif; ?>
				<div class="cl-dialog-actions">
					<button class="cl-btn cl-btn-secondary" id="cancel-stock-dialog" type="button">Cancel</button>
					<button class="cl-btn cl-btn-primary" type="submit">Save</button>
				</div>
			</form>
		</dialog>
		<script>
			const stockDialog = document.getElementById('stock-dialog');
			document.getElementById('open-stock-dialog').addEventListener('click', () => stockDialog.showModal());
			document.getElementById('cancel-stock-dialog').addEventListener('click', () => stockDialog.close());
			<?php if ($openStockDialog): ?>
			stockDialog.showModal();
			<?php endif; ?>
		</script>
	<?php endif; ?>
</body>
</html>