<?php
// kiosk_nav.php - header and sidebar of the kiosk staff pages (drawn by clSidebar()).
// Include it first inside <body>; pages shown inside a frame (?embedded=1) skip it.
require_once __DIR__ . '/kiosk_auth.php';
require_once __DIR__ . '/../assets/staff.php';
kioskRequireLogin();

// Highlight the menu entry of the page being viewed (sub-pages count as their parent entry).
$kioskNavPage = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$kioskNavOwners = [
	'kvoid.php' => 'krecords.php', 'kreceipt.php' => 'krecords.php',
	'scstock.php' => 'kinventory.php', 'cproductstock.php' => 'kinventory.php',
];
$kioskNavActive = $kioskNavOwners[$kioskNavPage] ?? $kioskNavPage;
$kioskNavShiftId = kioskOpenShiftId();

ob_start(); ?>
	<button class="cl-menu-item" id="kiosk-logout-button" type="button"><?= clIcon('logout') ?><span>Log out<small><?= $kioskNavShiftId !== null ? 'Count the cash and close your shift' : 'End your kiosk counter session' ?></small></span></button>
<?php
$kioskNavMenu = (string)ob_get_clean();

$kioskNavItems = [
	['label' => 'Counter', 'href' => KIOSK_BASE . '/posk/kcounter.php', 'icon' => 'store', 'active' => $kioskNavActive === 'kcounter.php'],
	['label' => 'Order Pending', 'href' => KIOSK_BASE . '/custom/kmaster.php', 'icon' => 'clipboard', 'active' => $kioskNavActive === 'kmaster.php'],
	['label' => 'Supply', 'icon' => 'truck', 'children' => [
		['label' => 'Dispatch Receiving', 'href' => KIOSK_BASE . '/kdispatchreceiver.php', 'active' => $kioskNavActive === 'kdispatchreceiver.php'],
		// Standard and Custom Cake Stock are opened from the cards on the Inventory page.
		['label' => 'Inventory', 'href' => KIOSK_BASE . '/kinventory.php', 'active' => $kioskNavActive === 'kinventory.php'],
	]],
	['label' => 'Records', 'href' => KIOSK_BASE . '/posk/krecords.php', 'icon' => 'receipt', 'active' => $kioskNavActive === 'krecords.php'],
	['label' => 'Z-Report', 'href' => KIOSK_BASE . '/custom/zmaster.php', 'icon' => 'chart', 'active' => $kioskNavActive === 'zmaster.php'],
];
if (kioskIsOwner()) {
	$kioskNavItems[] = ['label' => 'Custom Cake Setup', 'href' => KIOSK_BASE . '/custom/citem.php', 'icon' => 'cake', 'active' => $kioskNavActive === 'citem.php'];
	$kioskNavItems[] = ['label' => 'Account Management', 'href' => KIOSK_BASE . '/custom/kaccmgmt.php', 'icon' => 'users', 'active' => $kioskNavActive === 'kaccmgmt.php'];
}

clSidebar([
	'system' => 'kiosk',
	'label' => 'Kiosk counter navigation',
	'home' => kioskIsOwner() ? KIOSK_BASE . '/custom/kmaster.php' : KIOSK_BASE . '/posk/kcounter.php',
	'items' => $kioskNavItems,
	'user' => ['name' => $_SESSION['kiosk_user_name'] ?? '', 'role' => $_SESSION['kiosk_user_role'] ?? ''],
	'menu' => $kioskNavMenu,
]);
?>
<?php if ($kioskNavShiftId !== null): ?>
	<dialog class="cl-dialog" id="kiosk-logout-dialog" aria-labelledby="kiosk-logout-heading">
		<form method="post" action="<?= KIOSK_BASE ?>/custom/klogout.php">
			<h2 id="kiosk-logout-heading">Close shift and log out</h2>
			<p class="cl-muted">Count the cash in the drawer. Your shift closes with this amount and is added to today's Z-report.</p>
			<input type="hidden" name="csrf_token" value="<?= kioskEscape(kioskCsrfToken()) ?>">
			<input type="hidden" name="action" value="end_shift">
			<div class="cl-field">
				<label for="kiosk-cash-counted">Actual cash counted</label>
				<input id="kiosk-cash-counted" name="cash_counted" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" required>
			</div>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary" type="button" data-close-kiosk-dialog>Cancel</button>
				<button class="cl-btn cl-btn-primary" type="submit"><?= clIcon('logout') ?>Close shift and log out</button>
			</div>
		</form>
	</dialog>
<?php else: ?>
	<form id="kiosk-logout-form" method="post" action="<?= KIOSK_BASE ?>/custom/klogout.php" hidden>
		<input type="hidden" name="csrf_token" value="<?= kioskEscape(kioskCsrfToken()) ?>">
		<input type="hidden" name="action" value="logout">
	</form>
<?php endif; ?>
<script>
	(function () {
		const accountMenu = document.querySelector('.cl-topbar .cl-account');
		const shiftDialog = document.getElementById('kiosk-logout-dialog');
		document.getElementById('kiosk-logout-button').addEventListener('click', function () {
			accountMenu.open = false;
			if (shiftDialog) {
				shiftDialog.showModal();
				document.getElementById('kiosk-cash-counted').focus();
			} else {
				document.getElementById('kiosk-logout-form').submit();
			}
		});
		document.querySelectorAll('[data-close-kiosk-dialog]').forEach((button) => {
			button.addEventListener('click', () => button.closest('dialog').close());
		});
	}());
</script>
