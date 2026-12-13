<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();
require_once __DIR__ . '/db.php';

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function bindDispatchParams(mysqli_stmt $statement, string $types, array &$values): void
{
	$params = [$types];
	foreach ($values as $key => &$value) {
		$params[] = &$value;
	}
	unset($value);
	if (!call_user_func_array([$statement, 'bind_param'], $params)) {
		throw new mysqli_sql_exception('Dispatch query parameters could not be bound.');
	}
}

function dispatchPageUrl(string $status, string $fromDate, string $toDate, int $page): string
{
	$params = ['status' => $status];
	if ($status !== 'pending') {
		if ($fromDate !== '') $params['from'] = $fromDate;
		if ($toDate !== '') $params['to'] = $toDate;
	}
	if ($page > 1) $params['page'] = $page;
	return 'dispatchlog.php?' . http_build_query($params);
}

function isValidDispatchDate(string $value): bool
{
	$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
	$errors = $date !== false ? DateTimeImmutable::getLastErrors() : false;
	return $date !== false
		&& $date->format('Y-m-d') === $value
		&& ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	invtestRequireStaff();
	$finishedGoodInput = $_POST['fgm-Id'] ?? '';
	$quantityInput = $_POST['dispatch-Qty'] ?? '';
	$channelInput = $_POST['dispatch-Channel'] ?? '';
	$finishedGoodId = is_string($finishedGoodInput)
		? filter_var($finishedGoodInput, FILTER_VALIDATE_INT)
		: false;
	$quantity = is_string($quantityInput)
		? filter_var($quantityInput, FILTER_VALIDATE_INT)
		: false;
	$channel = is_string($channelInput) && in_array($channelInput, ['POS-Retail', 'POS-Kiosk'], true)
		? $channelInput
		: false;

	if ($finishedGoodId === false || $finishedGoodId < 1) {
		$error = 'Select a valid finished-goods record.';
	} elseif ($quantity === false || $quantity < 1) {
		$error = 'Dispatch quantity must be a whole number greater than zero.';
	} elseif ($channel === false) {
		$error = 'Select a valid dispatch channel.';
	} else {
		$transactionStarted = false;
		try {
			$conn->begin_transaction();
			$transactionStarted = true;

			$lookup = $conn->prepare(
				'SELECT fg.`fgm-QtyStock`, fg.`fgm-Status`,
				        (fg.`fgm-ExpiryDate` > CURDATE()) AS `is-unexpired`,
				        b.`recvar-Id`, v.`rec-Id`, v.`recvar-Type`,
				        r.`rec-Name`, r.`reccat-Id`
				 FROM `m4-finishedgoods_master` fg
				 JOIN `m33-production_log` pl ON pl.`prodlog-Id` = fg.`prodlog-Id`
				 JOIN `m3-production_batch` b ON b.`prodbatch-Id` = pl.`prodbatch-Id`
				 JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = b.`recvar-Id`
				 JOIN `m22-recipe_master` r ON r.`rec-Id` = v.`rec-Id`
				 WHERE fg.`fgm-Id` = ?
				 FOR UPDATE'
			);
			$lookup->bind_param('i', $finishedGoodId);
			$lookup->execute();
			$record = $lookup->get_result()->fetch_assoc();
			$lookup->close();

			// Units already sent in Pending dispatches are reserved: stock is only
			// deducted when the POS accepts, so they must not be dispatched again.
			$pendingQuantity = 0;
			if ($record) {
				$pendingLookup = $conn->prepare(
					'SELECT COALESCE(SUM(`dl-QtyToSend`), 0) AS `pending-qty`
					 FROM `m8-dispatch_log`
					 WHERE `fgm-Id` = ? AND `dl-Status` = \'Pending\''
				);
				$pendingLookup->bind_param('i', $finishedGoodId);
				$pendingLookup->execute();
				$pendingQuantity = (int)$pendingLookup->get_result()->fetch_assoc()['pending-qty'];
				$pendingLookup->close();
			}
			$availableQuantity = $record ? (int)$record['fgm-QtyStock'] - $pendingQuantity : 0;

			// The kiosk receives a dispatch into its standard cake stock (m13.4) or its custom
			// cake stock (m10.3), so the batch's recipe variant must be one of its cakes.
			$kioskMatches = 0;
			if ($record && $channel === 'POS-Kiosk') {
				$kioskLookup = $conn->prepare(
					'SELECT (SELECT COUNT(*) FROM `m13.3-cakefamily_variant` WHERE `recvar-Id` = ?)
					      + (SELECT COUNT(*) FROM `m13.6-custom_cake_variant` WHERE `recvar-Id` = ?) AS `matches`'
				);
				$kioskVariantId = (string)$record['recvar-Id'];
				$kioskLookup->bind_param('ss', $kioskVariantId, $kioskVariantId);
				$kioskLookup->execute();
				$kioskMatches = (int)$kioskLookup->get_result()->fetch_assoc()['matches'];
				$kioskLookup->close();
			}

			// The POS can only receive a dispatch that matches one of its products,
			// so check that here instead of leaving a dispatch it cannot accept.
			$productMatches = 0;
			if ($record && $channel === 'POS-Retail') {
				$productLookup = $conn->prepare(
					'SELECT COUNT(*) AS `matches`
					 FROM `m10.1-product_information` p
					 JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
					 WHERE c.`reccat-Id` = ?
					   AND p.`pti-Name` = ?
					   AND p.`pti-Variant` <=> ?'
				);
				$recipeCategoryId = (string)$record['reccat-Id'];
				$productName = (string)$record['rec-Name'];
				$productVariant = $record['recvar-Type'];
				$productLookup->bind_param('sss', $recipeCategoryId, $productName, $productVariant);
				$productLookup->execute();
				$productMatches = (int)$productLookup->get_result()->fetch_assoc()['matches'];
				$productLookup->close();
			}

			if (!$record) {
				$error = 'The finished-goods record or its recipe information could not be found.';
			} elseif ((int)$record['fgm-QtyStock'] < 1
				|| (int)$record['is-unexpired'] !== 1
				|| $record['fgm-Status'] === 'Dispatched') {
				$error = 'This finished-goods record is not available for dispatch.';
			} elseif ($availableQuantity < 1) {
				$error = 'All ' . (int)$record['fgm-QtyStock'] . ' unit(s) of this batch are already in pending dispatches.';
			} elseif ($quantity > $availableQuantity) {
				$error = 'Dispatch quantity cannot exceed the available quantity of ' . $availableQuantity
					. ($pendingQuantity > 0 ? ' (' . $pendingQuantity . ' already pending).' : '.');
			} elseif ($channel === 'POS-Kiosk' && $kioskMatches === 0) {
				$error = 'The kiosk has no standard or custom cake for "' . $record['rec-Name'] . '" ('
					. ($record['recvar-Type'] ?? 'no variant') . '), so it could not receive this dispatch.';
			} elseif ($channel === 'POS-Retail' && $productMatches === 0) {
				$error = 'The POS has no product named "' . $record['rec-Name'] . '" ('
					. ($record['recvar-Type'] ?? 'no variant') . ') in the matching category. Add it in the POS before dispatching.';
			} elseif ($channel === 'POS-Retail' && $productMatches > 1) {
				$error = 'The POS has more than one product named "' . $record['rec-Name'] . '" ('
					. ($record['recvar-Type'] ?? 'no variant') . '). Remove the duplicate before dispatching.';
			} else {
				$insert = $conn->prepare(
					'INSERT INTO `m8-dispatch_log`
					 (`fgm-Id`, `rec-Id`, `dl-RecipeVariant`, `dl-Channel`, `dl-Timestamp`,
					  `dl-QtyToSend`, `dl-Received`, `dl-Status`)
					 VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, ?, 0, \'Pending\')'
				);
				$recipeId = (string)$record['rec-Id'];
				$recipeVariant = (string)$record['recvar-Id'];
				$insert->bind_param('isssi', $finishedGoodId, $recipeId, $recipeVariant, $channel, $quantity);
				$insert->execute();
				$insert->close();

				$conn->commit();
				$transactionStarted = false;
				// Stay on Finished Goods: the dispatch is made from there.
				header('Location: finishg.php?message=dispatch_logged');
				exit;
			}

			$conn->rollback();
			$transactionStarted = false;
		} catch (mysqli_sql_exception $exception) {
			if ($transactionStarted) {
				$conn->rollback();
			}
			$error = 'The dispatch could not be recorded: ' . $exception->getMessage();
		}
	}

	// A refused dispatch also goes back to Finished Goods, with the reason shown there.
	$_SESSION['invtest_dispatch_error'] = $error;
	header('Location: finishg.php');
	exit;
}

