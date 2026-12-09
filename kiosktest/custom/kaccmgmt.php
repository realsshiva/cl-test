<?php
// kaccmgmt.php - Kiosk account management (owner only).
// Manages the Bakeshop Cashier accounts that may sign in to the kiosk counter:
// add, edit, deactivate and reactivate. The owner account is managed in the other systems.
require_once __DIR__ . '/../kiosk_auth.php';
kioskRequireOwner();

$cashierRole = KIOSK_ROLE_CASHIER;
$messages = [
	'created' => 'Bakeshop Cashier account created.',
	'updated' => 'Bakeshop Cashier account updated.',
	'deactivated' => 'Bakeshop Cashier account deactivated.',
	'reactivated' => 'Bakeshop Cashier account reactivated.',
];
$messageCode = $_GET['message'] ?? '';
$message = is_string($messageCode) ? ($messages[$messageCode] ?? '') : '';
$error = '';
$editUser = null;
$accounts = [];
$csrfToken = kioskCsrfToken();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$actionInput = $_POST['action'] ?? '';
	if (!kioskCsrfIsValid($_POST['csrf_token'] ?? '')) {
		http_response_code(400);
		$error = 'This form expired. Reload the page and try again.';
	} elseif (!is_string($actionInput)) {
		$error = 'Invalid account action.';
	} else {
		try {
			if ($actionInput === 'add_user' || $actionInput === 'update_user') {
				$fullNameInput = $_POST['full_name'] ?? '';
				$usernameInput = $_POST['username'] ?? '';
				$passwordInput = $_POST['password'] ?? '';
				$userIdInput = $_POST['user_id'] ?? '';
				$userId = is_string($userIdInput) ? filter_var($userIdInput, FILTER_VALIDATE_INT) : false;

				if (!is_string($fullNameInput) || !is_string($usernameInput) || !is_string($passwordInput)) {
					$error = 'Invalid account details.';
				} else {
					$fullName = trim($fullNameInput);
					$username = trim($usernameInput);
					$password = $passwordInput;
					if ($fullName === '' || $username === '') {
						$error = 'Enter a full name and a username.';
					} elseif (mb_strlen($fullName) > 100 || mb_strlen($username) > 50) {
						$error = 'The name can be up to 100 characters and the username up to 50.';
					} elseif ($actionInput === 'add_user' && strlen($password) < 8) {
						$error = 'New passwords must be at least 8 characters.';
					} elseif ($actionInput === 'update_user' && ($userId === false || $userId < 1)) {
						$error = 'Select a valid Bakeshop Cashier account.';
					} elseif ($actionInput === 'update_user' && $password !== '' && strlen($password) < 8) {
						$error = 'Replacement passwords must be at least 8 characters.';
					} else {
						if ($actionInput === 'update_user') {
							$accountCheck = $conn->prepare(
								'SELECT 1 FROM `m15-user_account`
								 WHERE `ua-userID` = ? AND `ua-userRole` = ? LIMIT 1'
							);
							$accountCheck->bind_param('is', $userId, $cashierRole);
							$accountCheck->execute();
							$accountExists = $accountCheck->get_result()->num_rows === 1;
							$accountCheck->close();
							if (!$accountExists) {
								$error = 'Bakeshop Cashier account not found.';
							}
						}

						if ($error === '') {
							$usernameCheck = $conn->prepare(
								'SELECT 1 FROM `m15-user_account`
								 WHERE `ua-username` = ? AND (? = 0 OR `ua-userID` <> ?) LIMIT 1'
							);
							$excludeUserId = $actionInput === 'update_user' ? (int)$userId : 0;
							$usernameCheck->bind_param('sii', $username, $excludeUserId, $excludeUserId);
							$usernameCheck->execute();
							$usernameExists = $usernameCheck->get_result()->num_rows > 0;
							$usernameCheck->close();

							if ($usernameExists) {
								$error = 'That username is already in use.';
							} elseif ($actionInput === 'add_user') {
								$passwordHash = password_hash($password, PASSWORD_DEFAULT);
								$systemId = KIOSK_SYSTEM_ID;
								$insert = $conn->prepare(
									'INSERT INTO `m15-user_account`
									 (`bs-SystemId`, `ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`,
									  `ua-is_active`, `ua-createdAt`, `ua-updatedAt`)
									 VALUES (?, ?, ?, ?, ?, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
								);
								$insert->bind_param('issss', $systemId, $fullName, $username, $passwordHash, $cashierRole);
								$insert->execute();
								$insert->close();
								header('Location: kaccmgmt.php?message=created');
								exit;
							} else {
								if ($password === '') {
									$update = $conn->prepare(
										'UPDATE `m15-user_account`
										 SET `ua-fullName` = ?, `ua-username` = ?, `ua-updatedAt` = CURRENT_TIMESTAMP
										 WHERE `ua-userID` = ? AND `ua-userRole` = ?'
									);
									$update->bind_param('ssis', $fullName, $username, $userId, $cashierRole);
								} else {
									$passwordHash = password_hash($password, PASSWORD_DEFAULT);
									$update = $conn->prepare(
										'UPDATE `m15-user_account`
										 SET `ua-fullName` = ?, `ua-username` = ?, `ua-passwordHash` = ?,
										     `ua-updatedAt` = CURRENT_TIMESTAMP
										 WHERE `ua-userID` = ? AND `ua-userRole` = ?'
									);
									$update->bind_param('sssis', $fullName, $username, $passwordHash, $userId, $cashierRole);
								}
								$update->execute();
								$update->close();
								header('Location: kaccmgmt.php?message=updated');
								exit;
							}
						}
					}
				}
			} elseif ($actionInput === 'deactivate_user' || $actionInput === 'reactivate_user') {
				$userIdInput = $_POST['user_id'] ?? '';
				$userId = is_string($userIdInput) ? filter_var($userIdInput, FILTER_VALIDATE_INT) : false;
				if ($userId === false || $userId < 1) {
					$error = 'Select a valid Bakeshop Cashier account.';
				} else {
					$active = $actionInput === 'reactivate_user' ? 1 : 0;
					$update = $conn->prepare(
						'UPDATE `m15-user_account`
						 SET `ua-is_active` = ?, `ua-updatedAt` = CURRENT_TIMESTAMP
						 WHERE `ua-userID` = ? AND `ua-userRole` = ?'
					);
					$update->bind_param('iis', $active, $userId, $cashierRole);
					$update->execute();
					$changed = $update->affected_rows;
					$update->close();
					if ($changed > 0) {
						header('Location: kaccmgmt.php?message=' . ($active === 1 ? 'reactivated' : 'deactivated'));
						exit;
					}
					$error = 'Bakeshop Cashier account not found, or it already has that status.';
				}
			} else {
				$error = 'Invalid account action.';
			}
		} catch (mysqli_sql_exception $exception) {
			error_log('Kiosk account management failed: ' . $exception->getMessage());
			$error = 'The account could not be saved. Check the PHP error log for database details.';
		}
	}
}

