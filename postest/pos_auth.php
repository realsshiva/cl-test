<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}

require_once __DIR__ . '/../invtest/db.php';
require_once __DIR__ . '/../assets/photo.php';   // clPhotoUrl(): product photos

function posIsOwner(): bool
{
	return ($_SESSION['pos_user_role'] ?? '') === 'owner';
}

function posIsManager(): bool
{
	return ($_SESSION['pos_user_role'] ?? '') === 'Retail Manager';
}

function posIsCashier(): bool
{
	return ($_SESSION['pos_user_role'] ?? '') === 'Retail Cashier';
}

function posRequireLogin(bool $jsonResponse = false): void
{
	static $verified = false;
	if ($verified) {
		return;
	}

	$userId = filter_var($_SESSION['pos_user_id'] ?? '', FILTER_VALIDATE_INT);
	$role = $_SESSION['pos_user_role'] ?? '';
	if ($userId === false || $userId < 1
		|| !in_array($role, ['owner', 'Retail Cashier', 'Retail Manager'], true)) {
		posRejectLogin($jsonResponse);
	}

	global $conn;
	$statement = $conn->prepare(
		'SELECT `ua-fullName`, `ua-username`, `ua-userRole`, `ua-is_active`
		 FROM `m15-user_account`
		 WHERE `ua-userID` = ? LIMIT 1'
	);
	$statement->bind_param('i', $userId);
	$statement->execute();
	$account = $statement->get_result()->fetch_assoc();
	$statement->close();

	if (!$account
		|| (int)$account['ua-is_active'] !== 1
		|| $account['ua-userRole'] !== $role) {
		posRejectLogin($jsonResponse);
	}

	$_SESSION['pos_user_name'] = (string)$account['ua-fullName'];
	$_SESSION['pos_user_username'] = (string)$account['ua-username'];
	$verified = true;
}

function posRejectLogin(bool $jsonResponse): void
{
	unset(
		$_SESSION['pos_user_id'],
		$_SESSION['pos_user_name'],
		$_SESSION['pos_user_username'],
		$_SESSION['pos_user_role'],
		$_SESSION['pos_csrf_token']
	);
	session_regenerate_id(true);
	if ($jsonResponse) {
		http_response_code(401);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['message' => 'Sign in to the POS system to continue.']);
		exit;
	}
	header('Location: /cl-test/postest/plogin.php');
	exit;
}

function posRequireOwner(): void
{
	posRequireLogin();
	if (!posIsOwner()) {
		http_response_code(403);
		exit('This page is available to the POS owner only.');
	}
}

function posStartSession(array $account): void
{
	session_regenerate_id(true);
	unset($_SESSION['pos_shift_id']);
	unset($_SESSION['invtest_csrf_token']);
	$userId = (int)$account['ua-userID'];
	$fullName = (string)$account['ua-fullName'];
	$role = (string)$account['ua-userRole'];

	$_SESSION['pos_user_id'] = $userId;
	$_SESSION['pos_user_name'] = $fullName;
	$_SESSION['pos_user_username'] = (string)($account['ua-username'] ?? '');
	$_SESSION['pos_user_role'] = $role;
	$_SESSION['pos_csrf_token'] = bin2hex(random_bytes(32));

	if ($role === 'owner') {
		$_SESSION['invtest_user_id'] = $userId;
		$_SESSION['invtest_user_name'] = $fullName;
		$_SESSION['invtest_user_role'] = 'owner';
		unset($_SESSION['invtest_after_login']);
	} else {
		unset(
			$_SESSION['invtest_user_id'],
			$_SESSION['invtest_user_name'],
			$_SESSION['invtest_user_role'],
			$_SESSION['invtest_after_login'],
			$_SESSION['invtest_csrf_token']
		);
	}
}

function posCsrfToken(): string
{
	if (empty($_SESSION['pos_csrf_token'])) {
		$_SESSION['pos_csrf_token'] = bin2hex(random_bytes(32));
	}
	return $_SESSION['pos_csrf_token'];
}

function posVerifyManagerCredentials($username, $password): bool
{
	return posManagerAccountId($username, $password) !== null;
}

function posManagerAccountId($username, $password): ?int
{
	if (!is_string($username) || !is_string($password) || trim($username) === '' || $password === '') {
		return null;
	}

	global $conn;
	$role = 'Retail Manager';
	$username = trim($username);
	$statement = $conn->prepare(
		'SELECT `ua-userID`, `ua-passwordHash`
		 FROM `m15-user_account`
		 WHERE `ua-username` = ? AND `ua-userRole` = ? AND `ua-is_active` = 1
		 LIMIT 2'
	);
	$statement->bind_param('ss', $username, $role);
	$statement->execute();
	$result = $statement->get_result();
	$account = $result->num_rows === 1 ? $result->fetch_assoc() : null;
	$statement->close();

	return $account !== null && password_verify($password, (string)$account['ua-passwordHash'])
		? (int)$account['ua-userID']
		: null;
}

function posEscape($value): string
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
