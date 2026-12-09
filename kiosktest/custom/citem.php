<?php
// citem.php - Custom Cake Setup (owner only).
// The base cakes customers can build on at the kiosk. The list follows the Custom Cake recipes in
// Inventory: every recipe is a base cake (m13.5-custom_cake_family) and every recipe variant is a
// size/foundation (m13.6-custom_cake_variant). Like the Inventory recipe pages, the first screen is
// a grid of cards; picking one opens its sizes, where the owner sets a price for each.
// A size without a price is not shown on the kiosk.
// A base cake shown on another one's card (ccf-ShownIn, e.g. the 8d 1-tier round on the 6d card)
// has no card of its own here: its sizes are listed and priced on that card, as on the kiosk.
require_once __DIR__ . '/../kiosk_auth.php';
kioskRequireOwner();

// Lists the Custom Cake recipes (CAT-CCK) and variants that Inventory has and this page does not.
// Same statements as the end of migrations/20261209_kiosk_build.sql. Returns how many were added.
function kioskCustomSyncFromRecipes(mysqli $conn): int
{
	$missing = (int)$conn->query(
		"SELECT (SELECT COUNT(*) FROM `m22-recipe_master` r
		         WHERE r.`reccat-Id` = 'CAT-CCK'
		           AND NOT EXISTS (SELECT 1 FROM `m13.5-custom_cake_family` f WHERE f.`rec-Id` = r.`rec-Id`))
		      + (SELECT COUNT(*) FROM `m222-recipe_variant3` v
		         JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
		         WHERE r.`reccat-Id` = 'CAT-CCK'
		           AND NOT EXISTS (SELECT 1 FROM `m13.6-custom_cake_variant` c WHERE c.`recvar-Id` = v.`recvar-Id`))"
	)->fetch_row()[0];
	if ($missing === 0) {
		return 0;
	}

	$conn->begin_transaction();
	try {
		$conn->query(
			"INSERT INTO `m13.5-custom_cake_family` (`ccf-Name`, `rec-Id`)
			 SELECT r.`rec-Name`, r.`rec-Id`
			 FROM `m22-recipe_master` r
			 WHERE r.`reccat-Id` = 'CAT-CCK'
			   AND NOT EXISTS (SELECT 1 FROM `m13.5-custom_cake_family` f WHERE f.`rec-Id` = r.`rec-Id`)
			 ORDER BY r.`rec-Id`"
		);
		$added = (int)$conn->affected_rows;
		$conn->query(
			"INSERT INTO `m13.6-custom_cake_variant` (`ccf-Id`, `recvar-Id`, `ccv-variant`)
			 SELECT f.`ccf-Id`, v.`recvar-Id`, COALESCE(v.`recvar-Type`, v.`recvar-Id`)
			 FROM `m222-recipe_variant3` v
			 JOIN `m13.5-custom_cake_family` f ON f.`rec-Id` = v.`rec-Id`
			 WHERE NOT EXISTS (SELECT 1 FROM `m13.6-custom_cake_variant` c WHERE c.`recvar-Id` = v.`recvar-Id`)
			 ORDER BY f.`ccf-Id`, v.`recvar-Id`"
		);
		$added += (int)$conn->affected_rows;
		$conn->commit();
	} catch (Throwable $exception) {
		$conn->rollback();
		throw $exception;
	}
	return $added;
}

$csrfToken = kioskCsrfToken();
$error = '';
$errorAction = '';
$typedPrices = [];   // what was typed, kept when a save is refused
$typedName = null;

