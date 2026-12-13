<?php
// kstock_view.php - the stock page shared by
//   standard/scstock.php       ($kioskStockKind = 'standard', table m13.4-cakefamily_stock)
//   custom/cproductstock.php   ($kioskStockKind = 'custom',   table m10.3-kproduct_stock)
// Stock arrives from Dispatch Receiving (one row per received batch) and leaves when an order
// is finished in Order Pending. A batch counts until the day before its expiry date.
require_once __DIR__ . '/kiosk_auth.php';
kioskRequireShift();

$isCustom = ($kioskStockKind ?? 'standard') === 'custom';
$pageFile = $isCustom ? 'cproductstock.php' : 'scstock.php';
$pageTitle = $isCustom ? 'Custom Cake Stock' : 'Standard Cake Stock';
$showAll = ($_GET['show'] ?? '') === 'all';

$products = [];
$batches = [];
$loadError = '';

try {
	if ($isCustom) {
		$productSql =
			'SELECT v.`ccv-Id` AS `productId`, v.`recvar-Id` AS `recipeVariantId`,
			        f.`ccf-Name` AS `name`, v.`ccv-variant` AS `variant`,
			        COALESCE(SUM(CASE WHEN s.`ptc-Expiry` > CURDATE() THEN s.`kps-Qty` ELSE 0 END), 0) AS `available`,
			        COALESCE(SUM(CASE WHEN s.`ptc-Expiry` <= CURDATE() THEN s.`kps-Qty` ELSE 0 END), 0) AS `expired`,
			        MIN(CASE WHEN s.`ptc-Expiry` > CURDATE() AND s.`kps-Qty` > 0 THEN s.`ptc-Expiry` END) AS `nextExpiry`
			 FROM `m13.6-custom_cake_variant` v
			 JOIN `m13.5-custom_cake_family` own ON own.`ccf-Id` = v.`ccf-Id`
			 JOIN `m13.5-custom_cake_family` f ON f.`ccf-Id` = COALESCE(own.`ccf-ShownIn`, own.`ccf-Id`)
			 LEFT JOIN `m10.3-kproduct_stock` s ON s.`ccv-Id` = v.`ccv-Id`
			 GROUP BY v.`ccv-Id`, v.`recvar-Id`, f.`ccf-Name`, v.`ccv-variant`
			 ORDER BY f.`ccf-Name`, v.`ccv-Id`';
		$demandSql =
			'SELECT a.`cca-Product-Id` AS `recipeVariantId`,
			        SUM(c.`kcc-Qty` - COALESCE(x.`voided`, 0)) AS `needed`
			 FROM `m14.6-kcustom_cart_item` c
			 JOIN `m13.7-custom_cake_addition` a ON a.`cca-Id` = c.`cca-Id`
			 JOIN `m14.3-kiosktransaction_master` t ON t.`kcm-OrderId` = c.`kcm-OrderId`
			 JOIN `m14.4-kioskorder_master` o ON o.`ktm-TransactionId` = t.`ktm-TransactionId`
			 LEFT JOIN (SELECT `kcc-Id`, SUM(`kvm-Quantity`) AS `voided`
			            FROM `m14.5-kioskvoid_master`
			            WHERE `kvm-VoidType` = \'Post-Checkout\' AND `kcc-Id` IS NOT NULL
			            GROUP BY `kcc-Id`) x ON x.`kcc-Id` = c.`kcc-Id`
			 WHERE o.`kom-Status` = \'Order Pending\'
			 GROUP BY a.`cca-Product-Id`';
		$batchSql =
			'SELECT s.`kps-Id` AS `stockId`, s.`ccv-Id` AS `productId`, s.`kps-Qty` AS `quantity`,
			        s.`ptc-Expiry` AS `expiry`, (s.`ptc-Expiry` <= CURDATE()) AS `isExpired`,
			        d.`kdr-Timestamp` AS `received`, d.`kdr-ReceivedQty` AS `receivedQty`
			 FROM `m10.3-kproduct_stock` s
			 LEFT JOIN `m19-kdispatch_record` d ON d.`kdr-Id` = s.`kdr-Id`
			 WHERE s.`kps-Qty` > 0
			 ORDER BY s.`ptc-Expiry` ASC, s.`kps-Id` ASC';
	} else {
		$productSql =
			'SELECT v.`cfv-Id` AS `productId`, v.`recvar-Id` AS `recipeVariantId`,
			        r.`rec-Name` AS `name`, COALESCE(rv.`recvar-Type`, v.`recvar-Id`) AS `variant`,
			        COALESCE(SUM(CASE WHEN s.`cfs-Expiry` > CURDATE() THEN s.`cfs-Qty` ELSE 0 END), 0) AS `available`,
			        COALESCE(SUM(CASE WHEN s.`cfs-Expiry` <= CURDATE() THEN s.`cfs-Qty` ELSE 0 END), 0) AS `expired`,
			        MIN(CASE WHEN s.`cfs-Expiry` > CURDATE() AND s.`cfs-Qty` > 0 THEN s.`cfs-Expiry` END) AS `nextExpiry`
			 FROM `m13.3-cakefamily_variant` v
			 JOIN `m13.2-cakefamily_item` i ON i.`cfi-Id` = v.`cfi-Id`
			 JOIN `m22-recipe_master` r ON r.`rec-Id` = i.`rec-Id`
			 LEFT JOIN `m222-recipe_variant3` rv ON rv.`recvar-Id` = v.`recvar-Id`
			 LEFT JOIN `m13.4-cakefamily_stock` s ON s.`cfv-Id` = v.`cfv-Id`
			 GROUP BY v.`cfv-Id`, v.`recvar-Id`, r.`rec-Name`, rv.`recvar-Type`
			 ORDER BY r.`rec-Name`, v.`cfv-Id`';
		$demandSql =
			'SELECT i.`kci-ProductId` AS `recipeVariantId`,
			        SUM(i.`kci-Quantity` - COALESCE(x.`voided`, 0)) AS `needed`
			 FROM `m14.2-kioskcart_item` i
			 JOIN `m14.3-kiosktransaction_master` t ON t.`kcm-OrderId` = i.`kcm-OrderId`
			 JOIN `m14.4-kioskorder_master` o ON o.`ktm-TransactionId` = t.`ktm-TransactionId`
			 LEFT JOIN (SELECT `kci-ItemId`, SUM(`kvm-Quantity`) AS `voided`
			            FROM `m14.5-kioskvoid_master`
			            WHERE `kvm-VoidType` = \'Post-Checkout\' AND `kci-ItemId` IS NOT NULL
			            GROUP BY `kci-ItemId`) x ON x.`kci-ItemId` = i.`kci-ItemId`
			 WHERE o.`kom-Status` = \'Order Pending\'
			 GROUP BY i.`kci-ProductId`';
		$batchSql =
			'SELECT s.`cfs-Id` AS `stockId`, s.`cfv-Id` AS `productId`, s.`cfs-Qty` AS `quantity`,
			        s.`cfs-Expiry` AS `expiry`, (s.`cfs-Expiry` <= CURDATE()) AS `isExpired`,
			        d.`kdr-Timestamp` AS `received`, d.`kdr-ReceivedQty` AS `receivedQty`
			 FROM `m13.4-cakefamily_stock` s
			 LEFT JOIN `m19-kdispatch_record` d ON d.`kdr-Id` = s.`kdr-Id`
			 WHERE s.`cfs-Qty` > 0
			 ORDER BY s.`cfs-Expiry` ASC, s.`cfs-Id` ASC';
	}

	$demand = [];
	$demandResult = $conn->query($demandSql);
	while ($row = $demandResult->fetch_assoc()) {
		$demand[(string)$row['recipeVariantId']] = max(0, (int)$row['needed']);
	}

	$productNames = [];
	$productResult = $conn->query($productSql);
	while ($row = $productResult->fetch_assoc()) {
		$row['available'] = (int)$row['available'];
		$row['expired'] = (int)$row['expired'];
		$row['needed'] = $demand[(string)$row['recipeVariantId']] ?? 0;
		$productNames[(int)$row['productId']] = $row['name'] . ' — ' . $row['variant'];
		$products[] = $row;
	}

	$batchResult = $conn->query($batchSql);
	while ($row = $batchResult->fetch_assoc()) {
		$row['label'] = $productNames[(int)$row['productId']] ?? 'Unknown cake';
		$batches[] = $row;
	}
} catch (mysqli_sql_exception $exception) {
	error_log('Kiosk stock could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$loadError = 'Stock could not be loaded. Please try again.';
}

$totalUnits = 0;
$totalNeeded = 0;
$totalExpired = 0;
$cakesInStock = 0;
$shortCakes = 0;
foreach ($products as $product) {
	$totalUnits += $product['available'];
	$totalNeeded += $product['needed'];
	$totalExpired += $product['expired'];
	$cakesInStock += $product['available'] > 0 ? 1 : 0;
	$shortCakes += $product['needed'] > $product['available'] ? 1 : 0;
}
$visibleProducts = $showAll
	? $products
	: array_values(array_filter(
		$products,
		static fn(array $product): bool => $product['available'] > 0 || $product['expired'] > 0 || $product['needed'] > 0
	));
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?= kioskEscape($pageTitle) ?> · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		.stock-kpis { margin-bottom: 16px; }
		.stock-section { margin-top: 16px; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Supply · Inventory</p>
				<h1 class="cl-title"><?= kioskEscape($pageTitle) ?></h1>
				<p class="cl-subtitle"><?= $isCustom
					? 'Custom base cakes received from the kitchen, by size and foundation. They are used when a custom order is finished.'
					: 'Standard cakes received from the kitchen, by size. They are used when an order is finished.' ?></p>
			</div>
			<div class="cl-page-actions">
				<a class="cl-btn cl-btn-secondary" href="<?= KIOSK_BASE ?>/kinventory.php"><?= clIcon('arrow-left') ?>Inventory</a>
				<a class="cl-btn cl-btn-secondary" href="<?= KIOSK_BASE ?>/kdispatchreceiver.php"><?= clIcon('truck') ?>Dispatch Receiving</a>
			</div>
		</header>
		<?php if ($loadError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></p><?php endif; ?>

		<div class="cl-grid cl-grid-4 stock-kpis">
			<article class="cl-kpi">
				<h2 class="cl-kpi-label">Units in stock</h2>
				<p class="cl-kpi-value"><?= number_format($totalUnits) ?></p>
				<p class="cl-kpi-note"><?= number_format($cakesInStock) ?> cake size<?= $cakesInStock === 1 ? '' : 's' ?> available</p>
				<span class="cl-kpi-icon"><?= clIcon('box') ?></span>
			</article>
			<article class="cl-kpi">
				<h2 class="cl-kpi-label">Needed for pending orders</h2>
				<p class="cl-kpi-value"><?= number_format($totalNeeded) ?></p>
				<p class="cl-kpi-note">Paid orders waiting in Order Pending</p>
				<span class="cl-kpi-icon"><?= clIcon('clipboard') ?></span>
			</article>
			<article class="cl-kpi<?= $shortCakes > 0 ? ' cl-kpi-danger' : '' ?>">
				<h2 class="cl-kpi-label">Short for orders</h2>
				<p class="cl-kpi-value"><?= number_format($shortCakes) ?></p>
				<p class="cl-kpi-note">Cake sizes with less stock than ordered</p>
				<span class="cl-kpi-icon"><?= clIcon('alert') ?></span>
			</article>
			<article class="cl-kpi">
				<h2 class="cl-kpi-label">Expired units</h2>
				<p class="cl-kpi-value"><?= number_format($totalExpired) ?></p>
				<p class="cl-kpi-note">Not counted as stock</p>
				<span class="cl-kpi-icon"><?= clIcon('clock') ?></span>
			</article>
		</div>

		<section class="cl-card cl-card-flush" aria-labelledby="stock-heading">
			<div class="cl-card-header">
				<div>
					<h2 class="cl-card-title" id="stock-heading">Stock by cake</h2>
					<p class="cl-card-subtitle"><?= $showAll ? 'Every cake size on the kiosk.' : 'Cake sizes with stock or with pending orders.' ?></p>
				</div>
				<nav class="cl-tabs" aria-label="Which cakes to list">
					<a href="<?= $pageFile ?>"<?= $showAll ? '' : ' aria-current="page"' ?>>With stock or orders</a>
					<a href="<?= $pageFile ?>?show=all"<?= $showAll ? ' aria-current="page"' : '' ?>>All cakes</a>
				</nav>
			</div>
			<div class="cl-table-wrap">
				<table class="cl-table">
					<thead>
						<tr>
							<th>Cake</th>
							<th><?= $isCustom ? 'Size and foundation' : 'Size' ?></th>
							<th class="cl-num">In stock</th>
							<th class="cl-num">Needed</th>
							<th>Earliest expiry</th>
							<th>Status</th>
						</tr>
					</thead>
					<tbody>
					<?php if ($visibleProducts === []): ?>
						<tr><td colspan="6" class="cl-empty"><strong>No stock yet</strong>Receive a kiosk dispatch in Dispatch Receiving to add stock.</td></tr>
					<?php else: ?>
						<?php foreach ($visibleProducts as $product): ?>
							<?php
							$short = $product['needed'] - $product['available'];
							if ($short > 0) {
								$status = ['Short by ' . $short, 'cl-tag-danger'];
							} elseif ($product['available'] > 0) {
								$status = ['In stock', 'cl-tag-success'];
							} elseif ($product['expired'] > 0) {
								$status = ['Expired', 'cl-tag-warning'];
							} else {
								$status = ['No stock', 'cl-tag-neutral'];
							}
							?>
							<tr>
								<td class="cl-strong"><?= kioskEscape($product['name']) ?></td>
								<td><?= kioskEscape($product['variant']) ?></td>
								<td class="cl-num"><?= number_format($product['available']) ?></td>
								<td class="cl-num"><?= $product['needed'] > 0 ? number_format($product['needed']) : '—' ?></td>
								<td class="kiosk-nowrap"><?= $product['nextExpiry'] !== null ? kioskEscape(date('M j, Y', strtotime((string)$product['nextExpiry']))) : '—' ?></td>
								<td><span class="cl-tag <?= $status[1] ?>"><?= kioskEscape($status[0]) ?></span><?php if ($product['expired'] > 0 && $status[0] !== 'Expired'): ?> <span class="cl-tag cl-tag-warning"><?= (int)$product['expired'] ?> expired</span><?php endif; ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</section>

		<section class="cl-card cl-card-flush stock-section" aria-labelledby="batch-heading">
			<div class="cl-card-header">
				<div>
					<h2 class="cl-card-title" id="batch-heading">Batches on hand</h2>
					<p class="cl-card-subtitle">Each received dispatch is a batch. The batch that expires soonest is used first.</p>
				</div>
			</div>
			<div class="cl-table-wrap">
				<table class="cl-table">
					<thead>
						<tr>
							<th>Received</th>
							<th>Cake</th>
							<th class="cl-num">Received qty</th>
							<th class="cl-num">Left</th>
							<th>Expiration date</th>
							<th>Status</th>
						</tr>
					</thead>
					<tbody>
					<?php if ($batches === []): ?>
						<tr><td colspan="6" class="cl-empty"><strong>No batches on hand</strong>Batches appear here after a dispatch is received.</td></tr>
					<?php else: ?>
						<?php foreach ($batches as $batch): ?>
							<tr>
								<td class="cl-muted kiosk-nowrap"><?= $batch['received'] !== null ? kioskEscape(date('M j, Y g:i A', strtotime((string)$batch['received']))) : '—' ?></td>
								<td class="cl-strong"><?= kioskEscape($batch['label']) ?></td>
								<td class="cl-num"><?= $batch['receivedQty'] !== null ? (int)$batch['receivedQty'] : '—' ?></td>
								<td class="cl-num"><?= (int)$batch['quantity'] ?></td>
								<td class="kiosk-nowrap"><?= kioskEscape(date('M j, Y', strtotime((string)$batch['expiry']))) ?></td>
								<td><span class="cl-tag <?= (int)$batch['isExpired'] === 1 ? 'cl-tag-warning' : 'cl-tag-success' ?>"><?= (int)$batch['isExpired'] === 1 ? 'Expired' : 'Good' ?></span></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</section>
	</main>
</body>
</html>
