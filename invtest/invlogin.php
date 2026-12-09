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
</head>
<body>
    <div class="cl-login" data-system="inventory">
        <main class="cl-login-main">
            <div class="cl-login-card">
                <?= clLoginLogo('inventory') ?>

                <?php if ($message !== ''): ?>
                    <p class="cl-alert cl-alert-danger" role="alert"><?= clIcon('alert') ?><span><?= invtestEscape($message) ?></span></p>
                <?php endif; ?>

                <section id="mode-selection" aria-labelledby="mode-heading" <?= $showAdminForm ? 'hidden' : '' ?>>
                    <h1 class="cl-login-title" id="mode-heading">Sign in</h1>
                    <div class="cl-login-choices">
                        <button class="cl-login-choice" type="button" id="admin-mode">
                            <span class="cl-login-choice-icon"><?= clIcon('user') ?></span>Admin
                        </button>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
                            <input type="hidden" name="mode" value="baker">
                            <button class="cl-login-choice" type="submit">
                                <span class="cl-login-choice-icon"><i style="--art: url('/cl-test/assets/icons/navigation/operations.svg');"></i></span>Baker
                            </button>
                        </form>
                    </div>
                </section>

                <form id="admin-form" method="post" data-cl-busy aria-labelledby="admin-heading" <?= $showAdminForm ? '' : 'hidden' ?>>
                    <button class="cl-login-back" type="button" id="back-button"><?= clIcon('arrow-left') ?>Back</button>
                    <h1 class="cl-login-title" id="admin-heading">Admin sign in</h1>
                    <input type="hidden" name="csrf_token" value="<?= invtestEscape($csrfToken) ?>">
                    <input type="hidden" name="mode" value="admin">
                    <div class="cl-field cl-login-field">
                        <label for="username">Username</label>
                        <div class="cl-login-input"><?= clIcon('user') ?>
                            <input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required
                                value="<?= invtestEscape(is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '') ?>">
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
            <?= clLoginFooter('inventory') ?>
        </main>
    </div>
    <?php clLoginFormScript(); ?>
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
            document.getElementById('admin-mode').focus();
        });
        if (!adminForm.hidden) {
            document.getElementById(document.getElementById('username').value ? 'password' : 'username').focus();
        }
    </script>
</body>
</html>
