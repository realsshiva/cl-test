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
	'paccmgmt.php' => 'settings.php',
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
		<form id="logout-shift-form">
			<h2 id="logout-shift-heading">End shift and log out</h2>
			<p class="cl-muted">Enter the actual cash count. A Retail Manager then confirms before your X-report is finalized and printed.</p>
			<div class="cl-field"><label for="cash-counted">Actual cash counted</label><input id="cash-counted" name="cash_counted" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" required></div>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary" type="button" data-close-pos-dialog>Cancel</button>
				<button class="cl-btn cl-btn-primary" type="submit">Continue</button>
			</div>
		</form>
	</dialog>
	<dialog class="cl-dialog" id="logout-manager-dialog" aria-labelledby="logout-manager-heading">
		<form id="logout-manager-form">
			<h2 id="logout-manager-heading">Manager verification</h2>
			<p class="cl-muted">A Retail Manager signs in here to confirm the end of this shift. The manager is not recorded on the shift.</p>
			<p>Actual cash counted: <strong id="logout-cash-summary"></strong></p>
			<input type="hidden" name="csrf_token" value="<?= posEscape(posCsrfToken()) ?>">
			<input type="hidden" name="action" value="end_shift">
			<input type="hidden" name="ajax" value="1">
			<input type="hidden" name="cash_counted" id="logout-cash-counted">
			<div class="cl-field"><label for="logout-manager-username">Retail Manager username</label><input id="logout-manager-username" name="manager_username" autocomplete="off" autocapitalize="none" spellcheck="false" required></div>
			<div class="cl-field"><label for="logout-manager-password">Retail Manager password</label><input id="logout-manager-password" name="manager_password" type="password" autocomplete="off" required></div>
			<p class="cl-alert cl-alert-danger" id="logout-manager-status" role="alert" hidden></p>
			<div class="cl-dialog-actions">
				<button class="cl-btn cl-btn-secondary" type="button" id="logout-manager-back">Back</button>
				<button class="cl-btn cl-btn-primary" type="submit" id="logout-manager-submit"><?= clIcon('print') ?>Close shift and print</button>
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
		if (hasCashierShift) {
			// Ending a shift is two steps: the cash count, then a Retail Manager's sign-in.
			const shiftDialog = document.getElementById('logout-shift-dialog');
			const managerDialog = document.getElementById('logout-manager-dialog');
			const managerForm = document.getElementById('logout-manager-form');
			const managerUsername = document.getElementById('logout-manager-username');
			const managerPassword = document.getElementById('logout-manager-password');
			const managerStatus = document.getElementById('logout-manager-status');
			const managerSubmit = document.getElementById('logout-manager-submit');
			const cashInput = document.getElementById('cash-counted');

			document.getElementById('logout-shift-form').addEventListener('submit', function (event) {
				event.preventDefault();
				const cash = Number(cashInput.value);
				document.getElementById('logout-cash-counted').value = cashInput.value;
				document.getElementById('logout-cash-summary').textContent =
					'₱' + cash.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
				// Start empty every time, so nothing a browser filled in can pass as the manager's entry.
				managerUsername.value = '';
				managerPassword.value = '';
				managerStatus.hidden = true;
				shiftDialog.close();
				managerDialog.showModal();
				managerUsername.focus();
			});
			document.getElementById('logout-manager-back').addEventListener('click', function () {
				managerPassword.value = '';
				managerDialog.close();
				shiftDialog.showModal();
				cashInput.focus();
			});
			managerDialog.addEventListener('close', function () { managerPassword.value = ''; });
			managerForm.addEventListener('submit', async function (event) {
				event.preventDefault();
				if (managerSubmit.disabled) return;
				managerSubmit.disabled = true;
				managerStatus.hidden = true;
				let failure = '';
				try {
					const response = await fetch('/cl-test/postest/pos_logout.php', {
						method: 'POST',
						body: new FormData(managerForm)
					});
					const result = await response.json().catch(() => ({}));
					if (response.ok && result.redirect) {
						window.location.href = result.redirect;
						return;
					}
					failure = result.message || 'The shift could not be closed. Reload the page and try again.';
				} catch (error) {
					failure = 'The shift could not be closed. Check the connection and try again.';
				}
				managerSubmit.disabled = false;
				managerStatus.textContent = failure;
				managerStatus.hidden = false;
				managerPassword.value = '';
				managerPassword.focus();
			});
		}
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