$statusOptions = [
	'pending' => 'Pending',
	'received' => 'Received',
	'cancelled' => 'Cancelled',
];
$statusInput = $_GET['status'] ?? 'pending';
$activeStatus = is_string($statusInput) && isset($statusOptions[strtolower(trim($statusInput))])
	? strtolower(trim($statusInput))
	: 'pending';
$activeStatusLabel = $statusOptions[$activeStatus];
$fromInput = $_GET['from'] ?? '';
$toInput = $_GET['to'] ?? '';
$fromDate = is_string($fromInput) ? trim($fromInput) : '';
$toDate = is_string($toInput) ? trim($toInput) : '';
$filterError = '';

if ($activeStatus !== 'pending') {
	if ((!is_string($fromInput) && $fromInput !== '') || (!is_string($toInput) && $toInput !== '')) {
		$filterError = 'Choose valid start and end dates.';
	} elseif (($fromDate !== '' && !isValidDispatchDate($fromDate))
		|| ($toDate !== '' && !isValidDispatchDate($toDate))) {
		$filterError = 'Choose valid start and end dates.';
	} elseif ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
		$filterError = 'The start date must be on or before the end date.';
	}
}

$pageInput = $_GET['page'] ?? '1';
$pageValue = is_string($pageInput) ? filter_var($pageInput, FILTER_VALIDATE_INT) : false;
$page = $pageValue !== false && $pageValue > 0 ? (int)$pageValue : 1;
$perPage = 10;
$totalDispatches = 0;
$dispatches = [];

