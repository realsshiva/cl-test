<?php
require_once __DIR__ . '/pos_auth.php';
posRequireOwner();

$roles = ['Retail Cashier', 'Retail Manager'];
$messages = [
	'created' => 'POS user created.',
	'updated' => 'POS user updated.',
	'deactivated' => 'POS user deactivated.',
	'reactivated' => 'POS user reactivated.',
];
$messageCode = $_GET['message'] ?? '';
$message = is_string($messageCode) ? ($messages[$messageCode] ?? '') : '';
$error = '';
$editUser = null;
$accounts = [];
$csrfToken = posCsrfToken();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$submittedToken = $_POST['csrf_token'] ?? '';
	$actionInput = $_POST['action'] ?? '';
	if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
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
				$roleInput = $_POST['user_role'] ?? '';
				$userIdInput = $_POST['user_id'] ?? '';
				$userId = is_string($userIdInput) ? filter_var($userIdInput, FILTER_VALIDATE_INT) : false;

				if (!is_string($fullNameInput) || !is_string($usernameInput)
					|| !is_string($passwordInput) || !is_string($roleInput)) {
					$error = 'Invalid account details.';
				} else {
					$fullName = trim($fullNameInput);
					$username = trim($usernameInput);
					$password = $passwordInput;
					if ($fullName === '' || $username === '' || !in_array($roleInput, $roles, true)) {
						$error = 'Enter a name, username, and valid POS role.';
					} elseif ($actionInput === 'add_user' && strlen($password) < 8) {
						$error = 'New passwords must be at least 8 characters.';
					} elseif ($actionInput === 'update_user' && ($userId === false || $userId < 1)) {
						$error = 'Select a valid POS user.';
					} elseif ($actionInput === 'update_user' && $password !== '' && strlen($password) < 8) {
						$error = 'Replacement passwords must be at least 8 characters.';
					} else {
						if ($actionInput === 'update_user') {
							$accountCheck = $conn->prepare(
								'SELECT 1 FROM `m15-user_account`
								 WHERE `ua-userID` = ? AND `ua-userRole` IN (?, ?) LIMIT 1'
							);
							$roleCashier = $roles[0];
							$roleManager = $roles[1];
							$accountCheck->bind_param('iss', $userId, $roleCashier, $roleManager);
							$accountCheck->execute();
							$accountExists = $accountCheck->get_result()->num_rows === 1;
							$accountCheck->close();
							if (!$accountExists) {
								$error = 'POS user not found.';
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
								$insert = $conn->prepare(
									'INSERT INTO `m15-user_account`
									 (`ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`,
									  `ua-is_active`, `ua-createdAt`, `ua-updatedAt`)
									 VALUES (?, ?, ?, ?, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
								);
								$insert->bind_param('ssss', $fullName, $username, $passwordHash, $roleInput);
								$insert->execute();
								$insert->close();
								header('Location: paccmgmt.php?message=created');
								exit;
							} else {
								if ($password === '') {
									$update = $conn->prepare(
										'UPDATE `m15-user_account`
										 SET `ua-fullName` = ?, `ua-username` = ?, `ua-userRole` = ?,
										     `ua-updatedAt` = CURRENT_TIMESTAMP
										 WHERE `ua-userID` = ? AND `ua-userRole` IN (?, ?)'
									);
									$roleCashier = $roles[0];
									$roleManager = $roles[1];
									$update->bind_param('sssiss', $fullName, $username, $roleInput, $userId, $roleCashier, $roleManager);
								} else {
									$passwordHash = password_hash($password, PASSWORD_DEFAULT);
									$update = $conn->prepare(
										'UPDATE `m15-user_account`
										 SET `ua-fullName` = ?, `ua-username` = ?, `ua-passwordHash` = ?,
										     `ua-userRole` = ?, `ua-updatedAt` = CURRENT_TIMESTAMP
										 WHERE `ua-userID` = ? AND `ua-userRole` IN (?, ?)'
									);
									$roleCashier = $roles[0];
									$roleManager = $roles[1];
									$update->bind_param('ssssiss', $fullName, $username, $passwordHash, $roleInput, $userId, $roleCashier, $roleManager);
								}
								$update->execute();
								$update->close();
								header('Location: paccmgmt.php?message=updated');
								exit;
							}
						}
					}
				}
			} elseif ($actionInput === 'deactivate_user' || $actionInput === 'reactivate_user') {
				$userIdInput = $_POST['user_id'] ?? '';
				$userId = is_string($userIdInput) ? filter_var($userIdInput, FILTER_VALIDATE_INT) : false;
				if ($userId === false || $userId < 1) {
					$error = 'Select a valid POS user.';
				} else {
					$active = $actionInput === 'reactivate_user' ? 1 : 0;
					$roleCashier = $roles[0];
					$roleManager = $roles[1];
					$update = $conn->prepare(
						'UPDATE `m15-user_account`
						 SET `ua-is_active` = ?, `ua-updatedAt` = CURRENT_TIMESTAMP
						 WHERE `ua-userID` = ? AND `ua-userRole` IN (?, ?)'
					);
					$update->bind_param('iiss', $active, $userId, $roleCashier, $roleManager);
					$update->execute();
					$changed = $update->affected_rows;
					$update->close();
					if ($changed > 0) {
						$status = $active === 1 ? 'reactivated' : 'deactivated';
						header('Location: paccmgmt.php?message=' . $status);
						exit;
					}
					$error = 'POS user not found or already has that status.';
				}
			} else {
				$error = 'Invalid account action.';
			}
		} catch (mysqli_sql_exception $exception) {
			error_log('POS account management failed: ' . $exception->getMessage());
			$error = 'The POS user could not be saved. Check the PHP error log for database details.';
		}
	}
}

