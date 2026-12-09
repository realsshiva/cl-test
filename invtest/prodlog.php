<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function unitFactor(string $unit): float
{
	$factors = [
		'mg' => 0.001, 'g' => 1.0, 'kg' => 1000.0, 'lb' => 453.592, 'oz' => 28.3495,
		'ml' => 1.0, 'l' => 1000.0, 'cup' => 240.0, 'tbsp' => 15.0, 'tsp' => 5.0,
		'fl oz' => 29.5735, 'pcs' => 1.0,
	];
	return $factors[strtolower(trim($unit))] ?? 1.0;
}

function unitFamily(string $unit): string
{
	$unit = strtolower(trim($unit));
	if (in_array($unit, ['mg', 'g', 'kg', 'lb', 'oz'], true)) return 'weight';
	if (in_array($unit, ['ml', 'l', 'cup', 'tbsp', 'tsp', 'fl oz'], true)) return 'volume';
	return $unit === 'pcs' ? 'count' : 'other:' . $unit;
}

$error = '';
$batchId = filter_var($_POST['prodbatch-Id'] ?? $_GET['prodbatch-Id'] ?? '', FILTER_VALIDATE_INT);
$successQuantity = trim((string)($_POST['prodlog-QtySuccess'] ?? ''));
$errorQuantity = trim((string)($_POST['prodlog-QtyError'] ?? '0'));
$expiryDate = trim((string)($_POST['prodlog-ExpiryDate'] ?? ''));
$reason = trim((string)($_POST['prodlog-Reason'] ?? ''));