if ($filterError === '') {
	try {
		$where = ['dl.`dl-Status` = ?'];
		$filterTypes = 's';
		$filterValues = [$activeStatusLabel];
		if ($activeStatus !== 'pending' && $fromDate !== '') {
			$where[] = 'dl.`dl-Timestamp` >= ?';
			$filterTypes .= 's';
			$filterValues[] = $fromDate . ' 00:00:00';
		}
		if ($activeStatus !== 'pending' && $toDate !== '') {
			$where[] = 'dl.`dl-Timestamp` < DATE_ADD(?, INTERVAL 1 DAY)';
			$filterTypes .= 's';
			$filterValues[] = $toDate;
		}
		$whereSql = implode(' AND ', $where);
		$fromSql = ' FROM `m8-dispatch_log` dl';

		$countStatement = $conn->prepare('SELECT COUNT(*) AS `total`' . $fromSql . ' WHERE ' . $whereSql);
		bindDispatchParams($countStatement, $filterTypes, $filterValues);
		$countStatement->execute();
		$totalDispatches = (int)$countStatement->get_result()->fetch_assoc()['total'];
		$countStatement->close();

		$totalPages = max(1, (int)ceil($totalDispatches / $perPage));
		$page = min($page, $totalPages);
		$offset = ($page - 1) * $perPage;
		$rowTypes = $filterTypes . 'ii';
		$rowValues = array_merge($filterValues, [$perPage, $offset]);
		$rowStatement = $conn->prepare(
			'SELECT dl.`dl-Id`, dl.`fgm-Id`, dl.`dl-Channel`, r.`rec-Name`, v.`recvar-Type`,
			        dl.`dl-Timestamp`, dl.`dl-QtyToSend`, dl.`dl-Received`, dl.`dl-Status`'
			. $fromSql .
			' LEFT JOIN `m22-recipe_master` r ON r.`rec-Id` = dl.`rec-Id`
			  LEFT JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = dl.`dl-RecipeVariant`
			 WHERE ' . $whereSql . '
			 ORDER BY dl.`dl-Timestamp` DESC, dl.`dl-Id` DESC
			 LIMIT ? OFFSET ?'
		);
		bindDispatchParams($rowStatement, $rowTypes, $rowValues);
		$rowStatement->execute();
		$dispatches = $rowStatement->get_result()->fetch_all(MYSQLI_ASSOC);
		$rowStatement->close();
	} catch (mysqli_sql_exception $exception) {
		http_response_code(500);
		die('Dispatch records could not be loaded: ' . e($exception->getMessage()));
	}
}

$totalPages = max(1, (int)ceil($totalDispatches / $perPage));
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Dispatch Log · CakeLab Inventory</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
	<style>
		.cl-table .cl-num { text-align: right; }
		.nowrap { white-space: nowrap; }
		.date-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin: 0; }
		.date-filter .cl-field { margin: 0; min-width: 160px; }
		.table-footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
		.pagination { display: flex; align-items: center; gap: 10px; margin: 0; }
		.pagination .disabled { pointer-events: none; }
	</style>
