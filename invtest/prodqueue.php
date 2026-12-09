<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/history_log.php';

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

function formatStock(float $baseQuantity, string $unit): string
{
	$unit = trim($unit);
	if (in_array($unit, ['g', 'kg'], true)) {
		return $baseQuantity >= 1000.0
			? number_format($baseQuantity / 1000.0, 2, '.', '') . ' kg'
			: number_format($baseQuantity, 2, '.', '') . ' g';
	}
	if (in_array($unit, ['mL', 'ml', 'L'], true)) {
		return $baseQuantity >= 1000.0
			? number_format($baseQuantity / 1000.0, 2, '.', '') . ' L'
			: number_format($baseQuantity, 2, '.', '') . ' mL';
	}
	if ($unit === 'pcs') {
		$count = round($baseQuantity);
		return $count === 1.0 ? '1 pc' : number_format($count, 0) . ' pcs';
	}
	$value = rtrim(rtrim(number_format($baseQuantity / unitFactor($unit), 2, '.', ''), '0'), '.');
	return $value . ' ' . $unit;
}

function productionItemName(string $productName, string $variantType): string
{
	$parts = [trim($productName), trim($variantType)];
	return implode(' | ', $parts);
}

function ingredientRows(mysqli $conn, string $variantId, int $batchQuantity): array
{
	$ingredients = [];
	$query = $conn->prepare(
		'SELECT ri.`recing-Id`, ri.`recing-QtyNeed`, ri.`recing-UnitType`, im.`ingmaster-Id`, im.`ingmaster-Name`, im.`ingmaster-UnitType`, im.`ingmaster-Threshold`
		 FROM `m2222-recipe_ingredient` ri
		 JOIN `m11-ingredient_master` im ON im.`ingmaster-Id` = ri.`ingmaster-Id`
		 WHERE ri.`recvar-Id` = ? ORDER BY ri.`recing-Id`'
	);
	$query->bind_param('s', $variantId);
	$query->execute();
	$result = $query->get_result();

	while ($row = $result->fetch_assoc()) {
		$stockQuery = $conn->prepare(
			'SELECT `ing-StockQty`, `ing-UnitType` FROM `m111-ingredient_item`
			 WHERE `ingmaster-Id` = ? AND `ing-StockQty` > 0 AND `ing-ExpiryDate` > CURDATE()'
		);
		$stockQuery->bind_param('s', $row['ingmaster-Id']);
		$stockQuery->execute();
		$stockQuery->bind_result($stockQuantity, $stockUnit);
		$stockBase = 0.0;
		$stockFamily = unitFamily((string)$row['ingmaster-UnitType']);
		while ($stockQuery->fetch()) {
			if (unitFamily((string)$stockUnit) === $stockFamily) {
				$stockBase += (float)$stockQuantity * unitFactor((string)$stockUnit);
			}
		}
		$stockQuery->close();

		$requiredQuantity = (float)$row['recing-QtyNeed'] * $batchQuantity;
		$requiredBase = $requiredQuantity * unitFactor((string)$row['recing-UnitType']);
		$requiredFamily = unitFamily((string)$row['recing-UnitType']);
		$thresholdBase = (float)$row['ingmaster-Threshold'] * unitFactor((string)$row['ingmaster-UnitType']);
		$status = $stockBase <= 0.0 ? 'Out of Stock' : ($stockBase <= $thresholdBase ? 'Low' : 'OK');
		$ingredients[] = [
			'id' => $row['recing-Id'],
			'name' => $row['ingmaster-Name'],
			'required' => $requiredQuantity,
			'requiredUnit' => $row['recing-UnitType'],
			'stockText' => formatStock($stockBase, (string)$row['ingmaster-UnitType']),
			'status' => $status,
			'sufficient' => $requiredFamily === $stockFamily && $stockBase + 0.000001 >= $requiredBase,
		];
	}
	$query->close();
	return $ingredients;
}

