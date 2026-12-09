<?php
require_once __DIR__ . '/auth.php';
invtestRequireOwner();
require_once __DIR__ . '/db.php';
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$isSalesSystem = is_string($requestPath) && strpos($requestPath, '/cl-test/salestest/') === 0;

$csrfToken = invtestCsrfToken();
$message = '';
$error = '';
$editAccount = null;
$showAddModal = false;
$addFullName = '';
$addUsername = '';

$messageText = [
    'created' => 'Admin account created.',
    'updated' => 'Admin account updated.',
    'deactivated' => 'Admin account deactivated.',
    'reactivated' => 'Admin account reactivated.',
];
$messageCode = $_GET['message'] ?? '';
if (is_string($messageCode) && isset($messageText[$messageCode])) {
    $message = $messageText[$messageCode];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';
    $showAddModal = $action === 'add_admin';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(400);
        $error = 'This form expired. Reload the page and try again.';
    } elseif (!is_string($action)) {
        $error = 'Invalid account action.';
    } else {
        try {
            if ($action === 'add_admin' || $action === 'update_admin') {
                $fullName = $_POST['full_name'] ?? '';
                $username = $_POST['username'] ?? '';
                $password = $_POST['password'] ?? '';
                if ($action === 'add_admin') {
                    $addFullName = is_string($fullName) ? trim($fullName) : '';
                    $addUsername = is_string($username) ? trim($username) : '';
                }
                $accountIdInput = $_POST['user_id'] ?? '';
                $accountId = is_string($accountIdInput)
                    ? filter_var($accountIdInput, FILTER_VALIDATE_INT)
                    : false;

                if (!is_string($fullName) || !is_string($username) || !is_string($password)) {
                    $error = 'Invalid account details.';
                } else {
                    $fullName = trim($fullName);
                    $username = trim($username);

                    if ($fullName === '' || $username === '') {
                        $error = 'Full name and username are required.';
                    } elseif ($action === 'add_admin' && strlen($password) < 8) {
                        $error = 'New passwords must be at least 8 characters.';
                    } elseif ($action === 'update_admin' && ($accountId === false || $accountId < 1)) {
                        $error = 'Select a valid admin account.';
                    } elseif ($action === 'update_admin' && $password !== '' && strlen($password) < 8) {
                        $error = 'Replacement passwords must be at least 8 characters.';
                    } else {
                        if ($action === 'add_admin') {
                            $usernameCheck = $conn->prepare(
                                'SELECT 1 FROM `m15-user_account` WHERE `ua-username` = ? LIMIT 1'
                            );
                            $usernameCheck->bind_param('s', $username);
                            $usernameCheck->execute();
                            $usernameExists = $usernameCheck->get_result()->num_rows > 0;
                            $usernameCheck->close();

                            if ($usernameExists) {
                                $error = 'That username is already in use.';
                            } else {
                                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                                $statement = $conn->prepare(
                                    'INSERT INTO `m15-user_account`
                                        (`ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`,
                                         `ua-is_active`, `ua-createdAt`, `ua-updatedAt`)
                                     VALUES (?, ?, ?, \'admin\', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
                                );
                                $statement->bind_param('sss', $fullName, $username, $passwordHash);
                                $statement->execute();
                                $statement->close();
                                header('Location: accmgmt.php?message=created');
                                exit;
                            }
                        }

                        if ($action === 'update_admin') {
                            $check = $conn->prepare(
                                'SELECT 1 FROM `m15-user_account`
                                 WHERE `ua-userID` = ? AND `ua-userRole` = \'admin\' LIMIT 1'
                            );
                            $check->bind_param('i', $accountId);
                            $check->execute();
                            $accountExists = $check->get_result()->num_rows > 0;
                            $check->close();

                            if (!$accountExists) {
                                $error = 'Admin account not found.';
                            } else {
                                $usernameCheck = $conn->prepare(
                                    'SELECT 1 FROM `m15-user_account`
                                     WHERE `ua-username` = ? AND `ua-userID` <> ? LIMIT 1'
                                );
                                $usernameCheck->bind_param('si', $username, $accountId);
                                $usernameCheck->execute();
                                $usernameExists = $usernameCheck->get_result()->num_rows > 0;
                                $usernameCheck->close();

                                if ($usernameExists) {
                                    $error = 'That username is already in use.';
                                } elseif ($password === '') {
                                    $statement = $conn->prepare(
                                        'UPDATE `m15-user_account`
                                         SET `ua-fullName` = ?, `ua-username` = ?, `ua-updatedAt` = CURRENT_TIMESTAMP
                                         WHERE `ua-userID` = ? AND `ua-userRole` = \'admin\''
                                    );
                                    $statement->bind_param('ssi', $fullName, $username, $accountId);
                                } else {
                                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                                    $statement = $conn->prepare(
                                        'UPDATE `m15-user_account`
                                         SET `ua-fullName` = ?, `ua-username` = ?, `ua-passwordHash` = ?,
                                             `ua-updatedAt` = CURRENT_TIMESTAMP
                                         WHERE `ua-userID` = ? AND `ua-userRole` = \'admin\''
                                    );
                                    $statement->bind_param('sssi', $fullName, $username, $passwordHash, $accountId);
                                }
                            }

                            if ($error === '') {
                                $statement->execute();
                                $statement->close();
                                header('Location: accmgmt.php?message=updated');
                                exit;
                            }
                        }
                    }
                }
            } elseif ($action === 'deactivate_admin' || $action === 'reactivate_admin') {
                $accountIdInput = $_POST['user_id'] ?? '';
                $accountId = is_string($accountIdInput)
                    ? filter_var($accountIdInput, FILTER_VALIDATE_INT)
                    : false;
                if ($accountId === false || $accountId < 1) {
                    $error = 'Select a valid admin account.';
                } else {
                    $active = $action === 'reactivate_admin' ? 1 : 0;
                    $statement = $conn->prepare(
                        'UPDATE `m15-user_account`
                         SET `ua-is_active` = ?, `ua-updatedAt` = CURRENT_TIMESTAMP
                         WHERE `ua-userID` = ? AND `ua-userRole` = \'admin\''
                    );
                    $statement->bind_param('ii', $active, $accountId);
                    $statement->execute();
                    $changed = $statement->affected_rows;
                    $statement->close();

                    if ($changed !== 1) {
                        $check = $conn->prepare(
                            'SELECT 1 FROM `m15-user_account`
                             WHERE `ua-userID` = ? AND `ua-userRole` = \'admin\' LIMIT 1'
                        );
                        $check->bind_param('i', $accountId);
                        $check->execute();
                        $exists = $check->get_result()->num_rows > 0;
                        $check->close();
                        if (!$exists) {
                            $error = 'Admin account not found.';
                        }
                    }

                    if ($error === '') {
                        $statusMessage = $active === 1 ? 'reactivated' : 'deactivated';
                        header('Location: accmgmt.php?message=' . $statusMessage);
                        exit;
                    }
                }
            } else {
                $error = 'Invalid account action.';
            }
        } catch (mysqli_sql_exception $exception) {
            error_log('Account management failed: ' . $exception->getMessage());
            $error = 'The account could not be saved. Check the PHP error log for database details.';
        }
    }
}

