<?php
require_once __DIR__ . '/../invtest/auth.php';
invtestRequireStaff();
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Transaction History · CakeLab Sales</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('sales'); ?>
	<style>
		/* The channel list is a separate page shown in a frame; it draws its own cards on the cream canvas. */
		.channel-content { display: block; width: 100%; min-height: 420px; border: 0; background: transparent; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/snav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Sales</p>
				<h1 class="cl-title">Transaction History</h1>
				<p class="cl-subtitle">Point of sale transactions by channel.</p>
			</div>
		</header>
		<nav class="cl-pagetabs channel-nav" aria-label="Point of sale transaction history">
			<a href="tretail.php" target="channel-content" aria-current="page">PoS-Retail</a>
			<a href="tkiosk.php" target="channel-content">PoS-Kiosk</a>
		</nav>
		<iframe class="channel-content" name="channel-content" data-cl-autoheight title="Selected point of sale transaction history" src="tretail.php"></iframe>
	</main>
	<?php clFrameAutoHeightScript(); ?>
	<script>
		document.querySelectorAll('.channel-nav a').forEach(function (link) {
			link.addEventListener('click', function () {
				document.querySelectorAll('.channel-nav a').forEach(function (channelLink) {
					channelLink.removeAttribute('aria-current');
				});
				link.setAttribute('aria-current', 'page');
			});
		});
	</script>
</body>
</html>
