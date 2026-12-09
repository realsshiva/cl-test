<?php
require_once __DIR__ . '/pos_zreport_helpers.php';

if (isset($_SESSION['pos_user_id'])) {
	posRequireLogin();
	$destination = posIsOwner()
		? '/cl-test/postest/counter.php'
		: (posIsManager()
			? '/cl-test/postest/records.php'
			: '/cl-test/postest/opening_cash.php');
	header('Location: ' . $destination);
	exit;
}

$message = '';
$showLoginForm = false;
$csrfToken = posCsrfToken();
$zReportReady = false;
$zReportStatusError = '';
try {
	$todayResult = $conn->query('SELECT CURDATE() AS `today`');
	$todayRow = $todayResult->fetch_assoc();
	if (!$todayRow || !isset($todayRow['today'])) {
		throw new RuntimeException('The database did not return its current business date.');
	}
	$zReportReady = posIsDailyZReportReady((string)$todayRow['today']);
} catch (mysqli_sql_exception | RuntimeException $exception) {
	error_log('POS landing Z-report availability check failed: ' . $exception->getMessage());
	$zReportStatusError = 'Z-report availability could not be checked.';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$showLoginForm = ($_POST['action'] ?? '') === 'login';
	$submittedToken = $_POST['csrf_token'] ?? '';

	if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
		http_response_code(400);
		$message = 'This form expired. Reload the page and try again.';
	} elseif (!$showLoginForm) {
		http_response_code(400);
		$message = 'Choose Log In to continue.';
	} else {
		$usernameInput = $_POST['username'] ?? '';
		$passwordInput = $_POST['password'] ?? '';
		if (!is_string($usernameInput) || !is_string($passwordInput)
			|| trim($usernameInput) === '' || $passwordInput === '') {
			$message = 'Enter your username and password.';
		} else {
			try {
				$username = trim($usernameInput);
				$statement = $conn->prepare(
					'SELECT `ua-userID`, `ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`
					 FROM `m15-user_account`
					 WHERE `ua-username` = ? AND `ua-is_active` = 1
					   AND `ua-userRole` IN (\'owner\', \'Retail Cashier\', \'Retail Manager\')
					 LIMIT 2'
				);
				$statement->bind_param('s', $username);
				$statement->execute();
				$result = $statement->get_result();
				$account = $result->num_rows === 1 ? $result->fetch_assoc() : null;
				$statement->close();

				if ($account && password_verify($passwordInput, (string)$account['ua-passwordHash'])) {
					posStartSession($account);
					$destination = $account['ua-userRole'] === 'owner'
						? '/cl-test/postest/counter.php'
						: ($account['ua-userRole'] === 'Retail Manager'
							? '/cl-test/postest/records.php'
							: '/cl-test/postest/opening_cash.php');
					header('Location: ' . $destination);
					exit;
				}
				$message = 'Username or password is incorrect, or the account is inactive.';
			} catch (mysqli_sql_exception $exception) {
				error_log('POS sign-in failed: ' . $exception->getMessage());
				$message = 'Sign-in could not be completed. Check the PHP error log for database details.';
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
    <title>Sign In · CakeLab POS</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
</head>
<body>
    <?php $zReportHint = $zReportReady ? "Print today's Z-report." : ($zReportStatusError !== '' ? $zReportStatusError : 'Available once at least ' . POS_MIN_SHIFTS_FOR_Z . ' cashier shifts are closed and none is still open.'); ?>
    <div class="cl-login" data-system="pos">
        <main class="cl-login-main">
            <div class="cl-login-card">
                <?= clLoginLogo('pos') ?>

                <?php if ($message !== ''): ?>
                    <p class="cl-alert cl-alert-danger" role="alert"><?= clIcon('alert') ?><span><?= posEscape($message) ?></span></p>
                <?php endif; ?>

                <section id="mode-selection" aria-labelledby="mode-heading" <?= $showLoginForm ? 'hidden' : '' ?>>
                    <h1 class="cl-login-title" id="mode-heading">Sign in</h1>
                    <div class="cl-login-choices">
                        <button class="cl-login-choice" type="button" id="show-login">
                            <span class="cl-login-choice-icon"><?= clIcon('user') ?></span>Log In
                        </button>
                        <form method="post" action="zreceipt.php">
                            <input type="hidden" name="action" value="print_daily_zreport">
                            <input type="hidden" name="source" value="landing">
                            <input type="hidden" name="business_date" value="<?= posEscape($todayRow['today'] ?? '') ?>">
                            <input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
                            <button class="cl-login-choice" type="submit" <?= $zReportReady ? '' : 'disabled' ?> title="<?= posEscape($zReportHint) ?>" aria-label="Z-Report. <?= posEscape($zReportHint) ?>">
                                <span class="cl-login-choice-icon"><?= clIcon($zReportReady ? 'receipt' : 'lock') ?></span>Z-Report
                            </button>
                        </form>
                    </div>
                </section>

                <form id="login-form" method="post" data-cl-busy aria-labelledby="login-heading" <?= $showLoginForm ? '' : 'hidden' ?>>
                    <button class="cl-login-back" type="button" id="back-button"><?= clIcon('arrow-left') ?>Back</button>
                    <h1 class="cl-login-title" id="login-heading">POS sign in</h1>
                    <input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
                    <input type="hidden" name="action" value="login">
                    <div class="cl-field cl-login-field">
                        <label for="username">Username</label>
                        <div class="cl-login-input"><?= clIcon('user') ?>
                            <input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required
                                value="<?= posEscape(is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '') ?>">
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
                    <button class="cl-login-submit" type="submit"><span data-busy-label="Logging in…">Log In</span></button>
                </form>
            </div>
            <?= clLoginFooter('pos') ?>
        </main>
    </div>
    <?php clLoginFormScript(); ?>
    <script>
        const loginForm = document.getElementById('login-form');
        const modeSelection = document.getElementById('mode-selection');
        document.getElementById('show-login').addEventListener('click', () => {
            modeSelection.hidden = true;
            loginForm.hidden = false;
            document.getElementById('username').focus();
        });
        document.getElementById('back-button').addEventListener('click', () => {
            loginForm.hidden = true;
            modeSelection.hidden = false;
            document.getElementById('show-login').focus();
        });
        if (!loginForm.hidden) {
            document.getElementById(document.getElementById('username').value ? 'password' : 'username').focus();
        }
    </script>
</body>
</html>
