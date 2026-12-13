<?php
// kinventory.php - Inventory of the kiosk counter: the way in to its two stock pages,
//   standard/scstock.php       Standard Cake Stock   (m13.4-cakefamily_stock)
//   custom/cproductstock.php   Custom Cake Stock     (m10.3-kproduct_stock)
// Each page is a clickable card that shows how many units are in stock right now.
// A batch counts until the day before its expiry date (as in kstock_view.php).
require_once __DIR__ . '/kiosk_auth.php';
kioskRequireShift();

$cards = [
	'standard' => [
		'title' => 'Standard Cake Stock',
		'href' => KIOSK_BASE . '/standard/scstock.php',
		'icon' => 'cake',
		'text' => 'Ready-made cakes received from the kitchen, by size. They are used when an order is finished.',
		'sql' => 'SELECT COALESCE(SUM(`cfs-Qty`), 0) AS `units`,
		                 COUNT(DISTINCT CASE WHEN `cfs-Qty` > 0 THEN `cfv-Id` END) AS `sizes`
		          FROM `m13.4-cakefamily_stock`
		          WHERE `cfs-Expiry` > CURDATE()',
	],
	'custom' => [
		'title' => 'Custom Cake Stock',
		'href' => KIOSK_BASE . '/custom/cproductstock.php',
		'icon' => 'box',
		'text' => 'Custom base cakes received from the kitchen, by size and foundation. They are used when a custom order is finished.',
		'sql' => 'SELECT COALESCE(SUM(`kps-Qty`), 0) AS `units`,
		                 COUNT(DISTINCT CASE WHEN `kps-Qty` > 0 THEN `ccv-Id` END) AS `sizes`
		          FROM `m10.3-kproduct_stock`
		          WHERE `ptc-Expiry` > CURDATE()',
	],
];

$loadError = '';
foreach ($cards as $kind => $card) {
	$cards[$kind]['units'] = null;
	$cards[$kind]['sizes'] = null;
	try {
		$row = $conn->query($card['sql'])->fetch_assoc();
		$cards[$kind]['units'] = (int)$row['units'];
		$cards[$kind]['sizes'] = (int)$row['sizes'];
	} catch (mysqli_sql_exception $exception) {
		error_log('Kiosk inventory summary could not be loaded: ' . $exception->getMessage());
		$loadError = 'The stock counts could not be loaded. The stock pages can still be opened.';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Inventory · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		a.inv-card { display: flex; flex-direction: column; gap: 14px; height: 100%; }
		a.inv-card:focus-visible { border-color: var(--cl-accent); outline: 3px solid rgba(var(--cl-accent-rgb), .25); outline-offset: 1px; }
		.inv-card-top { display: flex; align-items: flex-start; gap: 14px; }
		.inv-card-icon { display: grid; place-items: center; flex: 0 0 48px; height: 48px; border-radius: var(--cl-radius); background: var(--cl-accent-soft); color: var(--cl-accent); }
		.inv-card-icon .cl-icon { width: 24px; height: 24px; }
		.inv-card-title { margin: 0; color: var(--cl-ink); font-size: 1.15rem; font-weight: 700; }
		.inv-card-text { margin: 4px 0 0; color: var(--cl-muted); font-size: .9rem; }
		.inv-card-foot { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 8px 16px; margin-top: auto; padding-top: 14px; border-top: 1px solid var(--cl-border); }
		.inv-card-count { margin: 0; color: var(--cl-muted); font-size: .85rem; }
		.inv-card-count strong { display: block; color: var(--cl-ink); font-size: 1.6rem; line-height: 1.15; font-variant-numeric: tabular-nums; }
		.inv-card-open { display: inline-flex; align-items: center; gap: 6px; color: var(--cl-accent); font-weight: 700; white-space: nowrap; }
		.inv-card-open .cl-icon { width: 18px; height: 18px; transition: transform .15s ease; }
		a.inv-card:hover .inv-card-open .cl-icon { transform: translateX(3px); }
	</style>
</head>
<body>
	<?php include __DIR__ . '/kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Supply</p>
				<h1 class="cl-title">Inventory</h1>
				<p class="cl-subtitle">The cakes on hand at the kiosk counter. Choose a stock list to see it by cake and by batch.</p>
			</div>
			<div class="cl-page-actions">
				<a class="cl-btn cl-btn-secondary" href="<?= KIOSK_BASE ?>/kdispatchreceiver.php"><?= clIcon('truck') ?>Dispatch Receiving</a>
			</div>
		</header>
		<?php if ($loadError !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($loadError) ?></p><?php endif; ?>

		<div class="cl-grid cl-grid-2">
			<?php foreach ($cards as $card): ?>
				<a class="cl-card inv-card" href="<?= kioskEscape($card['href']) ?>">
					<div class="inv-card-top">
						<span class="inv-card-icon"><?= clIcon($card['icon']) ?></span>
						<div>
							<h2 class="inv-card-title"><?= kioskEscape($card['title']) ?></h2>
							<p class="inv-card-text"><?= kioskEscape($card['text']) ?></p>
						</div>
					</div>
					<div class="inv-card-foot">
						<p class="inv-card-count">
							<?php if ($card['units'] !== null): ?>
								<strong><?= number_format($card['units']) ?></strong>
								unit<?= $card['units'] === 1 ? '' : 's' ?> in stock · <?= number_format($card['sizes']) ?> cake size<?= $card['sizes'] === 1 ? '' : 's' ?>
							<?php else: ?>
								Stock count unavailable
							<?php endif; ?>
						</p>
						<span class="inv-card-open">Open<?= clIcon('arrow-right') ?></span>
					</div>
				</a>
			<?php endforeach; ?>
		</div>
	</main>
</body>
</html>
