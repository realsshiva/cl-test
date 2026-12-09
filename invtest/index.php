<?php
require_once __DIR__ . '/auth.php';

if (isset($_SESSION['invtest_user_role'])) {
    header('Location: /cl-test/invtest/dashboard.php');
} else {
    header('Location: /cl-test/invtest/invlogin.php');
}
exit;