function redirectQueue(string $message, string $selectedId = ''): void
{
	$url = 'prodqueue.php?message=' . rawurlencode($message);
	if ($selectedId !== '') $url .= '&selected=' . rawurlencode($selectedId);
	header('Location: ' . $url);
	exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = $_POST['action'] ?? '';
	$batchId = filter_var($_POST['prodbatch-Id'] ?? '', FILTER_VALIDATE_INT);

	if ($action === 'confirm_production') {
		$categoryId = trim($_POST['reccat-Id'] ?? '');
		$recipeId = trim($_POST['rec-Id'] ?? '');
		$variantId = trim($_POST['recvar-Id'] ?? '');
		$quantity = filter_var($_POST['batch-quantity'] ?? '', FILTER_VALIDATE_INT);
		if ($categoryId === '' || $recipeId === '' || $variantId === '' || $quantity === false || $quantity < 1) {
			$error = 'The production selection is incomplete or its batch quantity is invalid.';
		} else {
			$validate = $conn->prepare(
				'SELECT r.`rec-Name`, v.`recvar-Type` FROM `m222-recipe_variant3` v
				 JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
				 JOIN `m2-recipe_category` c ON c.`reccat-Id` = r.`reccat-Id`
				 WHERE v.`recvar-Id` = ? AND r.`rec-Id` = ? AND c.`reccat-Id` = ? LIMIT 1'
			);
			$validate->bind_param('sss', $variantId, $recipeId, $categoryId);
			$validate->execute();
			$selection = $validate->get_result()->fetch_assoc();
			$validate->close();
			if (!$selection) {
				$error = 'The selected category, recipe, and variant do not match.';
			} else {
				$batchName = productionItemName(
					(string)$selection['rec-Name'],
					(string)$selection['recvar-Type']
				);
				if (strlen($batchName) > 60) {
					$error = 'The product name and variant type exceed the production batch name limit.';
				} else {
					$status = 'Pending';
					$insert = $conn->prepare('INSERT INTO `m3-production_batch` (`recvar-Id`, `prodbatch-Name`, `prodbatch-Qty`, `prodbatch-Status`) VALUES (?, ?, ?, ?)');
					$insert->bind_param('ssis', $variantId, $batchName, $quantity, $status);
					$insert->execute();
					$newBatchId = (string)$conn->insert_id;
					$insert->close();
					redirectQueue('added', $newBatchId);
				}
			}
		}
	} elseif ($action === 'cancel_batch' && $batchId !== false && $batchId > 0) {
		$status = 'Cancelled';
		$update = $conn->prepare('UPDATE `m3-production_batch` SET `prodbatch-Status` = ? WHERE `prodbatch-Id` = ? AND `prodbatch-Status` = \'Pending\'');
		$update->bind_param('si', $status, $batchId);
		$update->execute();
		$changed = $update->affected_rows;
		$update->close();
		if ($changed > 0) {
			recordHistory($conn, null, null, $batchId, null, 'Cancelled Batch', 'Production Queue');
		}
		redirectQueue($changed ? 'cancelled' : 'unchanged');
	} elseif ($action === 'update_batch' && $batchId !== false && $batchId > 0) {
		$quantity = filter_var($_POST['prodbatch-Qty'] ?? '', FILTER_VALIDATE_INT);
		if ($quantity === false || $quantity < 1) {
			$error = 'Batch quantity must be a whole number greater than zero.';
		} else {
			$lookup = $conn->prepare(
				'SELECT b.`recvar-Id`, r.`rec-Name`, v.`recvar-Type` FROM `m3-production_batch` b
				 JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = b.`recvar-Id`
				 JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
				 WHERE b.`prodbatch-Id` = ? AND b.`prodbatch-Status` = \'Pending\' LIMIT 1'
			);
			$lookup->bind_param('i', $batchId);
			$lookup->execute();
			$batch = $lookup->get_result()->fetch_assoc();
			$lookup->close();
			if (!$batch) {
				$error = 'That pending batch could not be found.';
			} else {
				$batchName = productionItemName(
					(string)$batch['rec-Name'],
					(string)$batch['recvar-Type']
				);
				if (strlen($batchName) > 60) {
					$error = 'The product name and variant type exceed the production batch name limit.';
				} else {
					$update = $conn->prepare('UPDATE `m3-production_batch` SET `prodbatch-Name` = ?, `prodbatch-Qty` = ? WHERE `prodbatch-Id` = ? AND `prodbatch-Status` = \'Pending\'');
					$update->bind_param('sii', $batchName, $quantity, $batchId);
					$update->execute();
					$edited = $update->affected_rows > 0;
					$update->close();
					if (!$edited) {
						$check = $conn->prepare('SELECT 1 FROM `m3-production_batch` WHERE `prodbatch-Id` = ? AND `prodbatch-Status` = \'Pending\' LIMIT 1');
						$check->bind_param('i', $batchId);
						$check->execute();
						$edited = $check->get_result()->num_rows > 0;
						$check->close();
					}
					if ($edited) {
						recordHistory($conn, null, null, $batchId, null, 'Edited Batch', 'Production Queue');
					}
					redirectQueue('updated', (string)$batchId);
				}
			}
		}
	}
}

