<?php
require_once __DIR__ . '/auth.php';
invtestRequireLogin();

$submittedToken = $_POST['csrf_token'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !is_string($submittedToken)
    || !hash_equals(invtestCsrfToken(), $submittedToken)) {
    http_response_code(400);
    exit('Invalid logout request.');
}

$returnToSales = ($_POST['from'] ?? '') === 'sales';

$_SESSION = [];
unset($_SESSION['invtest_after_login']);
session_regenerate_id(true);
session_destroy();

header('Location: ' . ($returnToSales ? '/cl-test/salestest/slogin.php' : '/cl-test/invtest/invlogin.php'));
exit;