$postedAction = $_POST['action'] ?? '';
$editIdInput = $_GET['edit'] ?? ($postedAction === 'update_user' ? ($_POST['user_id'] ?? '') : '');
$editId = is_string($editIdInput) ? filter_var($editIdInput, FILTER_VALIDATE_INT) : false;
$openAddModal = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
	&& $postedAction === 'add_user' && $error !== '';
$addFullName = $openAddModal && is_string($_POST['full_name'] ?? null) ? (string)$_POST['full_name'] : '';
$addUsername = $openAddModal && is_string($_POST['username'] ?? null) ? (string)$_POST['username'] : '';

try {
	if ($editId !== false && $editId > 0) {
		$statement = $conn->prepare(
			'SELECT `ua-userID`, `ua-fullName`, `ua-username`
			 FROM `m15-user_account`
			 WHERE `ua-userID` = ? AND `ua-userRole` = ? LIMIT 1'
		);
		$statement->bind_param('is', $editId, $cashierRole);
		$statement->execute();
		$editUser = $statement->get_result()->fetch_assoc();
		$statement->close();
		if (!$editUser) {
			$error = $error !== '' ? $error : 'Bakeshop Cashier account not found.';
		} elseif ($postedAction === 'update_user' && $error !== '') {
			// Keep what was typed when the save was refused.
			$editUser['ua-fullName'] = is_string($_POST['full_name'] ?? null) ? (string)$_POST['full_name'] : $editUser['ua-fullName'];
			$editUser['ua-username'] = is_string($_POST['username'] ?? null) ? (string)$_POST['username'] : $editUser['ua-username'];
		}
	}

	$statement = $conn->prepare(
		'SELECT `ua-userID`, `ua-fullName`, `ua-username`, `ua-userRole`, `ua-is_active`, `ua-updatedAt`
		 FROM `m15-user_account`
		 WHERE `ua-userRole` = ?
		 ORDER BY `ua-fullName`, `ua-userID`'
	);
	$statement->bind_param('s', $cashierRole);
	$statement->execute();
	$accounts = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
	$statement->close();
} catch (mysqli_sql_exception $exception) {
	error_log('Kiosk account list could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$error = 'Bakeshop Cashier accounts could not be loaded. Check the PHP error log for database details.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Account Management · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
	<style>
		.account-dialog { width: min(560px, calc(100% - 32px)); }
		.form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0 14px; }
		.account-name { display: flex; align-items: center; gap: 10px; white-space: nowrap; }
		.account-initial {
			display: inline-grid;
			place-items: center;
			flex: 0 0 32px;
			width: 32px;
			height: 32px;
			border-radius: 50%;
			background: var(--cl-accent-soft);
			color: var(--cl-accent-dark);
			font-size: .78rem;
			font-weight: 700;
		}
		.role-note { margin: 0 0 14px; color: var(--cl-muted); font-size: .9rem; }
	</style>
</head>
<body>
	<?php include __DIR__ . '/../kiosk_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<p class="cl-eyebrow">Kiosk</p>
				<h1 class="cl-title">Account Management</h1>
				<p class="cl-subtitle">Only the owner can add, edit or deactivate Bakeshop Cashier accounts. The owner account itself is managed in the other systems.</p>
			</div>
			<div class="cl-page-actions">
				<button class="cl-btn cl-btn-primary" id="open-add-user" type="button"><?= clIcon('plus') ?>Add Bakeshop Cashier</button>
			</div>
		</header>
		<?php if ($message !== ''): ?><p class="cl-alert cl-alert-success" role="status"><?= kioskEscape($message) ?></p><?php endif; ?>
		<?php if ($error !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= kioskEscape($error) ?></p><?php endif; ?>

		<dialog class="cl-dialog account-dialog" id="add-user-modal" aria-labelledby="add-user-heading">
			<h2 id="add-user-heading">Add Bakeshop Cashier</h2>
			<p class="role-note">Role: <strong><?= kioskEscape($cashierRole) ?></strong> (signs in to the kiosk counter only)</p>
			<form method="post" action="kaccmgmt.php">
				<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
				<input type="hidden" name="action" value="add_user">
				<div class="form-grid">
					<div class="cl-field"><label for="new-name">Full name</label><input id="new-name" name="full_name" maxlength="100" value="<?= kioskEscape($addFullName) ?>" required></div>
					<div class="cl-field"><label for="new-username">Username</label><input id="new-username" name="username" maxlength="50" value="<?= kioskEscape($addUsername) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required></div>
					<div class="cl-field"><label for="new-password">Password</label><input id="new-password" name="password" type="password" minlength="8" autocomplete="new-password" required><p class="cl-hint">At least 8 characters.</p></div>
				</div>
				<div class="cl-dialog-actions">
					<button class="cl-btn cl-btn-secondary" type="button" data-close-account-dialog>Cancel</button>
					<button class="cl-btn cl-btn-primary" type="submit">Create account</button>
				</div>
			</form>
		</dialog>

		<?php if ($editUser): ?>
			<dialog class="cl-dialog account-dialog" id="edit-user-modal" aria-labelledby="edit-user-heading">
				<h2 id="edit-user-heading">Edit Bakeshop Cashier</h2>
				<p class="role-note">Role: <strong><?= kioskEscape($cashierRole) ?></strong></p>
				<form method="post" action="kaccmgmt.php">
					<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
					<input type="hidden" name="action" value="update_user">
					<input type="hidden" name="user_id" value="<?= (int)$editUser['ua-userID'] ?>">
					<div class="form-grid">
						<div class="cl-field"><label for="edit-name">Full name</label><input id="edit-name" name="full_name" maxlength="100" value="<?= kioskEscape($editUser['ua-fullName']) ?>" required></div>
						<div class="cl-field"><label for="edit-username">Username</label><input id="edit-username" name="username" maxlength="50" value="<?= kioskEscape($editUser['ua-username']) ?>" autocapitalize="none" spellcheck="false" required></div>
						<div class="cl-field"><label for="edit-password">New password (optional)</label><input id="edit-password" name="password" type="password" minlength="8" autocomplete="new-password"><p class="cl-hint">Leave blank to keep the current password.</p></div>
					</div>
					<div class="cl-dialog-actions">
						<a class="cl-btn cl-btn-secondary" href="kaccmgmt.php">Cancel</a>
						<button class="cl-btn cl-btn-primary" type="submit">Save changes</button>
					</div>
				</form>
			</dialog>
		<?php endif; ?>

		<section class="cl-card cl-card-flush" aria-labelledby="users-heading">
			<div class="cl-card-header">
				<div>
					<h2 class="cl-card-title" id="users-heading">Bakeshop Cashiers</h2>
					<p class="cl-card-subtitle">Accounts that can sign in to the kiosk counter and open a cashier shift.</p>
				</div>
			</div>
			<div class="cl-table-wrap">
				<table class="cl-table">
					<thead><tr><th>Full name</th><th>Username</th><th>Role</th><th>Status</th><th>Last updated</th><th>Actions</th></tr></thead>
					<tbody>
					<?php if ($accounts === []): ?>
						<tr><td colspan="6" class="cl-empty"><strong>No Bakeshop Cashiers</strong>Add an account so a cashier can sign in to the kiosk counter.</td></tr>
					<?php else: foreach ($accounts as $account): $isActive = (int)$account['ua-is_active'] === 1; ?>
						<?php
						$accountInitials = '';
						foreach (preg_split('/\s+/', trim((string)$account['ua-fullName'])) ?: [] as $namePart) {
							if ($namePart !== '' && strlen($accountInitials) < 2) {
								$accountInitials .= strtoupper(substr($namePart, 0, 1));
							}
						}
						?>
						<tr>
							<td><span class="account-name"><span class="account-initial" aria-hidden="true"><?= kioskEscape($accountInitials !== '' ? $accountInitials : '?') ?></span><span class="cl-strong"><?= kioskEscape($account['ua-fullName']) ?></span></span></td>
							<td class="cl-muted"><?= kioskEscape($account['ua-username']) ?></td>
							<td><?= kioskEscape($account['ua-userRole']) ?></td>
							<td><span class="cl-tag <?= $isActive ? 'cl-tag-success' : 'cl-tag-danger' ?>"><?= $isActive ? 'Active' : 'Deactivated' ?></span></td>
							<td class="cl-muted kiosk-nowrap"><?= kioskEscape(date('M j, Y g:i A', strtotime((string)$account['ua-updatedAt']))) ?></td>
							<td>
								<div class="kiosk-actions">
									<a class="cl-btn cl-btn-secondary cl-btn-sm" href="kaccmgmt.php?edit=<?= (int)$account['ua-userID'] ?>">Edit</a>
									<form method="post" action="kaccmgmt.php">
										<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
										<input type="hidden" name="user_id" value="<?= (int)$account['ua-userID'] ?>">
										<?php if ($isActive): ?>
											<input type="hidden" name="action" value="deactivate_user">
											<button class="cl-btn cl-btn-danger-outline cl-btn-sm" type="submit">Deactivate</button>
										<?php else: ?>
											<input type="hidden" name="action" value="reactivate_user">
											<button class="cl-btn cl-btn-secondary cl-btn-sm" type="submit">Reactivate</button>
										<?php endif; ?>
									</form>
								</div>
							</td>
						</tr>
					<?php endforeach; endif; ?>
					</tbody>
				</table>
			</div>
		</section>
	</main>
	<script>
		const addUserModal = document.getElementById('add-user-modal');
		const editUserModal = document.getElementById('edit-user-modal');
		document.getElementById('open-add-user').addEventListener('click', () => {
			addUserModal.showModal();
			document.getElementById('new-name').focus();
		});
		document.querySelectorAll('[data-close-account-dialog]').forEach((button) => {
			button.addEventListener('click', () => button.closest('dialog').close());
		});
		<?php if ($openAddModal): ?>addUserModal.showModal();<?php endif; ?>
		<?php if ($editUser): ?>editUserModal.showModal();<?php endif; ?>
	</script>
</body>
</html>