$activeBatches = [];
$result = $conn->query(
	'SELECT b.`prodbatch-Id`, b.`prodbatch-Name`, b.`recvar-Id`, b.`prodbatch-Qty`, b.`prodbatch-Status`, r.`rec-PhotoPath`
	 FROM `m3-production_batch` b
	 LEFT JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = b.`recvar-Id`
	 LEFT JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
	 WHERE b.`prodbatch-Status` = \'Pending\'
	 ORDER BY b.`prodbatch-Id` DESC'
);
while ($row = $result->fetch_assoc()) {
	$row['ingredients'] = ingredientRows($conn, (string)$row['recvar-Id'], (int)$row['prodbatch-Qty']);
	$row['sufficient'] = count($row['ingredients']) > 0;
	foreach ($row['ingredients'] as $ingredient) {
		if (!$ingredient['sufficient']) {
			$row['sufficient'] = false;
			break;
		}
	}
	$activeBatches[] = $row;
}

$selectedId = trim($_GET['selected'] ?? '');
$selectedBatch = null;
foreach ($activeBatches as $batch) {
	if ((string)$batch['prodbatch-Id'] === $selectedId) {
		$selectedBatch = $batch;
		break;
	}
}
$message = $_GET['message'] ?? '';
$messages = [
	'added' => 'Production batch added to the queue.',
	'updated' => 'Batch quantity updated.',
	'cancelled' => 'Production batch cancelled.',
	'unchanged' => 'That batch is no longer pending.',
	'logged' => 'Production log saved and batch marked finished.',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Production Queue · CakeLab Inventory</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
	<style>
		.cl-table .cl-num { text-align: right; }
		.queue-layout { display: grid; grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); gap: 20px; align-items: start; }
		.queue-panel { min-width: 0; }
		.queue-panel .cl-card-header { min-height: 64px; }
		.queue-panel .cl-table thead th { white-space: normal; }
		.queue-panel .cl-table td:first-child { min-width: 170px; }
		.actions { display: flex; gap: 6px; }
		.actions form { margin: 0; }
		.item-link { font-weight: 600; text-decoration: none; }
		.item-link:hover { text-decoration: underline; }
		.batch-row { cursor: pointer; }
		.cl-table .batch-row.selected > * { background: var(--cl-accent-soft); }
		.cl-table .batch-row.selected > :first-child { box-shadow: inset 3px 0 var(--cl-accent); }
		.batch-row:focus-visible { outline: 2px solid rgba(var(--cl-accent-rgb), .7); outline-offset: -2px; }
		.modal { display: none; position: fixed; z-index: 1000; inset: 0; align-items: center; justify-content: center; padding: 20px; background: rgba(var(--cl-shadow-rgb), .48); backdrop-filter: blur(2px); }
		.modal.open { display: flex; }
		.modal-panel { width: min(100%, 440px); padding: 24px; background: var(--cl-surface); border: 1px solid var(--cl-border); border-radius: var(--cl-radius-lg); box-shadow: var(--cl-shadow-lg); }
		.modal-panel h2 { margin: 0 0 14px; font-size: 1.2rem; }
		.modal-panel form { margin: 0; }
		.modal-panel .cl-dialog-actions { margin-top: 18px; }
		@media (max-width: 1280px) { .queue-layout { grid-template-columns: 1fr; } }
	</style>
