<?php
// Kiosk counter sign-in: the owner and Bakeshop Cashier accounts only.
// A cashier goes on to Opening Cash (kopening.php); the owner goes to Order Pending.
require_once __DIR__ . '/../kiosk_auth.php';

if (isset($_SESSION['kiosk_user_id'])) {
	kioskRequireLogin();
	header('Location: ' . kioskHomeUrl());
	exit;
}

$message = '';
$notices = [
	'shift_closed' => 'Your shift is closed and you are logged out.',
	'logged_out' => 'You are logged out.',
];
$noticeCode = $_GET['message'] ?? '';
$notice = is_string($noticeCode) ? ($notices[$noticeCode] ?? '') : '';
$csrfToken = kioskCsrfToken();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$usernameInput = $_POST['username'] ?? '';
	$passwordInput = $_POST['password'] ?? '';
	if (!kioskCsrfIsValid($_POST['csrf_token'] ?? null)) {
		http_response_code(400);
		$message = 'This form expired. Reload the page and try again.';
	} elseif (!is_string($usernameInput) || !is_string($passwordInput)
		|| trim($usernameInput) === '' || $passwordInput === '') {
		$message = 'Enter your username and password.';
	} else {
		try {
			$username = trim($usernameInput);
			$roleOwner = KIOSK_ROLE_OWNER;
			$roleCashier = KIOSK_ROLE_CASHIER;
			$statement = $conn->prepare(
				'SELECT `ua-userID`, `ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`
				 FROM `m15-user_account`
				 WHERE `ua-username` = ? AND `ua-is_active` = 1
				   AND `ua-userRole` IN (?, ?)
				 LIMIT 2'
			);
			$statement->bind_param('sss', $username, $roleOwner, $roleCashier);
			$statement->execute();
			$result = $statement->get_result();
			$account = $result->num_rows === 1 ? $result->fetch_assoc() : null;
			$statement->close();

			if ($account && password_verify($passwordInput, (string)$account['ua-passwordHash'])) {
				kioskStartSession($account);
				header('Location: ' . kioskHomeUrl());
				exit;
			}
			$message = 'Username or password is incorrect, or the account cannot use the kiosk counter.';
		} catch (mysqli_sql_exception $exception) {
			error_log('Kiosk sign-in failed: ' . $exception->getMessage());
			$message = 'Sign-in could not be completed. Please try again.';
		}
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Sign In · CakeLab Kiosk</title>
	<?php kioskStaffHead(); ?>
</head>
<body>
	<div class="cl-login" data-system="kiosk">
		<main class="cl-login-main">
			<div class="cl-login-card">
				<?= clLoginLogo('kiosk') ?>

				<?php if ($notice !== '' && $message === ''): ?>
					<p class="cl-alert cl-alert-success" role="status"><?= clIcon('check') ?><span><?= kioskEscape($notice) ?></span></p>
				<?php endif; ?>
				<?php if ($message !== ''): ?>
					<p class="cl-alert cl-alert-danger" role="alert"><?= clIcon('alert') ?><span><?= kioskEscape($message) ?></span></p>
				<?php endif; ?>

				<form id="login-form" method="post" data-cl-busy aria-labelledby="login-heading">
					<h1 class="cl-login-title" id="login-heading">Kiosk counter sign in</h1>
					<input type="hidden" name="csrf_token" value="<?= kioskEscape($csrfToken) ?>">
					<div class="cl-field cl-login-field">
						<label for="username">Username</label>
						<div class="cl-login-input"><?= clIcon('user') ?>
							<input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required
								value="<?= kioskEscape(is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '') ?>">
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
			<?= clLoginFooter('kiosk') ?>
		</main>
	</div>
	<?php clLoginFormScript(); ?>
	<script>
		document.getElementById(document.getElementById('username').value ? 'password' : 'username').focus();
	</script>
</body>
</html>
