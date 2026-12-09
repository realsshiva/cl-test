<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();

function e($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$embedded = ($_GET['embedded'] ?? '') === '1';
$activeViewInput = $_GET['view'] ?? 'xreport';
$activeView = is_string($activeViewInput) ? $activeViewInput : 'xreport';
$views = [
	'xreport' => ['label' => 'X-Report', 'file' => 'pxreport.php?embedded=1'],
	'zreport' => ['label' => 'Z-Report', 'file' => 'pzreport.php?embedded=1'],
];
if (!isset($views[$activeView])) {
	$activeView = 'xreport';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Shift Reports · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.report-switch { margin-bottom: 16px; }
		/* The report is a separate page shown in a frame; it draws its own cards on the cream canvas. */
		.report-content { display: block; width: 100%; min-height: 420px; border: 0; background: transparent; }
	</style>
</head>
<body<?= $embedded ? ' class="cl-embedded"' : '' ?>>
	<?php if (!$embedded): ?><?php include __DIR__ . '/pos_nav.php'; ?><?php endif; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Records</p>
				<h1 class="cl-title">Shift Reports</h1>
				<p class="cl-subtitle">X-reports for each cashier shift and the daily Z-report.</p>
			</div>
		</header>
		<nav class="cl-tabs report-switch" aria-label="Shift report type">
			<?php foreach ($views as $view => $details): ?>
				<a href="shifts.php?<?= $embedded ? 'embedded=1&amp;' : '' ?>view=<?= e($view) ?>"
					<?= $activeView === $view ? 'aria-current="page"' : '' ?>><?= e($details['label']) ?></a>
			<?php endforeach; ?>
		</nav>
		<iframe class="report-content" data-cl-autoheight src="<?= e($views[$activeView]['file']) ?>" title="<?= e($views[$activeView]['label']) ?>"></iframe>
	</main>
	<?php clFrameAutoHeightScript(); ?>
</body>
</html>