$postedAction = $_POST['action'] ?? '';
$editIdInput = $_GET['edit'] ?? (
	$postedAction === 'update_user' ? ($_POST['user_id'] ?? '') : ''
);
$editId = is_string($editIdInput) ? filter_var($editIdInput, FILTER_VALIDATE_INT) : false;
$openAddModal = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
	&& $postedAction === 'add_user' && $error !== '';
$addFullName = is_string($_POST['full_name'] ?? null) ? (string)$_POST['full_name'] : '';
$addUsername = is_string($_POST['username'] ?? null) ? (string)$_POST['username'] : '';
$addRole = is_string($_POST['user_role'] ?? null) ? (string)$_POST['user_role'] : $roles[0];
if ($editId !== false && $editId > 0) {
	$roleCashier = $roles[0];
	$roleManager = $roles[1];
	$statement = $conn->prepare(
		'SELECT `ua-userID`, `ua-fullName`, `ua-username`, `ua-userRole`
		 FROM `m15-user_account`
		 WHERE `ua-userID` = ? AND `ua-userRole` IN (?, ?) LIMIT 1'
	);
	$statement->bind_param('iss', $editId, $roleCashier, $roleManager);
	$statement->execute();
	$editUser = $statement->get_result()->fetch_assoc();
	$statement->close();
	if (!$editUser) {
		$error = 'POS user not found.';
	}
}

try {
	$roleCashier = $roles[0];
	$roleManager = $roles[1];
	$statement = $conn->prepare(
		'SELECT `ua-userID`, `ua-fullName`, `ua-username`, `ua-userRole`, `ua-is_active`
		 FROM `m15-user_account`
		 WHERE `ua-userRole` IN (?, ?)
		 ORDER BY `ua-fullName`, `ua-userID`'
	);
	$statement->bind_param('ss', $roleCashier, $roleManager);
	$statement->execute();
	$result = $statement->get_result();
	while ($account = $result->fetch_assoc()) {
		$accounts[] = $account;
	}
	$statement->close();
} catch (mysqli_sql_exception $exception) {
	error_log('POS account list could not be loaded: ' . $exception->getMessage());
	http_response_code(500);
	$error = 'POS users could not be loaded. Check the PHP error log for database details.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Account Management · CakeLab POS</title>
	<?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
	<style>
		.account-dialog { width: min(560px, calc(100% - 32px)); }
		.form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0 14px; }
		.actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
		.actions form { margin: 0; }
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
	</style>