$editIdInput = $_GET['edit'] ?? '';
$editId = is_string($editIdInput)
    ? filter_var($editIdInput, FILTER_VALIDATE_INT)
    : false;
if ($editId !== false && $editId > 0) {
    $statement = $conn->prepare(
        'SELECT `ua-userID`, `ua-fullName`, `ua-username`
         FROM `m15-user_account`
         WHERE `ua-userID` = ? AND `ua-userRole` = \'admin\' LIMIT 1'
    );
    $statement->bind_param('i', $editId);
    $statement->execute();
    $editAccount = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!$editAccount) {
        $error = 'Admin account not found.';
    }
}

$accounts = [];
try {
    $result = $conn->query(
        'SELECT `ua-userID`, `ua-fullName`, `ua-username`, `ua-is_active`, `ua-createdAt`, `ua-updatedAt`
         FROM `m15-user_account`
         WHERE `ua-userRole` = \'admin\'
         ORDER BY `ua-fullName`, `ua-userID`'
    );
    while ($account = $result->fetch_assoc()) {
        $accounts[] = $account;
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Account list could not be loaded: ' . $exception->getMessage());
    http_response_code(500);
    $error = 'Admin accounts could not be loaded. Check the PHP error log for database details.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account Management · CakeLab <?= $isSalesSystem ? 'Sales' : 'Inventory' ?></title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead($isSalesSystem ? 'sales' : 'inventory'); ?>
    <style>
        .cl-stack { gap: 20px; }
        .actions { display: flex; flex-wrap: wrap; gap: 6px; }
        .actions form { margin: 0; }
        .password-dots { color: var(--cl-muted); letter-spacing: .12em; }
        .edit-card { max-width: 640px; }
        .edit-card .cl-field input { max-width: 32rem; }
        .form-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 18px; }
        .dialog-title { margin: 0 0 16px; }
    </style>
</head>
<body>
<?php include ($isSalesSystem ? __DIR__ . '/../salestest/snav.php' : __DIR__ . '/nav.php'); ?>
<main class="cl-main">
    <header class="cl-page-header">
        <div>
            <p class="cl-eyebrow">Accounts</p>
            <h1 class="cl-title">Account Management</h1>
            <p class="cl-subtitle">Manage admin accounts for Inventory and Sales. Accounts are deactivated rather than deleted.</p>
        </div>
        <div class="cl-page-actions">
            <button class="cl-btn cl-btn-primary" type="button" id="open-add-admin"><?= clIcon('plus') ?> Add admin account</button>
        </div>
    </header>

    <?php if ($message !== ''): ?><p class="cl-alert cl-alert-success" role="status"><?= invtestEscape($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= invtestEscape($error) ?></p><?php endif; ?>

    <div class="cl-stack">
        <section class="cl-card cl-card-flush" aria-labelledby="accounts-heading">
            <div class="cl-card-header">
                <div>
                    <h2 class="cl-card-title" id="accounts-heading">Registered admin accounts</h2>
                    <p class="cl-card-subtitle">Passwords are stored as hashes and appear as dots. Use Edit to set a new password; entered passwords can be revealed before saving.</p>
                </div>
            </div>
            <div class="cl-table-wrap">
                <table class="cl-table">
                    <thead>
                        <tr><th>Full name</th><th>Username</th><th>Password</th><th>Role</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php if ($accounts === []): ?>
                        <tr><td colspan="6" class="cl-empty"><strong>No admin accounts</strong>No admin accounts are registered.</td></tr>
                    <?php else: ?>
                        <?php foreach ($accounts as $account): ?>
                            <?php $isActive = (int)$account['ua-is_active'] === 1; ?>
                            <tr>
                                <td class="cl-strong"><?= invtestEscape($account['ua-fullName']) ?></td>
                                <td><?= invtestEscape($account['ua-username']) ?></td>
                                <td><span class="password-dots" aria-label="Password stored as a one-way hash; it cannot be revealed">••••••••</span></td>
                                <td>Admin</td>
                                <td><span class="cl-tag <?= $isActive ? 'cl-tag-success' : 'cl-tag-danger' ?>"><?= $isActive ? 'Active' : 'Deactivated' ?></span></td>
                                <td>
                                    <div class="actions">
                                        <a class="cl-btn cl-btn-secondary cl-btn-sm" href="accmgmt.php?edit=<?= (int)$account['ua-userID'] ?>">Edit</a>
                                        <?php if ($isActive): ?>
                                            <button class="cl-btn cl-btn-danger-outline cl-btn-sm deactivate-button" type="button"
                                                data-id="<?= (int)$account['ua-userID'] ?>"
                                                data-name="<?= invtestEscape($account['ua-fullName']) ?>">Deactivate</button>
                                        <?php else: ?>
                                            <form method="post">
                                                <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
                                                <input type="hidden" name="user_id" value="<?= (int)$account['ua-userID'] ?>">
                                                <input type="hidden" name="action" value="reactivate_admin">
                                                <button class="cl-btn cl-btn-secondary cl-btn-sm" type="submit">Reactivate</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($editAccount !== null): ?>
            <section class="cl-card edit-card" aria-labelledby="edit-heading">
                <div class="cl-card-header">
                    <div>
                        <h2 class="cl-card-title" id="edit-heading">Edit admin account</h2>
                        <p class="cl-card-subtitle">The existing password cannot be viewed. Leave this blank to keep it, or enter a new password to reset it.</p>
                    </div>
                </div>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
                    <input type="hidden" name="action" value="update_admin">
                    <input type="hidden" name="user_id" value="<?= (int)$editAccount['ua-userID'] ?>">
                    <div class="cl-field">
                        <label for="edit-full-name">Full name</label>
                        <input id="edit-full-name" name="full_name" value="<?= invtestEscape($editAccount['ua-fullName']) ?>" required>
                    </div>
                    <div class="cl-field">
                        <label for="edit-username">Username</label>
                        <input id="edit-username" name="username" value="<?= invtestEscape($editAccount['ua-username']) ?>" required>
                    </div>
                    <div class="cl-field">
                        <label for="edit-password">New password (optional)</label>
                        <input id="edit-password" name="password" type="password" autocomplete="new-password" minlength="8">
                    </div>
                    <label class="cl-check"><input id="reveal-edit-password" type="checkbox"> Show new password while typing</label>
                    <div class="form-actions">
                        <button class="cl-btn cl-btn-primary" type="submit">Save changes</button>
                        <a class="cl-btn cl-btn-secondary" href="accmgmt.php">Cancel</a>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </div>
</main>
<dialog id="add-admin-modal" class="cl-dialog modal" aria-labelledby="add-heading"<?= $showAddModal ? ' data-open-on-load' : '' ?>>
    <h2 id="add-heading" class="dialog-title">Add admin account</h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
        <input type="hidden" name="action" value="add_admin">
        <div class="cl-field">
            <label for="new-full-name">Full name</label>
            <input id="new-full-name" name="full_name" value="<?= invtestEscape($addFullName) ?>" required>
        </div>
        <div class="cl-field">
            <label for="new-username">Username</label>
            <input id="new-username" name="username" autocomplete="username" value="<?= invtestEscape($addUsername) ?>" required>
        </div>
        <div class="cl-field">
            <label for="new-password">Password</label>
            <input id="new-password" name="password" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <label class="cl-check"><input id="reveal-new-password" type="checkbox"> Show password while typing</label>
        <div class="cl-dialog-actions">
            <button type="button" class="cl-btn cl-btn-secondary close-modal">Cancel</button>
            <button type="submit" class="cl-btn cl-btn-primary">Create admin</button>
        </div>
    </form>
</dialog>
<dialog id="deactivate-modal" class="cl-dialog modal" aria-labelledby="deactivate-heading">
    <h2 id="deactivate-heading" class="dialog-title">Deactivate admin account?</h2>
    <p id="deactivate-message" class="cl-strong"></p>
    <p class="cl-muted">This account will no longer be able to sign in to Inventory or Sales. It will not be deleted.</p>
    <form method="post" id="deactivate-form">
        <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
        <input type="hidden" name="action" value="deactivate_admin">
        <input type="hidden" name="user_id" id="deactivate-user-id">
        <div class="cl-dialog-actions">
            <button type="button" class="cl-btn cl-btn-secondary close-modal">Cancel</button>
            <button type="submit" class="cl-btn cl-btn-danger">Deactivate</button>
        </div>
    </form>
</dialog>
<script>
    function connectPasswordReveal(checkboxId, inputId) {
        const checkbox = document.getElementById(checkboxId);
        const password = document.getElementById(inputId);
        if (checkbox && password) {
            checkbox.addEventListener('change', () => {
                password.type = checkbox.checked ? 'text' : 'password';
            });
        }
    }
    connectPasswordReveal('reveal-new-password', 'new-password');
    connectPasswordReveal('reveal-edit-password', 'edit-password');

    const addAdminModal = document.getElementById('add-admin-modal');
    const deactivateModal = document.getElementById('deactivate-modal');
    document.getElementById('open-add-admin').addEventListener('click', () => {
        addAdminModal.showModal();
        document.getElementById('new-full-name').focus();
    });
    document.querySelectorAll('.deactivate-button').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('deactivate-user-id').value = button.dataset.id;
            document.getElementById('deactivate-message').textContent =
                'Deactivate ' + button.dataset.name + '?';
            deactivateModal.showModal();
        });
    });
    document.querySelectorAll('.close-modal').forEach((button) => {
        button.addEventListener('click', () => button.closest('.modal').close());
    });
    // Clicking the backdrop (outside the dialog box) closes it, as the old overlay did.
    document.querySelectorAll('.modal').forEach((modal) => {
        modal.addEventListener('click', (event) => {
            const box = modal.getBoundingClientRect();
            const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
            if (event.target === modal && outside) modal.close();
        });
    });
    // After a failed "add admin" submit the server asks for the dialog to be shown again.
    if (addAdminModal.hasAttribute('data-open-on-load')) {
        addAdminModal.showModal();
    }
</script>
</body>
</html>
