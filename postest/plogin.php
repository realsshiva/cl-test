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
	<style>
		.actions { display: grid; gap: 10px; }
		.actions form { margin: 0; }
		.zreport-hint { margin: 6px 0 0; text-align: center; }
		#login-form .cl-dialog-actions { flex-direction: column-reverse; align-items: stretch; margin-top: 6px; }
	</style>
</head>
<body>
	<main class="cl-auth">
		<div class="cl-auth-card">
			<img class="cl-auth-logo" src="<?= clStaffLogo('pos') ?>" alt="CakeLab Point of Sale">
			<h1 class="cl-auth-title">POS Sign In</h1>
			<p class="cl-auth-subtitle">Sign in as the shared Owner, Retail Cashier, or Retail Manager.</p>
			<?php if ($message !== ''): ?><p class="cl-alert cl-alert-danger" role="alert"><?= posEscape($message) ?></p><?php endif; ?>
			<div id="mode-selection" <?= $showLoginForm ? 'hidden' : '' ?>>
				<div class="actions">
					<button class="cl-btn cl-btn-primary cl-btn-lg cl-btn-block" type="button" id="show-login"><?= clIcon('user') ?>Log In</button>
					<form method="post" action="zreceipt.php">
						<input type="hidden" name="action" value="print_daily_zreport">
						<input type="hidden" name="source" value="landing">
						<input type="hidden" name="business_date" value="<?= posEscape($todayRow['today'] ?? '') ?>">
						<input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
						<button class="cl-btn cl-btn-secondary cl-btn-lg cl-btn-block" type="submit" <?= $zReportReady ? '' : 'disabled' ?>
							title="<?= $zReportReady ? "Print today's Z-report." : posEscape($zReportStatusError !== '' ? $zReportStatusError : 'Available after both cashier shifts have closed.') ?>">
							<?= clIcon('print') ?>Z-Report
						</button>
						<p class="cl-hint zreport-hint"><?= $zReportReady ? "Print today's Z-report." : posEscape($zReportStatusError !== '' ? $zReportStatusError : 'Available after both cashier shifts have closed.') ?></p>
					</form>
				</div>
			</div>
			<form id="login-form" method="post" <?= $showLoginForm ? '' : 'hidden' ?>>
				<input type="hidden" name="csrf_token" value="<?= posEscape($csrfToken) ?>">
				<input type="hidden" name="action" value="login">
				<div class="cl-field">
					<label for="username">Username</label>
					<input id="username" name="username" type="text" autocomplete="username" required>
				</div>
				<div class="cl-field">
					<label for="password">Password</label>
					<input id="password" name="password" type="password" autocomplete="current-password" required>
				</div>
				<div class="cl-dialog-actions">
					<button class="cl-btn cl-btn-ghost cl-btn-block" type="button" id="back-button">Back</button>
					<button class="cl-btn cl-btn-primary cl-btn-lg cl-btn-block" type="submit">Log In</button>
				</div>
			</form>
		</div>
	</main>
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
		});
	</script>
</body>
</html>