</head>
<body>
<?php include 'nav.php'; ?>
<main class="cl-main">
	<header class="cl-page-header">
		<div>
			<p class="cl-eyebrow">Records</p>
			<h1 class="cl-title">Dispatch log</h1>
			<p class="cl-subtitle">Finished goods sent from the kitchen to the shop.</p>
		</div>
		<div class="cl-page-actions">
			<a class="cl-btn cl-btn-secondary" href="finishg.php">Return to Finished Goods</a>
		</div>
	</header>
	<?php if ($error !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
	<?php if (($_GET['message'] ?? '') === 'dispatch_logged'): ?><div class="cl-alert cl-alert-success" role="status">Dispatch recorded as Pending.</div><?php endif; ?>
	<div class="cl-toolbar">
		<nav class="cl-tabs dispatch-tabs" aria-label="Dispatch status">
			<?php foreach ($statusOptions as $statusKey => $statusLabel): ?>
				<a class="<?php echo $activeStatus === $statusKey ? 'active' : ''; ?>"
					href="<?php echo e(dispatchPageUrl($statusKey, $fromDate, $toDate, 1)); ?>"
					<?php echo $activeStatus === $statusKey ? 'aria-current="page"' : ''; ?>><?php echo e($statusLabel); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php if ($activeStatus !== 'pending'): ?>
			<form class="date-filter" method="get" action="dispatchlog.php">
				<input type="hidden" name="status" value="<?php echo e($activeStatus); ?>">
				<div class="cl-field date-field">
					<label for="date-from">From</label>
					<input id="date-from" type="date" name="from" value="<?php echo e($fromDate); ?>">
				</div>
				<div class="cl-field date-field">
					<label for="date-to">To</label>
					<input id="date-to" type="date" name="to" value="<?php echo e($toDate); ?>">
				</div>
				<button class="cl-btn cl-btn-secondary" type="submit">Apply dates</button>
				<a class="cl-btn cl-btn-ghost" href="<?php echo e(dispatchPageUrl($activeStatus, '', '', 1)); ?>">Clear dates</a>
			</form>
		<?php endif; ?>
	</div>
	<?php if ($filterError !== ''): ?><div class="cl-alert cl-alert-danger" role="alert"><?php echo e($filterError); ?></div><?php endif; ?>
	<section class="cl-card cl-card-flush" aria-labelledby="dispatch-heading">
		<div class="cl-card-header">
			<h2 class="cl-card-title" id="dispatch-heading"><?php echo e($activeStatusLabel); ?> dispatches</h2>
		</div>
		<div class="cl-table-wrap">
			<table class="cl-table">
				<thead>
					<tr>
						<th>Timestamp</th>
						<th>Product name</th>
						<th>Product variant</th>
						<th>Channel</th>
						<th class="cl-num">Quantity to send</th>
						<th class="cl-num">Quantity received</th>
						<th>Status</th>
					</tr>
				</thead>
				<tbody>
				<?php if ($filterError !== ''): ?>
					<tr><td colspan="7" class="cl-empty"><strong>Check the dates</strong>Correct the date range to view dispatches.</td></tr>
				<?php elseif (count($dispatches) === 0): ?>
					<tr><td colspan="7" class="cl-empty"><strong>No dispatches</strong><?php echo $activeStatus === 'pending' ? 'There are no pending dispatches.' : 'There are no ' . strtolower(e($activeStatusLabel)) . ' dispatches for this timeframe.'; ?></td></tr>
				<?php else: ?>
					<?php foreach ($dispatches as $dispatch): ?>
						<?php $statusTone = ['pending' => 'cl-tag-warning', 'received' => 'cl-tag-success', 'cancelled' => 'cl-tag-danger'][strtolower((string)$dispatch['dl-Status'])] ?? 'cl-tag-neutral'; ?>
						<tr>
							<td class="cl-muted nowrap"><?php echo e($dispatch['dl-Timestamp']); ?></td>
							<td class="cl-strong"><?php echo e($dispatch['rec-Name'] ?? 'Unknown recipe'); ?></td>
							<td><?php echo e($dispatch['recvar-Type'] ?? 'Unknown variant'); ?></td>
							<td class="nowrap"><?php echo e($dispatch['dl-Channel']); ?></td>
							<td class="cl-num"><?php echo e($dispatch['dl-QtyToSend']); ?></td>
							<td class="cl-num"><?php echo e($dispatch['dl-Received']); ?></td>
							<td><span class="cl-tag <?php echo $statusTone; ?>"><?php echo e($dispatch['dl-Status']); ?></span></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<div class="cl-card-footer table-footer">
			<span>Total <?php echo e(strtolower($activeStatusLabel)); ?> dispatches: <strong><?php echo number_format($totalDispatches); ?></strong></span>
			<?php if ($totalPages > 1): ?>
				<nav class="pagination" aria-label="Dispatch pages">
					<a class="cl-btn cl-btn-secondary cl-btn-sm <?php echo $page <= 1 ? 'disabled' : ''; ?>"
						href="<?php echo e(dispatchPageUrl($activeStatus, $fromDate, $toDate, max(1, $page - 1))); ?>"
						<?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Previous</a>
					<span class="cl-muted">Page <?php echo e($page); ?> of <?php echo e($totalPages); ?></span>
					<a class="cl-btn cl-btn-secondary cl-btn-sm <?php echo $page >= $totalPages ? 'disabled' : ''; ?>"
						href="<?php echo e(dispatchPageUrl($activeStatus, $fromDate, $toDate, min($totalPages, $page + 1))); ?>"
						<?php echo $page >= $totalPages ? 'aria-disabled="true"' : ''; ?>>Next</a>
				</nav>
			<?php endif; ?>
		</div>
	</section>
</main>
</body>
</html>