</head>
<body>
	<?php include __DIR__ . '/pos_nav.php'; ?>
	<main class="cl-main">
		<header class="cl-page-header">
			<div>
				<?= clCrumbs([['Settings', '/cl-test/postest/settings.php'], ['Accounts']]) ?>
				<h1 class="cl-title">POS Account Management</h1>
				<p class="cl-subtitle">The shared Owner account is managed in the other systems. This page manages POS cashiers and managers.</p>
			</div>
			<div class="cl-page-actions">
				<button class="cl-btn cl-btn-primary" id="open-add-user" type="button"><?= clIcon('plus') ?>Add POS user</button>
			</div>
		</header>
		<?php if ($message !== ''): ?><p class="cl-alert cl-alert-success" role="status"><?= posEscape($message) ?></p><?php endif; ?>
		<?php if ($error !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= posEscape($error) ?></p><?php endif; ?>

		<dialog class="cl-dialog account-dialog" id="add-user-modal" aria-labelledby="add-user-heading">
			<h2 id="add-user-heading">Add POS user</h2>
			<form method="post">
				<input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
				<input type="hidden" name="action" value="add_user">
				<div class="form-grid">
					<div class="cl-field"><label for="new-name">Full name</label><input id="new-name" name="full_name" value="<?= posEscape($addFullName) ?>" required></div>
					<div class="cl-field"><label for="new-username">Username</label><input id="new-username" name="username" value="<?= posEscape($addUsername) ?>" autocomplete="username" required></div>
					<div class="cl-field"><label for="new-password">Password</label><input id="new-password" name="password" type="password" minlength="8" autocomplete="new-password" required></div>
					<div class="cl-field"><label for="new-role">Role</label><select id="new-role" name="user_role" required><?php foreach ($roles as $role): ?><option value="<?= posEscape($role) ?>" <?= $addRole === $role ? 'selected' : '' ?>><?= posEscape($role) ?></option><?php endforeach; ?></select></div>
				</div>
				<div class="cl-dialog-actions">
					<button class="cl-btn cl-btn-secondary" type="button" data-close-account-dialog>Cancel</button>
					<button class="cl-btn cl-btn-primary" type="submit">Create user</button>
				</div>
			</form>
		</dialog>

		<?php if ($editUser): ?>
			<dialog class="cl-dialog account-dialog" id="edit-user-modal" aria-labelledby="edit-user-heading">
				<h2 id="edit-user-heading">Edit POS user</h2>
				<form method="post">
					<input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
					<input type="hidden" name="action" value="update_user">
					<input type="hidden" name="user_id" value="<?= (int)$editUser['ua-userID'] ?>">
					<div class="form-grid">
						<div class="cl-field"><label for="edit-name">Full name</label><input id="edit-name" name="full_name" value="<?= posEscape($editUser['ua-fullName']) ?>" required></div>
						<div class="cl-field"><label for="edit-username">Username</label><input id="edit-username" name="username" value="<?= posEscape($editUser['ua-username']) ?>" required></div>
						<div class="cl-field"><label for="edit-password">New password (optional)</label><input id="edit-password" name="password" type="password" minlength="8" autocomplete="new-password"></div>
						<div class="cl-field"><label for="edit-role">Role</label><select id="edit-role" name="user_role" required><?php foreach ($roles as $role): ?><option value="<?= posEscape($role) ?>" <?= $editUser['ua-userRole'] === $role ? 'selected' : '' ?>><?= posEscape($role) ?></option><?php endforeach; ?></select></div>
					</div>
					<div class="cl-dialog-actions">
						<a class="cl-btn cl-btn-secondary" href="paccmgmt.php">Cancel</a>
						<button class="cl-btn cl-btn-primary" type="submit">Save changes</button>
					</div>
				</form>
			</dialog>
		<?php endif; ?>

		<section class="cl-card cl-card-flush" aria-labelledby="users-heading">
			<div class="cl-card-header">
				<div>
					<h2 class="cl-card-title" id="users-heading">POS users</h2>
					<p class="cl-card-subtitle">Retail cashiers and managers who can sign in to the POS.</p>
				</div>
			</div>
			<div class="cl-table-wrap">
				<table class="cl-table">
					<thead><tr><th>Full name</th><th>Username</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead>
					<tbody>
					<?php if ($accounts === []): ?>
						<tr><td colspan="5" class="cl-empty"><strong>No POS users</strong>No POS users are registered.</td></tr>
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
							<td><span class="account-name"><span class="account-initial" aria-hidden="true"><?= posEscape($accountInitials !== '' ? $accountInitials : '?') ?></span><span class="cl-strong"><?= posEscape($account['ua-fullName']) ?></span></span></td>
							<td class="cl-muted"><?= posEscape($account['ua-username']) ?></td>
							<td><?= posEscape($account['ua-userRole']) ?></td>
							<td><span class="cl-tag <?= $isActive ? 'cl-tag-success status-active' : 'cl-tag-danger status-inactive' ?>"><?= $isActive ? 'Active' : 'Deactivated' ?></span></td>
							<td>
								<div class="actions">
									<a class="cl-btn cl-btn-secondary cl-btn-sm" href="paccmgmt.php?edit=<?= (int)$account['ua-userID'] ?>">Edit</a>
									<form method="post">
										<input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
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
		document.getElementById('open-add-user').addEventListener('click', () => addUserModal.showModal());
		document.querySelectorAll('[data-close-account-dialog]').forEach((button) => {
			button.addEventListener('click', () => button.closest('dialog').close());
		});
		<?php if ($openAddModal): ?>addUserModal.showModal();<?php endif; ?>
		<?php if ($editUser): ?>editUserModal.showModal();<?php endif; ?>
	</script>
</body>
</html>