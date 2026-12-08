<?php
require_once __DIR__ . '/auth.php';
invtestRequireStaff();
require_once __DIR__ . '/db.php';

$userId = (int)$_SESSION['invtest_user_id'];
$statement = $conn->prepare(
    'SELECT `ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`
     FROM `m15-user_account`
     WHERE `ua-userID` = ? AND `ua-is_active` = 1 LIMIT 1'
);
$statement->bind_param('i', $userId);
$statement->execute();
$account = $statement->get_result()->fetch_assoc();
$statement->close();

if (!$account || $account['ua-userRole'] !== $_SESSION['invtest_user_role']) {
    http_response_code(403);
    exit('Your account could not be loaded. Sign in again.');
}

$csrfToken = invtestCsrfToken();
$message = '';
$error = '';
$fullName = (string)$account['ua-fullName'];
$username = (string)$account['ua-username'];

$messageCode = $_GET['message'] ?? '';
if ($messageCode === 'updated') {
    $message = 'Your account details were updated.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $fullNameInput = $_POST['full_name'] ?? '';
    $usernameInput = $_POST['username'] ?? '';
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(400);
        $error = 'This form expired. Reload the page and try again.';
    } elseif (!is_string($fullNameInput)
        || !is_string($usernameInput)
        || !is_string($currentPassword)
        || !is_string($newPassword)
        || !is_string($confirmPassword)) {
        $error = 'Invalid account details.';
    } else {
        $fullName = trim($fullNameInput);
        $username = trim($usernameInput);

        if ($fullName === '' || $username === '') {
            $error = 'Full name and username are required.';
        } elseif ($newPassword !== ''
            && ($currentPassword === '' || !password_verify($currentPassword, $account['ua-passwordHash']))) {
            $error = 'Enter your current password to change your password.';
        } elseif ($newPassword !== '' && strlen($newPassword) < 8) {
            $error = 'New passwords must be at least 8 characters.';
        } elseif ($newPassword !== '' && $newPassword !== $confirmPassword) {
            $error = 'The new password and confirmation do not match.';
        } else {
            try {
                $usernameCheck = $conn->prepare(
                    'SELECT 1 FROM `m15-user_account`
                     WHERE `ua-username` = ? AND `ua-userID` <> ? LIMIT 1'
                );
                $usernameCheck->bind_param('si', $username, $userId);
                $usernameCheck->execute();
                $usernameExists = $usernameCheck->get_result()->num_rows > 0;
                $usernameCheck->close();

                if ($usernameExists) {
                    $error = 'That username is already in use.';
                } else {
                    $role = (string)$_SESSION['invtest_user_role'];
                    if ($newPassword === '') {
                        $update = $conn->prepare(
                            'UPDATE `m15-user_account`
                             SET `ua-fullName` = ?, `ua-username` = ?, `ua-updatedAt` = CURRENT_TIMESTAMP
                             WHERE `ua-userID` = ? AND `ua-userRole` = ? AND `ua-is_active` = 1'
                        );
                        $update->bind_param('ssis', $fullName, $username, $userId, $role);
                    } else {
                        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                        $update = $conn->prepare(
                            'UPDATE `m15-user_account`
                             SET `ua-fullName` = ?, `ua-username` = ?, `ua-passwordHash` = ?,
                                 `ua-updatedAt` = CURRENT_TIMESTAMP
                             WHERE `ua-userID` = ? AND `ua-userRole` = ? AND `ua-is_active` = 1'
                        );
                        $update->bind_param('sssis', $fullName, $username, $passwordHash, $userId, $role);
                    }

                    $update->execute();
                    $changed = $update->affected_rows;
                    $update->close();

                    if ($changed === 0) {
                        $check = $conn->prepare(
                            'SELECT 1 FROM `m15-user_account`
                             WHERE `ua-userID` = ? AND `ua-userRole` = ? AND `ua-is_active` = 1 LIMIT 1'
                        );
                        $check->bind_param('is', $userId, $role);
                        $check->execute();
                        $accountStillActive = $check->get_result()->num_rows > 0;
                        $check->close();

                        if (!$accountStillActive) {
                            http_response_code(403);
                            exit('Your account is no longer active. Sign in again.');
                        }
                    }

                    $_SESSION['invtest_user_name'] = $fullName;
                    header('Location: myacc.php?message=updated');
                    exit;
                }
            } catch (mysqli_sql_exception $exception) {
                error_log('Self-service account update failed: ' . $exception->getMessage());
                $error = 'Your account could not be updated. Check the PHP error log for database details.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Your Account · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .account-card { max-width: 640px; }
        .account-role { display: flex; align-items: center; gap: 10px; margin: 0 0 6px; }
        .password-group { margin: 6px 0 14px; padding-top: 18px; border-top: 1px solid var(--cl-border); }
        .form-actions { display: flex; justify-content: flex-end; margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--cl-border); }
    </style>
</head>
<body>
<?php include __DIR__ . '/nav.php'; ?>
<main class="cl-main">
    <header class="cl-page-header">
        <div>
            <p class="cl-eyebrow">Account</p>
            <h1 class="cl-title">Manage Your Account</h1>
            <p class="cl-subtitle">Update your own Inventory and Sales account. Your role cannot be changed here.</p>
        </div>
    </header>

    <div class="account-card">
        <?php if ($message !== ''): ?><p class="cl-alert cl-alert-success" role="status"><?= invtestEscape($message) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= invtestEscape($error) ?></p><?php endif; ?>

        <section class="cl-card">
            <p class="account-role"><span class="cl-label">Role</span> <span class="cl-tag cl-tag-accent"><?= invtestEscape(ucfirst($account['ua-userRole'])) ?></span></p>
            <p class="cl-hint">Passwords are stored as hashes and cannot be viewed. Leave the new-password fields blank to keep your current password.</p>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
                <div class="cl-field" style="margin-top:18px">
                    <label for="full-name">Full name</label>
                    <input id="full-name" name="full_name" value="<?= invtestEscape($fullName) ?>" required>
                </div>
                <div class="cl-field">
                    <label for="username">Username</label>
                    <input id="username" name="username" autocomplete="username" value="<?= invtestEscape($username) ?>" required>
                </div>
                <div class="password-group">
                    <div class="cl-field">
                        <label for="current-password">Current password (required only to set a new password)</label>
                        <input id="current-password" name="current_password" type="password" autocomplete="current-password">
                    </div>
                    <div class="cl-field">
                        <label for="new-password">New password (optional)</label>
                        <input id="new-password" name="new_password" type="password" autocomplete="new-password" minlength="8">
                    </div>
                    <div class="cl-field">
                        <label for="confirm-password">Confirm new password</label>
                        <input id="confirm-password" name="confirm_password" type="password" autocomplete="new-password">
                    </div>
                    <label class="cl-check"><input id="reveal-passwords" type="checkbox"> Show password fields while typing</label>
                </div>
                <div class="form-actions"><button class="cl-btn cl-btn-primary" type="submit">Save changes</button></div>
            </form>
        </section>
    </div>
</main>
<script>
    document.getElementById('reveal-passwords').addEventListener('change', (event) => {
        const type = event.target.checked ? 'text' : 'password';
        document.getElementById('current-password').type = type;
        document.getElementById('new-password').type = type;
        document.getElementById('confirm-password').type = type;
    });
</script>
</body>
</html>
