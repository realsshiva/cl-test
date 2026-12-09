<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin(true);

function posProfileRespond(int $status, array $response): void
{
	http_response_code($status);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	posProfileRespond(405, ['message' => 'Use POST to update your account.']);
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken) || !hash_equals(posCsrfToken(), $submittedToken)) {
	posProfileRespond(403, ['message' => 'This form expired. Reload the page and try again.']);
}

$fullNameInput = $_POST['full_name'] ?? '';
$usernameInput = $_POST['username'] ?? '';
$currentPassword = $_POST['current_password'] ?? '';
$newPassword = $_POST['new_password'] ?? '';
if (!is_string($fullNameInput) || !is_string($usernameInput)
	|| !is_string($currentPassword) || !is_string($newPassword)) {
	posProfileRespond(400, ['message' => 'Enter valid account details.']);
}

$fullName = trim($fullNameInput);
$username = trim($usernameInput);
if ($fullName === '' || $username === '' || $currentPassword === '') {
	posProfileRespond(400, ['message' => 'Full name, username, and current password are required.']);
}
if ($newPassword !== '' && strlen($newPassword) < 8) {
	posProfileRespond(400, ['message' => 'A new password must be at least 8 characters.']);
}

try {
	$userId = (int)$_SESSION['pos_user_id'];
	$accountQuery = $conn->prepare(
		'SELECT `ua-passwordHash`
		 FROM `m15-user_account`
		 WHERE `ua-userID` = ? AND `ua-is_active` = 1 LIMIT 1'
	);
	$accountQuery->bind_param('i', $userId);
	$accountQuery->execute();
	$account = $accountQuery->get_result()->fetch_assoc();
	$accountQuery->close();
	if (!$account || !password_verify($currentPassword, (string)$account['ua-passwordHash'])) {
		posProfileRespond(403, ['message' => 'Current password is incorrect.']);
	}

	$usernameQuery = $conn->prepare(
		'SELECT 1 FROM `m15-user_account`
		 WHERE `ua-username` = ? AND `ua-userID` <> ? LIMIT 1'
	);
	$usernameQuery->bind_param('si', $username, $userId);
	$usernameQuery->execute();
	$usernameExists = $usernameQuery->get_result()->num_rows > 0;
	$usernameQuery->close();
	if ($usernameExists) {
		posProfileRespond(409, ['message' => 'That username is already in use.']);
	}

	if ($newPassword === '') {
		$update = $conn->prepare(
			'UPDATE `m15-user_account`
			 SET `ua-fullName` = ?, `ua-username` = ?, `ua-updatedAt` = CURRENT_TIMESTAMP
			 WHERE `ua-userID` = ? AND `ua-is_active` = 1'
		);
		$update->bind_param('ssi', $fullName, $username, $userId);
	} else {
		$passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
		$update = $conn->prepare(
			'UPDATE `m15-user_account`
			 SET `ua-fullName` = ?, `ua-username` = ?, `ua-passwordHash` = ?,
			     `ua-updatedAt` = CURRENT_TIMESTAMP
			 WHERE `ua-userID` = ? AND `ua-is_active` = 1'
		);
		$update->bind_param('sssi', $fullName, $username, $passwordHash, $userId);
	}
	$update->execute();
	$update->close();

	$_SESSION['pos_user_name'] = $fullName;
	$_SESSION['pos_user_username'] = $username;
	if (posIsOwner()) {
		$_SESSION['invtest_user_name'] = $fullName;
	}
	posProfileRespond(200, ['message' => 'Account details updated.', 'fullName' => $fullName, 'username' => $username]);
} catch (mysqli_sql_exception $exception) {
	error_log('POS account profile update failed: ' . $exception->getMessage());
	posProfileRespond(500, ['message' => 'Account details could not be updated. Check the PHP error log for database details.']);
}