$familyIdInput = $_POST['family_id'] ?? ($_GET['family'] ?? '');
$familyId = is_string($familyIdInput) ? (int)filter_var($familyIdInput, FILTER_VALIDATE_INT) : 0;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$actionInput = $_POST['action'] ?? '';
	$action = is_string($actionInput) ? $actionInput : '';

	if (!kioskCsrfIsValid($_POST['csrf_token'] ?? '')) {
		http_response_code(400);
		$error = 'This form expired. Reload the page and try again.';
	} elseif ($familyId < 1) {
		$error = 'Select a valid base cake.';
	} else {
		try {
			// The card the base cake is on (itself, unless it is shown on another one's card).
			$familyCheck = $conn->prepare(
				'SELECT COALESCE(`ccf-ShownIn`, `ccf-Id`) FROM `m13.5-custom_cake_family` WHERE `ccf-Id` = ? LIMIT 1'
			);
			$familyCheck->bind_param('i', $familyId);
			$familyCheck->execute();
			$cardRow = $familyCheck->get_result()->fetch_row();
			$familyCheck->close();
			$familyExists = $cardRow !== null;
			if ($familyExists) {
				$familyId = (int)$cardRow[0];
			}

			if (!$familyExists) {
				$error = 'That base cake was not found.';
				$familyId = 0;
			} elseif ($action === 'rename_family') {
				$errorAction = 'rename';
				$nameInput = $_POST['family_name'] ?? '';
				$name = is_string($nameInput) ? trim(preg_replace('/\s+/u', ' ', $nameInput) ?? '') : '';
				$typedName = $name;
				if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
					$error = 'The name must be 2 to 100 characters.';
				} else {
					$rename = $conn->prepare('UPDATE `m13.5-custom_cake_family` SET `ccf-Name` = ? WHERE `ccf-Id` = ?');
					$rename->bind_param('si', $name, $familyId);
					$rename->execute();
					$rename->close();
					header('Location: citem.php?family=' . $familyId . '&message=renamed');
					exit;
				}
			} elseif ($action === 'save_prices') {
				$errorAction = 'prices';
				$priceInput = $_POST['price'] ?? [];
				if (!is_array($priceInput)) {
					$priceInput = [];
				}

				// The sizes on this card: its own and those of the base cakes shown on it.
				$variantQuery = $conn->prepare(
					'SELECT v.`ccv-Id`, v.`ccv-variant`
					 FROM `m13.6-custom_cake_variant` v
					 JOIN `m13.5-custom_cake_family` f ON f.`ccf-Id` = v.`ccf-Id`
					 WHERE COALESCE(f.`ccf-ShownIn`, f.`ccf-Id`) = ?'
				);
				$variantQuery->bind_param('i', $familyId);
				$variantQuery->execute();
				$familyVariants = $variantQuery->get_result()->fetch_all(MYSQLI_ASSOC);
				$variantQuery->close();

				$newPrices = [];   // ccv-Id => decimal string, or null to hide the size
				$invalid = [];
				foreach ($familyVariants as $variant) {
					$variantId = (int)$variant['ccv-Id'];
					if (!array_key_exists($variantId, $priceInput)) {
						continue;   // not part of the submitted form: leave it as it is
					}
					$typed = is_string($priceInput[$variantId]) ? trim($priceInput[$variantId]) : '';
					$typedPrices[$variantId] = $typed;
					if ($typed === '') {
						$newPrices[$variantId] = null;
						continue;
					}
					$cents = kioskMoneyInputToCents(str_replace(',', '', $typed));
					if ($cents === null || $cents < 1) {
						$invalid[] = (string)$variant['ccv-variant'];
						continue;
					}
					$newPrices[$variantId] = kioskCentsToDecimal($cents);
				}

				if ($invalid !== []) {
					$error = 'Enter a price from 0.01 to 99,999,999.99 (or leave it blank) for: '
						. implode(', ', array_slice($invalid, 0, 5)) . (count($invalid) > 5 ? ' and ' . (count($invalid) - 5) . ' more' : '') . '.';
				} else {
					$conn->begin_transaction();
					try {
						// Only sizes of this card are in $newPrices (read above).
						$update = $conn->prepare(
							'UPDATE `m13.6-custom_cake_variant` SET `ccv-Price` = ? WHERE `ccv-Id` = ?'
						);
						foreach ($newPrices as $variantId => $price) {
							$update->bind_param('si', $price, $variantId);
							$update->execute();
						}
						$update->close();
						$conn->commit();
					} catch (Throwable $exception) {
						$conn->rollback();
						throw $exception;
					}
					header('Location: citem.php?family=' . $familyId . '&message=prices');
					exit;
				}
			} else {
				$error = 'Choose a valid action.';
			}
		} catch (mysqli_sql_exception $exception) {
			error_log('Custom cake setup failed: ' . $exception->getMessage());
			$error = 'The change could not be saved. Check the PHP error log for database details.';
		}
	}
}

$messageCode = is_string($_GET['message'] ?? null) ? $_GET['message'] : '';
$message = '';
if ($error === '' && $messageCode === 'renamed') {
	$message = 'Base cake renamed.';
} elseif ($error === '' && $messageCode === 'prices') {
	$message = 'Prices saved.';
}

