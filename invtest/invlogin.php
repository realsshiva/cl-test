<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if (isset($_SESSION['invtest_user_role'])) {
    header('Location: ' . invtestPostLoginLocation());
    exit;
}

$message = '';
$showAdminForm = false;
$csrfToken = invtestCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $showAdminForm = ($_POST['mode'] ?? '') === 'admin';
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(400);
        $message = 'This form expired. Reload the page and try again.';
    } elseif (($_POST['mode'] ?? '') === 'baker') {
        session_regenerate_id(true);
        unset($_SESSION['pos_user_id'], $_SESSION['pos_user_name'], $_SESSION['pos_user_role'], $_SESSION['pos_csrf_token']);
        unset($_SESSION['invtest_after_login']);
        $_SESSION['invtest_user_role'] = 'baker';
        $_SESSION['invtest_user_name'] = 'Baker';
        header('Location: /cl-test/invtest/dashboard.php');
        exit;
    } elseif ($showAdminForm) {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        if (!is_string($username) || !is_string($password) || trim($username) === '' || $password === '') {
            $message = 'Enter your username and password.';
        } else {
            try {
                $statement = $conn->prepare(
                    'SELECT `ua-userID`, `ua-fullName`, `ua-passwordHash`, `ua-userRole`
                     FROM `m15-user_account`
                     WHERE `ua-username` = ? AND `ua-is_active` = 1
                     LIMIT 1'
                );
                $username = trim($username);
                $statement->bind_param('s', $username);
                $statement->execute();
                $account = $statement->get_result()->fetch_assoc();
                $statement->close();

                if ($account
                    && in_array($account['ua-userRole'], ['owner', 'admin'], true)
                    && password_verify($password, $account['ua-passwordHash'])) {
                    session_regenerate_id(true);
                    unset($_SESSION['pos_user_id'], $_SESSION['pos_user_name'], $_SESSION['pos_user_role'], $_SESSION['pos_csrf_token']);
                    $_SESSION['invtest_user_id'] = (int)$account['ua-userID'];
                    $_SESSION['invtest_user_name'] = (string)$account['ua-fullName'];
                    $_SESSION['invtest_user_role'] = (string)$account['ua-userRole'];
                    header('Location: ' . invtestPostLoginLocation());
                    exit;
                }

                $message = 'Username or password is incorrect, or the account is inactive.';
            } catch (mysqli_sql_exception $exception) {
                error_log('Inventory sign-in failed: ' . $exception->getMessage());
                $message = 'Sign-in could not be completed. Check the PHP error log for database details.';
            }
        }
    } else {
        http_response_code(400);
        $message = 'Choose Admin or Baker to continue.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign In · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
    <style>
        .mode-buttons { display: grid; gap: 10px; }
        .mode-buttons form { margin: 0; }
        .admin-actions { display: grid; gap: 10px; margin-top: 6px; }
    </style>
</head>
<body>
    <main class="cl-auth">
        <div class="cl-auth-card">
            <img class="cl-auth-logo" src="<?= clStaffLogo('inventory') ?>" alt="CakeLab Inventory">
            <h1 class="cl-auth-title">Inventory Sign In</h1>
            <p class="cl-auth-subtitle">Select a mode to continue.</p>

            <?php if ($message !== ''): ?>
                <p class="cl-alert cl-alert-danger" role="alert"><?= invtestEscape($message) ?></p>
            <?php endif; ?>

            <div id="mode-selection" class="mode-buttons" <?= $showAdminForm ? 'hidden' : '' ?>>
                <button class="cl-btn cl-btn-primary cl-btn-lg cl-btn-block" type="button" id="admin-mode">Admin</button>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
                    <input type="hidden" name="mode" value="baker">
                    <button class="cl-btn cl-btn-secondary cl-btn-lg cl-btn-block" type="submit">Baker</button>
                </form>
            </div>

            <form id="admin-form" method="post" <?= $showAdminForm ? '' : 'hidden' ?>>
                <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
                <input type="hidden" name="mode" value="admin">
                <div class="cl-field">
                    <label for="username">Username</label>
                    <input id="username" name="username" type="text" autocomplete="username" required>
                </div>
                <div class="cl-field">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                </div>
                <div class="admin-actions">
                    <button class="cl-btn cl-btn-primary cl-btn-lg cl-btn-block" type="submit">Sign in</button>
                    <button class="cl-btn cl-btn-ghost cl-btn-block" type="button" id="back-button">Back</button>
                </div>
            </form>
        </div>
    </main>
    <script>
        const adminForm = document.getElementById('admin-form');
        const modeSelection = document.getElementById('mode-selection');
        document.getElementById('admin-mode').addEventListener('click', () => {
            modeSelection.hidden = true;
            adminForm.hidden = false;
            document.getElementById('username').focus();
        });
        document.getElementById('back-button').addEventListener('click', () => {
            adminForm.hidden = true;
            modeSelection.hidden = false;
        });
    </script>
</body>
</html>