if ($batchId === false || $batchId < 1) {
	$error = 'Select a valid production batch from the production queue.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$successValue = filter_var($successQuantity, FILTER_VALIDATE_INT);
	$errorValue = filter_var($errorQuantity, FILTER_VALIDATE_INT);
	$dateHasExpectedFormat = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $expiryDate) === 1;
	$date = $dateHasExpectedFormat ? DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate) : false;
	$dateErrors = $date !== false ? DateTimeImmutable::getLastErrors() : false;
	$dateIsValid = $dateHasExpectedFormat
		&& $date !== false
		&& $date->format('Y-m-d') === $expiryDate
		&& ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));

	if ($successValue === false || $successValue < 0 || $successValue > 32767 || $errorValue === false || $errorValue < 0) {
		$error = 'Success must be a whole number from 0 to 32767, and Error must be a whole number greater than or equal to zero.';
	} elseif ($successValue + $errorValue === 0) {
		$error = 'Enter at least one successful or errored item.';
	} elseif (!$dateIsValid) {
		$error = 'Enter a valid Best Before date.';
	} elseif ($errorValue > 0 && $reason === '') {
		$error = 'Enter a reason when the batch contains errored items.';
	} else {
		$transactionStarted = false;
		try {
			$conn->begin_transaction();
			$transactionStarted = true;

			$lookup = $conn->prepare(
				'SELECT b.`prodbatch-Qty`, b.`recvar-Id`, v.`recvar-RecCost`
				 FROM `m3-production_batch` b
				 JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = b.`recvar-Id`
				 WHERE b.`prodbatch-Id` = ? AND b.`prodbatch-Status` = \'Pending\' FOR UPDATE'
			);
			$lookup->bind_param('i', $batchId);
			$lookup->execute();
			$batchResult = $lookup->get_result();
			$batch = $batchResult->fetch_assoc();
			$lookup->close();

			if (!$batch) {
				$conn->rollback();
				$transactionStarted = false;
				$error = 'This batch is no longer pending and cannot be logged.';
			} else {
				$recipeQuery = $conn->prepare(
					'SELECT ri.`recing-QtyNeed`, ri.`recing-UnitType`, ri.`ingmaster-Id`, im.`ingmaster-UnitType`
					 FROM `m2222-recipe_ingredient` ri
					 JOIN `m11-ingredient_master` im ON im.`ingmaster-Id` = ri.`ingmaster-Id`
					 WHERE ri.`recvar-Id` = ? ORDER BY ri.`recing-Id`'
				);
				$variantId = (string)$batch['recvar-Id'];
				$recipeQuery->bind_param('s', $variantId);
				$recipeQuery->execute();
				$recipeResult = $recipeQuery->get_result();
				$recipeRows = [];
				while ($recipeRow = $recipeResult->fetch_assoc()) {
					$recipeRows[] = $recipeRow;
				}
				$recipeQuery->close();

				$inventoryError = '';
				if (count($recipeRows) === 0) {
					$inventoryError = 'This recipe has no ingredients configured, so its stock cannot be deducted.';
				}

				foreach ($recipeRows as $recipeRow) {
					if ($inventoryError !== '') break;

					$requiredUnit = (string)$recipeRow['recing-UnitType'];
					$requiredFamily = unitFamily($requiredUnit);
					if ($requiredFamily !== unitFamily((string)$recipeRow['ingmaster-UnitType'])) {
						$inventoryError = 'Ingredient units do not match the recipe. Check the recipe ingredient units before logging this batch.';
						break;
					}

					$requiredBase = (float)$recipeRow['recing-QtyNeed']
						* (int)$batch['prodbatch-Qty']
						* unitFactor($requiredUnit);
					$stockQuery = $conn->prepare(
						'SELECT `ing-Id`, `ing-StockQty`, `ing-UnitType` FROM `m111-ingredient_item`
						 WHERE `ingmaster-Id` = ? AND `ing-StockQty` > 0 AND `ing-ExpiryDate` > CURDATE()
						 ORDER BY `ing-ExpiryDate` ASC, `ing-Id` ASC FOR UPDATE'
					);
					$ingredientId = (string)$recipeRow['ingmaster-Id'];
					$stockQuery->bind_param('s', $ingredientId);
					$stockQuery->execute();
					$stockResult = $stockQuery->get_result();
					$stockRows = [];
					$availableBase = 0.0;
					while ($stockRow = $stockResult->fetch_assoc()) {
						if (unitFamily((string)$stockRow['ing-UnitType']) !== $requiredFamily) continue;
						$stockRows[] = $stockRow;
						$availableBase += (float)$stockRow['ing-StockQty'] * unitFactor((string)$stockRow['ing-UnitType']);
					}
					$stockQuery->close();

					if ($availableBase + 0.000001 < $requiredBase) {
						$inventoryError = 'There is not enough unexpired stock for ingredient '
							. (string)$recipeRow['ingmaster-Id'] . '. The batch was not logged.';
						break;
					}

					$remainingBase = $requiredBase;
					foreach ($stockRows as $stockRow) {
						if ($remainingBase <= 0.000001) break;
						$stockUnit = (string)$stockRow['ing-UnitType'];
						$stockFactor = unitFactor($stockUnit);
						$currentStock = (float)$stockRow['ing-StockQty'];
						$deductBase = min($remainingBase, $currentStock * $stockFactor);
						$updatedStock = max(0.0, $currentStock - $deductBase / $stockFactor);
						$stockId = (int)$stockRow['ing-Id'];
						$stockUpdate = $conn->prepare(
							'UPDATE `m111-ingredient_item` SET `ing-StockQty` = ? WHERE `ing-Id` = ?'
						);
						$stockUpdate->bind_param('di', $updatedStock, $stockId);
						$stockUpdate->execute();
						$stockUpdate->close();
						$remainingBase -= $deductBase;
					}
				}

				if ($inventoryError !== '') {
					$conn->rollback();
					$transactionStarted = false;
					$error = $inventoryError;
				} else {
					$insert = $conn->prepare(
						'INSERT INTO `m33-production_log`
						 (`prodbatch-Id`, `prodlog-QtySuccess`, `prodlog-QtyError`, `prodlog-ExpiryDate`, `prodlog-Reason`, `prodlog-Timestamp`)
						 VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
					);
					$insert->bind_param('iiiss', $batchId, $successValue, $errorValue, $expiryDate, $reason);
					$insert->execute();
					$productionLogId = (int)$conn->insert_id;
					$insert->close();

					if ($errorValue > 0) {
						$unitCost = (float)($batch['recvar-RecCost'] ?? 0);
						$totalCost = $unitCost * $errorValue;
						$wasteReason = $reason !== '' ? $reason : 'Production error';
						$wasteInsert = $conn->prepare(
							'INSERT INTO `m5-waste_log`
							 (`prodlog-Id`, `waste-Qty`, `waste-UnitCost`, `waste-TotalCost`, `waste-Reason`)
							 VALUES (?, ?, ?, ?, ?)'
						);
						$wasteInsert->bind_param('iidds', $productionLogId, $errorValue, $unitCost, $totalCost, $wasteReason);
						$wasteInsert->execute();
						$wasteInsert->close();
					}

					if ($successValue > 0) {
						$finishedGoodsInsert = $conn->prepare(
							'INSERT INTO `m4-finishedgoods_master`
							 (`prodlog-Id`, `fgm-QtyStock`, `fgm-ExpiryDate`, `fgm-Status`)
							 VALUES (?, ?, ?, CASE WHEN ? <= CURDATE() THEN \'Expired\' ELSE \'In-Stock\' END)'
						);
						$finishedGoodsInsert->bind_param('iiss', $productionLogId, $successValue, $expiryDate, $expiryDate);
						$finishedGoodsInsert->execute();
						$finishedGoodsInsert->close();
					}

					$finishedStatus = 'Finished';
					$update = $conn->prepare(
						'UPDATE `m3-production_batch` SET `prodbatch-Status` = ?
						 WHERE `prodbatch-Id` = ? AND `prodbatch-Status` = \'Pending\''
					);
					$update->bind_param('si', $finishedStatus, $batchId);
					$update->execute();
					$updatedRows = $update->affected_rows;
					$update->close();

					if ($updatedRows !== 1) {
						$conn->rollback();
						$transactionStarted = false;
						$error = 'The batch status changed before its production log could be saved. Please try again.';
					} else {
						$conn->commit();
						$transactionStarted = false;
						header('Location: prodqueue.php?message=logged');
						exit;
					}
				}
			}
		} catch (mysqli_sql_exception $exception) {
			if ($transactionStarted) {
				$conn->rollback();
			}
			$error = 'The production log could not be saved: ' . $exception->getMessage();
		}
	}
}