$families = [];   // ccf-Id of a card => row + sizes + priced
$loadError = '';
try {
	$added = kioskCustomSyncFromRecipes($conn);
	if ($added > 0 && $message === '' && $error === '') {
		$message = 'New Custom Cake recipes from Inventory were added here. Set their prices to sell them on the kiosk.';
	}

	$familyResult = $conn->query(
		'SELECT `ccf-Id`, `ccf-Name`, `rec-Id` FROM `m13.5-custom_cake_family`
		 WHERE `ccf-ShownIn` IS NULL
		 ORDER BY `ccf-Name`, `ccf-Id`'
	);
	while ($row = $familyResult->fetch_assoc()) {
		$families[(int)$row['ccf-Id']] = $row + ['sizes' => [], 'priced' => 0];
	}
	$variantResult = $conn->query(
		'SELECT v.`ccv-Id`, COALESCE(f.`ccf-ShownIn`, f.`ccf-Id`) AS `card`, v.`ccv-variant`, v.`ccv-Price`
		 FROM `m13.6-custom_cake_variant` v
		 JOIN `m13.5-custom_cake_family` f ON f.`ccf-Id` = v.`ccf-Id`
		 ORDER BY `card`, v.`ccv-variant`, v.`ccv-Id`'
	);
	while ($row = $variantResult->fetch_assoc()) {
		$familyKey = (int)$row['card'];
		if (!isset($families[$familyKey])) {
			continue;
		}
		$families[$familyKey]['sizes'][] = $row;
		if ($row['ccv-Price'] !== null) {
			$families[$familyKey]['priced']++;
		}
	}
} catch (mysqli_sql_exception $exception) {
	error_log('Custom cake setup could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'The base cakes could not be loaded. Check the PHP error log for database details.';
}

// One base cake is open (its sizes and prices), or none (the grid of base cakes). A link to a base
// cake shown on another card opens that card.
if ($familyId > 0 && !isset($families[$familyId]) && $loadError === '') {
	$cardQuery = $conn->prepare('SELECT `ccf-ShownIn` FROM `m13.5-custom_cake_family` WHERE `ccf-Id` = ? LIMIT 1');
	$cardQuery->bind_param('i', $familyId);
	$cardQuery->execute();
	$familyId = (int)($cardQuery->get_result()->fetch_row()[0] ?? $familyId);
	$cardQuery->close();
}
$family = ($familyId > 0 && isset($families[$familyId])) ? $families[$familyId] : null;
if ($family === null && $familyId > 0 && $error === '' && $loadError === '') {
	$error = 'That base cake was not found.';
}
$pageTitle = $family !== null ? (string)$family['ccf-Name'] : 'Custom Cake Setup';
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= kioskEscape($pageTitle) ?> · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		/* The grid of base cakes: the same cards as the Inventory recipe pages (invtest/ritem.php). */
		.setup-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 14px; }
		.cl-card.setup-card { display: flex; flex-direction: row; align-items: center; gap: 14px; min-width: 0; min-height: 76px; padding: 14px 16px; }
		.setup-icon { display: grid; flex: 0 0 44px; place-items: center; width: 44px; height: 44px; border-radius: 12px; background: var(--cl-accent-soft); color: var(--cl-accent); }
		.setup-icon .cl-icon { width: 22px; height: 22px; }
		.setup-name { display: grid; gap: 2px; min-width: 0; color: var(--cl-ink); font-weight: 600; line-height: 1.3; overflow-wrap: anywhere; }
		.setup-name small { color: var(--cl-muted); font-size: .82rem; font-weight: 500; }
		.setup-name small.is-on { color: var(--cl-success, #1e7a46); }
		/* One base cake: its sizes and prices. */
		.setup-prices { max-width: 640px; margin: 0; }
		.setup-prices th:last-child, .setup-prices td:last-child { text-align: right; }
		.setup-price { display: inline-flex; align-items: center; gap: 6px; }
		.setup-price span { color: var(--cl-muted); font-weight: 600; }
		.setup-price input { width: 130px; text-align: right; font-variant-numeric: tabular-nums; }
		.setup-save { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-top: 14px; }
		.setup-save p { margin: 0; color: var(--cl-muted); font-size: .88rem; }
		.dialog-title { margin: 0 0 16px; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/../kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<?php if ($family !== null): ?>
					<?= clCrumbs([['Custom Cake Setup', 'citem.php'], [$family['ccf-Name']]]) ?>
					<h1 class="cl-title"><?= kioskEscape($family['ccf-Name']) ?></h1>
					<p class="cl-subtitle">Set a price for each size. A size without a price is not shown on the kiosk.</p>
				<?php else: ?>
					<p class="cl-eyebrow">Kiosk</p>
					<h1 class="cl-title">Custom Cake Setup</h1>
					<p class="cl-subtitle">Pick a base cake to set its prices.</p>
				<?php endif; ?>
			</div>
			<?php if ($family !== null): ?>
				<div class="cl-page-actions">
					<button id="renameBtn" class="cl-btn cl-btn-secondary" type="button">Rename</button>
				</div>
			<?php endif; ?>
		</header>
		<?php if ($message !== ''): ?><p class="cl-alert cl-alert-success" role="status"><?= kioskEscape($message) ?></p><?php endif; ?>
		<?php if ($error !== '' && $errorAction !== 'rename'): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($error) ?></p><?php endif; ?>
		<?php if ($loadError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></p><?php endif; ?>

		<?php if ($loadError !== ''): ?>
		<?php elseif ($family === null): ?>
			<?php if ($families === []): ?>
				<p class="cl-alert cl-alert-info">No base cakes yet. Add recipes to the Custom Cake category in Inventory and they will be listed here.</p>
			<?php endif; ?>
			<div class="setup-grid">
				<?php foreach ($families as $familyKey => $row): ?>
					<?php $sizeCount = count($row['sizes']); ?>
					<a class="cl-card setup-card" href="citem.php?family=<?= $familyKey ?>">
						<span class="setup-icon" aria-hidden="true"><?= clIcon('cake') ?></span>
						<span class="setup-name">
							<?= kioskEscape($row['ccf-Name']) ?>
							<?php if ($sizeCount === 0): ?>
								<small>No sizes in Inventory yet</small>
							<?php elseif ($row['priced'] === 0): ?>
								<small>Not on the kiosk · no prices</small>
							<?php else: ?>
								<small class="is-on">On the kiosk · <?= (int)$row['priced'] ?> of <?= $sizeCount ?> priced</small>
							<?php endif; ?>
						</span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php elseif ($family['sizes'] === []): ?>
			<p class="cl-alert cl-alert-info">This recipe has no variants yet. Add them in Inventory and they will be listed here.</p>
		<?php else: ?>
			<form class="setup-prices" method="post" action="citem.php?family=<?= $familyId ?>">
				<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
				<input type="hidden" name="action" value="save_prices">
				<input type="hidden" name="family_id" value="<?= $familyId ?>">
				<div class="cl-table-wrap">
					<table class="cl-table">
						<thead>
							<tr>
								<th>Size and foundation</th>
								<th>Price</th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ($family['sizes'] as $size): ?>
							<?php
							$sizeId = (int)$size['ccv-Id'];
							$savedPrice = $size['ccv-Price'] === null ? '' : number_format((float)$size['ccv-Price'], 2, '.', '');
							$fieldValue = array_key_exists($sizeId, $typedPrices) ? $typedPrices[$sizeId] : $savedPrice;
							?>
							<tr>
								<td class="cl-strong"><?= kioskEscape($size['ccv-variant']) ?></td>
								<td>
									<label class="setup-price">
										<span aria-hidden="true">₱</span>
										<input name="price[<?= $sizeId ?>]" type="text" inputmode="decimal" autocomplete="off" placeholder="No price"
											pattern="\s*\d{1,3}(,?\d{3})*(\.\d{1,2})?\s*" title="An amount such as 850 or 1250.50; blank keeps the size off the kiosk"
											value="<?= kioskEscape($fieldValue) ?>" aria-label="Price of <?= kioskEscape($size['ccv-variant']) ?>">
									</label>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<div class="setup-save">
					<p><?= (int)$family['priced'] ?> of <?= count($family['sizes']) ?> sizes are on the kiosk.</p>
					<button class="cl-btn cl-btn-primary" type="submit">Save prices</button>
				</div>
			</form>
		<?php endif; ?>
	</main>

	<?php if ($family !== null): ?>
		<dialog id="renameDialog" class="cl-dialog" aria-labelledby="rename-title">
			<h2 id="rename-title" class="dialog-title">Rename base cake</h2>
			<form method="post" action="citem.php?family=<?= $familyId ?>">
				<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
				<input type="hidden" name="action" value="rename_family">
				<input type="hidden" name="family_id" value="<?= $familyId ?>">
				<?php if ($error !== '' && $errorAction === 'rename'): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($error) ?></p><?php endif; ?>
				<div class="cl-field">
					<label for="family-name">Name shown on the kiosk</label>
					<input id="family-name" name="family_name" minlength="2" maxlength="100" value="<?= kioskEscape($typedName ?? $family['ccf-Name']) ?>" required>
				</div>
				<div class="cl-dialog-actions">
					<button type="button" id="renameCancel" class="cl-btn cl-btn-secondary">Cancel</button>
					<button type="submit" class="cl-btn cl-btn-primary">Save</button>
				</div>
			</form>
		</dialog>
		<script>
			(function () {
				const dialog = document.getElementById('renameDialog');
				document.getElementById('renameBtn').addEventListener('click', () => dialog.showModal());
				document.getElementById('renameCancel').addEventListener('click', () => dialog.close());
				// Clicking the backdrop (outside the dialog box) closes it, as on the Inventory pages.
				dialog.addEventListener('click', (event) => {
					const box = dialog.getBoundingClientRect();
					const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
					if (event.target === dialog && outside) dialog.close();
				});
				// A refused name is shown where it was typed.
				if (<?= $errorAction === 'rename' && $error !== '' ? 'true' : 'false' ?>) dialog.showModal();
			}());
		</script>
	<?php endif; ?>
</body>
</html>
