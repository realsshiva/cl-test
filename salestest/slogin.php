<?php
// Sales sign-in: owner and admin accounts only. Sales shares the Inventory session
// (invtest_user_*), so a successful sign-in here also opens Inventory for the same account.
require_once __DIR__ . '/../invtest/auth.php';
require_once __DIR__ . '/../invtest/db.php';

$currentRole = $_SESSION['invtest_user_role'] ?? '';
if (in_array($currentRole, ['owner', 'admin'], true)) {
    unset($_SESSION['invtest_after_login']);
    header('Location: /cl-test/salestest/dashboard.php');
    exit;
}

$message = '';
$csrfToken = invtestCsrfToken();
$submittedUsername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $submittedUsername = is_string($username) ? trim($username) : '';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(400);
        $message = 'This form expired. Reload the page and try again.';
    } elseif (!is_string($username) || !is_string($password) || trim($username) === '' || $password === '') {
        $message = 'Enter your username and password.';
    } else {
        try {
            $statement = $conn->prepare(
                'SELECT `ua-userID`, `ua-fullName`, `ua-passwordHash`, `ua-userRole`
                 FROM `m15-user_account`
                 WHERE `ua-username` = ? AND `ua-is_active` = 1
                 LIMIT 1'
            );
            $statement->bind_param('s', $submittedUsername);
            $statement->execute();
            $account = $statement->get_result()->fetch_assoc();
            $statement->close();

            if ($account
                && in_array($account['ua-userRole'], ['owner', 'admin'], true)
                && password_verify($password, $account['ua-passwordHash'])) {
                session_regenerate_id(true);
                unset($_SESSION['pos_user_id'], $_SESSION['pos_user_name'], $_SESSION['pos_user_role'], $_SESSION['pos_csrf_token']);
                unset($_SESSION['invtest_after_login']);
                $_SESSION['invtest_user_id'] = (int)$account['ua-userID'];
                $_SESSION['invtest_user_name'] = (string)$account['ua-fullName'];
                $_SESSION['invtest_user_role'] = (string)$account['ua-userRole'];
                header('Location: /cl-test/salestest/dashboard.php');
                exit;
            }

            $message = 'Username or password is incorrect, or the account is not an active owner or admin.';
        } catch (mysqli_sql_exception $exception) {
            error_log('Sales sign-in failed: ' . $exception->getMessage());
            $message = 'Sign-in could not be completed. Check the PHP error log for database details.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign In · CakeLab Sales</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('sales'); ?>
</head>
<body>
    <div class="cl-login" data-system="sales">
        <main class="cl-login-main">
            <div class="cl-login-card">
                <?= clLoginLogo('sales') ?>

                <?php if ($message !== ''): ?>
                    <p class="cl-alert cl-alert-danger" role="alert"><?= clIcon('alert') ?><span><?= invtestEscape($message) ?></span></p>
                <?php elseif ($currentRole === 'baker'): ?>
                    <p class="cl-alert cl-alert-info" role="status"><?= clIcon('alert') ?><span>Baker access doesn't include Sales. Sign in with an owner or admin account.</span></p>
                <?php endif; ?>

                <form id="sales-form" method="post" data-cl-busy aria-labelledby="sales-heading">
                    <h1 class="cl-login-title" id="sales-heading">Sign in</h1>
                    <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
                    <div class="cl-field cl-login-field">
                        <label for="username">Username</label>
                        <div class="cl-login-input"><?= clIcon('user') ?>
                            <input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required
                                value="<?= invtestEscape($submittedUsername) ?>">
                        </div>
                    </div>
                    <div class="cl-field cl-login-field">
                        <label for="password">Password</label>
                        <div class="cl-login-input cl-login-password"><?= clIcon('lock') ?>
                            <input id="password" name="password" type="password" autocomplete="current-password" required>
                            <button class="cl-login-reveal" type="button" data-cl-reveal="password" aria-label="Show password" aria-pressed="false">
                                <span data-icon="show"><?= clIcon('eye') ?></span><span data-icon="hide" hidden><?= clIcon('eye-off') ?></span>
                            </button>
                        </div>
                    </div>
                    <p class="cl-login-caps" data-cl-capslock="password" hidden><?= clIcon('alert') ?>Caps Lock is on</p>
                    <button class="cl-login-submit" type="submit"><span data-busy-label="Signing in…">Sign in</span></button>
                </form>
            </div>
            <?= clLoginFooter('sales') ?>
        </main>
    </div>
    <?php clLoginFormScript(); ?>
    <script>
        document.getElementById(document.getElementById('username').value ? 'password' : 'username').focus();
    </script>
</body>
</html>