</head>
<body>
<?php include 'nav.php'; ?>
<main class="cl-main">
	<header class="cl-page-header">
		<div>
			<p class="cl-eyebrow">Operations</p>
			<h1 class="cl-title">Production queue</h1>
			<p class="cl-subtitle">Pending batches and whether there is enough stock to produce them.</p>
		</div>
		<nav class="cl-tabs" aria-label="Production pages">
			<a href="prodform.php">Production form</a>
			<a href="prodqueue.php" aria-current="page">Production queue</a>
		</nav>
	</header>
	<?php if ($error !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
	<?php if (isset($messages[$message])): ?><div class="cl-alert <?php echo $message === 'unchanged' ? 'cl-alert-warning' : 'cl-alert-success'; ?>" role="status"><?php echo e($messages[$message]); ?></div><?php endif; ?>
	<div class="queue-layout">
		<section class="cl-card cl-card-flush queue-panel" aria-labelledby="pending-heading">
			<div class="cl-card-header">
				<h2 class="cl-card-title" id="pending-heading">Pending batches</h2>
			</div>
			<div class="cl-table-wrap">
				<table class="cl-table">
					<thead><tr><th>Item name</th><th class="cl-num">Batch quantity</th><th>Ingredient status</th><th>Actions</th></tr></thead>
					<tbody>
					<?php if (count($activeBatches) === 0): ?>
						<tr><td colspan="4" class="cl-empty"><strong>No pending batches</strong>No production batches are waiting in the queue.</td></tr>
					<?php else: ?>
						<?php foreach ($activeBatches as $batch): ?>
							<?php $batchUrl = 'prodqueue.php?selected=' . rawurlencode((string)$batch['prodbatch-Id']); ?>
							<tr class="batch-row <?php echo (string)$batch['prodbatch-Id'] === $selectedId ? 'selected' : ''; ?>"
								data-url="<?php echo e($batchUrl); ?>" tabindex="0" aria-label="View ingredients for <?php echo e($batch['prodbatch-Name']); ?>">
								<td><a class="item-link" href="<?php echo e($batchUrl); ?>"><?php echo invtestRecipeThumbName($batch['rec-PhotoPath'] ?? null, (string)$batch['prodbatch-Name']); ?></a></td>
								<td class="cl-num"><?php echo e($batch['prodbatch-Qty']); ?></td>
								<td><span class="cl-tag <?php echo $batch['sufficient'] ? 'cl-tag-success' : 'cl-tag-danger'; ?>"><?php echo $batch['sufficient'] ? 'Sufficient' : 'Insufficient'; ?></span></td>
								<td>
									<div class="actions">
										<button class="cl-btn cl-btn-secondary cl-btn-sm edit-button" type="button" data-id="<?php echo e($batch['prodbatch-Id']); ?>" data-qty="<?php echo e($batch['prodbatch-Qty']); ?>">Edit</button>
										<form method="get" action="prodlog.php">
											<input type="hidden" name="prodbatch-Id" value="<?php echo e($batch['prodbatch-Id']); ?>">
											<button class="cl-btn cl-btn-primary cl-btn-sm" type="submit" <?php echo $batch['sufficient'] ? '' : 'disabled title="There is not enough available ingredient stock to produce this batch."'; ?>>Confirm</button>
										</form>
										<button class="cl-btn cl-btn-danger-outline cl-btn-sm cancel-button" type="button" data-id="<?php echo e($batch['prodbatch-Id']); ?>">Cancel</button>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</section>

		<section class="cl-card cl-card-flush queue-panel" aria-labelledby="ingredients-heading">
			<div class="cl-card-header">
				<h2 class="cl-card-title" id="ingredients-heading"><?php echo $selectedBatch !== null ? 'Ingredients needed: ' . e($selectedBatch['prodbatch-Name']) : 'Recipe ingredients'; ?></h2>
				<?php if ($selectedBatch !== null): ?>
					<button class="cl-btn cl-btn-secondary cl-btn-sm" id="toggle-ingredients" type="button" aria-controls="ingredients-table" aria-expanded="true">Hide</button>
				<?php endif; ?>
			</div>
			<div class="cl-table-wrap" id="ingredients-table">
				<table class="cl-table">
					<thead><tr><th>Ingredient name</th><th class="cl-num">Quantity</th><th class="cl-num">In-stock</th><th>Ingredient status</th></tr></thead>
					<tbody>
					<?php if ($selectedBatch === null): ?>
						<tr><td colspan="4" class="cl-empty"><strong>No batch selected</strong>Choose a pending batch to see its ingredients.</td></tr>
					<?php elseif (count($selectedBatch['ingredients']) === 0): ?>
						<tr><td colspan="4" class="cl-empty"><strong>No ingredients</strong>No ingredients are configured for this recipe variant.</td></tr>
					<?php else: ?>
						<?php foreach ($selectedBatch['ingredients'] as $ingredient): ?>
							<?php $statusTone = $ingredient['status'] === 'OK' ? 'cl-tag-success' : ($ingredient['status'] === 'Low' ? 'cl-tag-warning' : 'cl-tag-danger'); ?>
							<tr>
								<td class="cl-strong"><?php echo e($ingredient['name']); ?></td>
								<td class="cl-num"><?php echo e(number_format((float)$ingredient['required'], 2, '.', '')); ?> <?php echo e($ingredient['requiredUnit']); ?></td>
								<td class="cl-num"><?php echo e($ingredient['stockText']); ?></td>
								<td><span class="cl-tag <?php echo $statusTone; ?>"><?php echo e($ingredient['status']); ?></span></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</section>
	</div>
</main>

<div class="modal" id="edit-modal" role="dialog" aria-modal="true" aria-labelledby="edit-title">
	<div class="modal-panel">
		<h2 id="edit-title">Edit batch quantity</h2>
		<form method="post" action="prodqueue.php">
			<input type="hidden" name="action" value="update_batch">
			<input type="hidden" name="prodbatch-Id" id="edit-batch-id">
			<div class="cl-field">
				<label for="edit-quantity">Batch quantity</label>
				<input id="edit-quantity" name="prodbatch-Qty" type="number" min="1" step="1" required>
			</div>
			<div class="cl-dialog-actions"><button class="cl-btn cl-btn-secondary close-modal" type="button">No</button><button class="cl-btn cl-btn-primary" type="submit">Save</button></div>
		</form>
	</div>
</div>
<div class="modal" id="cancel-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-title">
	<div class="modal-panel">
		<h2 id="cancel-title">Are you sure to cancel this batch?</h2>
		<form method="post" action="prodqueue.php">
			<input type="hidden" name="action" value="cancel_batch">
			<input type="hidden" name="prodbatch-Id" id="cancel-batch-id">
			<div class="cl-dialog-actions"><button class="cl-btn cl-btn-secondary close-modal" type="button">No</button><button class="cl-btn cl-btn-danger" type="submit">Yes</button></div>
		</form>
	</div>
</div>
<script>
	const editModal = document.getElementById('edit-modal');
	const cancelModal = document.getElementById('cancel-modal');
	const ingredientsToggle = document.getElementById('toggle-ingredients');
	const rowInteractiveSelector = 'a, button, form, input, select, textarea, label';
	const isInteractiveTarget = (target) => target instanceof Element && target.closest(rowInteractiveSelector);
	document.querySelectorAll('.batch-row').forEach((row) => {
		const openBatch = () => { window.location.assign(row.dataset.url); };
		row.addEventListener('click', (event) => {
			if (isInteractiveTarget(event.target)) return;
			openBatch();
		});
		row.addEventListener('keydown', (event) => {
			if ((event.key === 'Enter' || event.key === ' ') && !isInteractiveTarget(event.target)) {
				event.preventDefault();
				openBatch();
			}
		});
	});
	if (ingredientsToggle) {
		const ingredientsTable = document.getElementById('ingredients-table');
		ingredientsToggle.addEventListener('click', () => {
			const isExpanded = ingredientsToggle.getAttribute('aria-expanded') === 'true';
			ingredientsTable.hidden = isExpanded;
			ingredientsToggle.setAttribute('aria-expanded', String(!isExpanded));
			ingredientsToggle.textContent = isExpanded ? 'Show ingredients' : 'Hide';
		});
	}
	document.querySelectorAll('.edit-button').forEach((button) => {
		button.addEventListener('click', () => {
			document.getElementById('edit-batch-id').value = button.dataset.id;
			document.getElementById('edit-quantity').value = button.dataset.qty;
			editModal.classList.add('open');
		});
	});
	document.querySelectorAll('.cancel-button').forEach((button) => {
		button.addEventListener('click', () => {
			document.getElementById('cancel-batch-id').value = button.dataset.id;
			cancelModal.classList.add('open');
		});
	});
	document.querySelectorAll('.close-modal').forEach((button) => {
		button.addEventListener('click', () => button.closest('.modal').classList.remove('open'));
	});
	document.querySelectorAll('.modal').forEach((modal) => {
		modal.addEventListener('click', (event) => {
			if (event.target === modal) modal.classList.remove('open');
		});
	});
</script>
</body>
</html>
