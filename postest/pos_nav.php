<?php
require_once __DIR__ . '/pos_auth.php';
require_once __DIR__ . '/../assets/staff.php';
posRequireLogin();

// Highlight the menu entry for the page being viewed (sub-pages count as their parent entry).
$posNavPage = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$posNavOwners = [
	'incoming.php' => 'supply.php', 'inventory.php' => 'supply.php',
	'transaction.php' => 'records.php', 'dprecords.php' => 'records.php', 'pos_waste.php' => 'records.php',
	'shifts.php' => 'records.php', 'voidrecord.php' => 'records.php',
	'pcat.php' => 'settings.php', 'pinfo.php' => 'settings.php', 'pmaster.php' => 'settings.php',
];
$posNavActive = $posNavOwners[$posNavPage] ?? $posNavPage;
?>
<?php
ob_start(); ?>
	<button class="cl-menu-item" id="open-profile-dialog" type="button"><?= clIcon('user') ?><span>Manage my account<small>Change your name, username, or password</small></span></button>
	<div class="cl-menu-divider" role="presentation"></div>
	<button class="cl-menu-item" id="pos-logout-button" type="button"><?= clIcon('logout') ?><span>Log out<small><?= posIsCashier() ? 'Count cash and print your X-report' : 'End your POS session' ?></small></span></button>
<?php
$posNavMenu = (string) ob_get_clean();
$posNavItems = [];
if (!posIsManager()) {
	$posNavItems[] = ['label' => 'Counter', 'href' => '/cl-test/postest/counter.php', 'icon' => 'store', 'active' => $posNavActive === 'counter.php'];
}
$posNavItems[] = ['label' => 'Supply', 'href' => '/cl-test/postest/supply.php', 'icon' => 'truck', 'active' => $posNavActive === 'supply.php'];
$posNavItems[] = ['label' => 'Records', 'href' => '/cl-test/postest/records.php', 'icon' => 'receipt', 'active' => $posNavActive === 'records.php'];
if (!posIsManager()) {
	$posNavItems[] = ['label' => 'Settings', 'href' => '/cl-test/postest/settings.php', 'icon' => 'settings', 'active' => $posNavActive === 'settings.php'];
}
if (posIsOwner()) {
	$posNavItems[] = ['label' => 'Account Management', 'href' => '/cl-test/postest/paccmgmt.php', 'icon' => 'users', 'active' => $posNavActive === 'paccmgmt.php'];
}
clSidebar([
	'system' => 'pos',
	'label' => 'POS navigation',
	'home' => '/cl-test/postest/' . (posIsManager() ? 'supply.php' : 'counter.php'),
	'items' => $posNavItems,
	'user' => ['name' => $_SESSION['pos_user_name'] ?? '', 'role' => $_SESSION['pos_user_role'] ?? ''],
	'menu' => $posNavMenu,
]);
?>
<dialog class="cl-dialog" id="profile-dialog" aria-labelledby="profile-heading">
	<form id="profile-form" method="post" action="/cl-test/postest/pos_profile.php">
		<h2 id="profile-heading">Manage my account</h2>
		<input type="hidden" name="csrf_token" value="<?= posEscape(posCsrfToken()) ?>">
		<div class="cl-field"><label for="profile-full-name">Full name</label><input id="profile-full-name" name="full_name" value="<?= posEscape($_SESSION['pos_user_name'] ?? '') ?>" required></div>
		<div class="cl-field"><label for="profile-username">Username</label><input id="profile-username" name="username" value="<?= posEscape($_SESSION['pos_user_username'] ?? '') ?>" autocomplete="username" required></div>
		<div class="cl-field"><label for="profile-current-password">Current password</label><input id="profile-current-password" name="current_password" type="password" autocomplete="current-password" required></div>
		<div class="cl-field"><label for="profile-new-password">New password (optional)</label><input id="profile-new-password" name="new_password" type="password" minlength="8" autocomplete="new-password"></div>
		<p class="cl-alert cl-alert-info pos-profile-status" id="profile-status" role="status" hidden></p>
		<div class="cl-dialog-actions">
			<button class="cl-btn cl-btn-secondary" type="button" data-close-pos-dialog>Cancel</button>
			<button class="cl-btn cl-btn-primary" type="submit">Save changes</button>
		</div>
	</form>
</dialog>
<?php if (posIsCashier()): ?>
	<dialog class="cl-dialog" id="logout-shift-dialog" aria-labelledby="logout-shift-heading">
		<form method="post" action="/cl-test/postest/pos_logout.php">
			<h2 id="logout-shift-heading">End shift and log out</h2>
			<p class="cl-muted">Your X-report will be finalized and printed after you enter the actual cash count.</p>
			<input type="hidden" name="csrf_token" value="<?= posEscape(posCsrfToken()) ?>">
			<input type="hidden" name="action" value="end_shift">
			<div class="cl-field"><label for="cash-counted">Actual cash counted</label><input id="cash-counted" name="cash_counted" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" required></div>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary" type="button" data-close-pos-dialog>Cancel</button>
				<button class="cl-btn cl-btn-primary" type="submit"><?= clIcon('print') ?>Close shift and print</button>
			</div>
		</form>
	</dialog>
<?php else: ?>
	<form id="simple-logout-form" method="post" action="/cl-test/postest/pos_logout.php" hidden>
		<input type="hidden" name="csrf_token" value="<?= posEscape(posCsrfToken()) ?>">
		<input type="hidden" name="action" value="logout">
	</form>
<?php endif; ?>
<script>
	(function () {
		const hasCashierShift = <?= posIsCashier() ? 'true' : 'false' ?>;
		const accountMenu = document.querySelector('.cl-topbar .cl-account');
		const profileDialog = document.getElementById('profile-dialog');
		document.getElementById('open-profile-dialog').addEventListener('click', function () {
			accountMenu.open = false;
			document.getElementById('profile-status').hidden = true;
			profileDialog.showModal();
		});
		document.querySelectorAll('[data-close-pos-dialog]').forEach((button) => {
			button.addEventListener('click', () => button.closest('dialog').close());
		});
		document.getElementById('pos-logout-button').addEventListener('click', function () {
			accountMenu.open = false;
			if (hasCashierShift) {
				document.getElementById('logout-shift-dialog').showModal();
				document.getElementById('cash-counted').focus();
			} else {
				document.getElementById('simple-logout-form').submit();
			}
		});
		document.getElementById('profile-form').addEventListener('submit', async function (event) {
			event.preventDefault();
			const status = document.getElementById('profile-status');
			status.hidden = false;
			status.classList.remove('error', 'cl-alert-danger');
				status.classList.add('cl-alert-info');
			status.textContent = 'Saving account details...';
			try {
				const response = await fetch('/cl-test/postest/pos_profile.php', {
					method: 'POST',
					body: new FormData(event.currentTarget)
				});
				const result = await response.json();
				if (!response.ok) throw new Error(result.message || 'Account details could not be updated.');
				document.querySelectorAll('[data-account-name]').forEach((node) => { node.textContent = result.fullName; });
				status.textContent = result.message;
				document.getElementById('profile-current-password').value = '';
				document.getElementById('profile-new-password').value = '';
			} catch (error) {
				status.classList.remove('cl-alert-info');
					status.classList.add('error', 'cl-alert-danger');
				status.textContent = error instanceof Error ? error.message : 'Account details could not be updated.';
			}
		});
	}());
</script>