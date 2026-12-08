<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();
?>
<?php
function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$activeView = $_GET['view'] ?? 'incoming';
if (!in_array($activeView, ['incoming', 'inventory'], true)) {
	$activeView = 'incoming';
}

$views = [
	'incoming' => [
		'label' => 'Incoming',
		'file' => 'incoming.php?embedded=1',
	],
	'inventory' => [
		'label' => 'Inventory',
		'file' => 'inventory.php?embedded=1',
	],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Supply · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		/* The section is a separate page shown in a frame; it draws its own cards on the cream canvas. */
		.supply-content { display: block; width: 100%; min-height: 420px; border: 0; background: transparent; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/pos_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Point of Sale</p>
				<h1 class="cl-title">Supply</h1>
				<p class="cl-subtitle">Incoming dispatches to receive and the products on hand at this branch.</p>
			</div>
		</header>
		<nav class="cl-pagetabs" aria-label="Supply sections">
			<?php foreach ($views as $view => $details): ?>
				<a href="supply.php?view=<?php echo e($view); ?>"<?php echo $activeView === $view ? ' aria-current="page"' : ''; ?>><?php echo e($details['label']); ?></a>
			<?php endforeach; ?>
		</nav>
		<iframe class="supply-content" data-cl-autoheight
			src="<?php echo e($views[$activeView]['file']); ?>"
			title="<?php echo e($views[$activeView]['label']); ?>">
		</iframe>
	</main>
	<?php clFrameAutoHeightScript(); ?>
</body>
</html>