$batch = null;
if ($batchId !== false && $batchId > 0) {
	$lookup = $conn->prepare(
		'SELECT b.`prodbatch-Id`, b.`prodbatch-Name`, b.`prodbatch-Qty`, r.`rec-PhotoPath`
		 FROM `m3-production_batch` b
		 LEFT JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = b.`recvar-Id`
		 LEFT JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
		 WHERE b.`prodbatch-Id` = ? AND b.`prodbatch-Status` = \'Pending\' LIMIT 1'
	);
	$lookup->bind_param('i', $batchId);
	$lookup->execute();
	$batch = $lookup->get_result()->fetch_assoc();
	$lookup->close();
	if (!$batch && $error === '') {
		$error = 'This batch is no longer pending and cannot be logged.';
	}
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $batch) {
	$successQuantity = (string)$batch['prodbatch-Qty'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Production Log · CakeLab Inventory</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
	<style>
		.cl-main { max-width: 1100px; }
		.modal { display: flex; position: fixed; z-index: 1000; inset: 0; align-items: center; justify-content: center; padding: 20px; overflow-y: auto; background: rgba(var(--cl-shadow-rgb), .48); backdrop-filter: blur(2px); }
		.modal-panel { width: min(100%, 760px); max-height: calc(100vh - 40px); overflow-y: auto; padding: 26px; background: var(--cl-surface); border: 1px solid var(--cl-border); border-radius: var(--cl-radius-lg); box-shadow: var(--cl-shadow-lg); }
		.modal-panel h2 { margin: 0 0 14px; font-size: 1.25rem; }
		.modal-panel form { margin: 0; }
		.batch-details { display: flex; justify-content: space-between; align-items: center; gap: 14px; margin: 0 0 18px; padding: 12px 16px; background: var(--cl-surface-2); border: 1px solid var(--cl-border); border-radius: var(--cl-radius); }
		.batch-name { color: var(--cl-ink); font-weight: 700; }
		.batch-quantity { color: var(--cl-muted); white-space: nowrap; }
		.log-sections { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
		.log-section { min-width: 0; padding: 16px 18px 4px; border: 1px solid var(--cl-border); border-radius: var(--cl-radius); }
		.section-heading { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 14px; }
		.section-heading h3 { margin: 0; }
		@media (max-width: 560px) {
			.modal-panel { padding: 20px; }
			.log-sections { grid-template-columns: 1fr; }
			.batch-details { align-items: flex-start; flex-direction: column; gap: 4px; }
		}
	</style>
</head>
<body>
<?php include 'nav.php'; ?>
<main class="cl-main">
	<header class="cl-page-header">
		<div>
			<?= clCrumbs([['Production', '/cl-test/invtest/prodform.php'], ['Production queue', '/cl-test/invtest/prodqueue.php'], ['Production log']]) ?>
			<h1 class="cl-title">Production log</h1>
			<p class="cl-subtitle">Record how many items in a batch succeeded or were lost.</p>
		</div>
	</header>
	<?php if ($error !== '' && !$batch): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
</main>

<?php if ($batch): ?>
<div class="modal" role="dialog" aria-modal="true" aria-labelledby="production-log-title">
	<div class="modal-panel">
		<h2 id="production-log-title">Production log</h2>
		<?php if ($error !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
		<div class="batch-details">
			<span class="batch-name"><?php echo invtestRecipeThumbName($batch['rec-PhotoPath'] ?? null, (string)$batch['prodbatch-Name']); ?></span>
			<span class="batch-quantity">Batch qty: <?php echo e($batch['prodbatch-Qty']); ?></span>
		</div>
		<form method="post" action="prodlog.php">
			<input type="hidden" name="prodbatch-Id" value="<?php echo e($batch['prodbatch-Id']); ?>">
			<div class="log-sections">
				<section class="log-section" aria-labelledby="success-title">
					<div class="section-heading">
						<h3 id="success-title">Success</h3>
						<span class="cl-tag cl-tag-success destination-label">Finished Goods</span>
					</div>
					<div class="cl-field field">
						<label for="success-quantity">Qty</label>
						<input id="success-quantity" name="prodlog-QtySuccess" type="number" min="0" step="1" value="<?php echo e($successQuantity); ?>" required>
					</div>
					<div class="cl-field field">
						<label for="best-before">Best before</label>
						<input id="best-before" name="prodlog-ExpiryDate" type="date" value="<?php echo e($expiryDate); ?>" required>
					</div>
				</section>
				<section class="log-section" aria-labelledby="error-title">
					<div class="section-heading">
						<h3 id="error-title">Error</h3>
						<span class="cl-tag cl-tag-danger destination-label">Waste Log</span>
					</div>
					<div class="cl-field field">
						<label for="error-quantity">Qty</label>
						<input id="error-quantity" name="prodlog-QtyError" type="number" min="0" step="1" value="<?php echo e($errorQuantity); ?>" required>
					</div>
					<div class="cl-field field">
						<label for="reason">Reason</label>
						<input id="reason" name="prodlog-Reason" type="text" maxlength="255" value="<?php echo e($reason); ?>" <?php echo (int)$errorQuantity > 0 ? 'required' : ''; ?>>
					</div>
				</section>
			</div>
			<div class="cl-dialog-actions">
				<a class="cl-btn cl-btn-secondary" href="prodqueue.php">Cancel</a>
				<button class="cl-btn cl-btn-primary" type="submit">Confirm</button>
			</div>
		</form>
	</div>
</div>
<script>
	const errorQuantity = document.getElementById('error-quantity');
	const reason = document.getElementById('reason');
	errorQuantity.addEventListener('input', () => {
		reason.required = Number(errorQuantity.value) > 0;
	});
</script>
<?php endif; ?>
</body>
</html>