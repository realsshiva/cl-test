<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();
?>
<?php
function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$activeViewInput = $_GET['view'] ?? 'dispatches';
$activeView = is_string($activeViewInput) ? $activeViewInput : 'dispatches';

$views = [
		'transaction' => [
		'label' => 'Transaction',
		'file' => 'transaction.php?embedded=1',
	],
	'dispatches' => [
		'label' => 'Dispatch Records',
		'file' => 'dprecords.php?embedded=1',
	],
	'waste' => [
		'label' => 'Product Waste',
		'file' => 'pos_waste.php?embedded=1',
	],
	'shifts' => [
		'label' => 'Shifts',
		'file' => 'shifts.php?embedded=1',
	],
	'void' => [
		'label' => 'Void Records',
		'file' => 'voidrecord.php?embedded=1',
	],
];

if (!isset($views[$activeView])) {
	$activeView = 'dispatches';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Records · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		/* The section is a separate page shown in a frame; it draws its own cards on the cream canvas. */
		.records-content { display: block; width: 100%; min-height: 420px; border: 0; background: transparent; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/pos_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Point of Sale</p>
				<h1 class="cl-title">Records</h1>
				<p class="cl-subtitle">Transactions, dispatches, waste, shifts and voids for this branch.</p>
			</div>
		</header>
		<nav class="cl-pagetabs" aria-label="Record sections">
			<?php foreach ($views as $view => $details): ?>
				<a href="records.php?view=<?php echo e($view); ?>"<?php echo $activeView === $view ? ' aria-current="page"' : ''; ?>><?php echo e($details['label']); ?></a>
			<?php endforeach; ?>
		</nav>
		<iframe class="records-content" data-cl-autoheight
			src="<?php echo e($views[$activeView]['file']); ?>"
			title="<?php echo e($views[$activeView]['label']); ?>">
		</iframe>
	</main>
	<?php clFrameAutoHeightScript(); ?>
</body>
</html>
