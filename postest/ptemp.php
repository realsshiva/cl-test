<?php
$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('This temporary setup page can only be used from this computer.');
}

session_start();
require __DIR__ . '/../invtest/db.php';

if (empty($_SESSION['temporary_pos_setup_token'])) {
    $_SESSION['temporary_pos_setup_token'] = bin2hex(random_bytes(32));
}

$allowedRoles = ['Retail Cashier', 'Retail Manager'];
$message = '';
$messageType = '';
$fullName = '';
$username = '';
$userRole = 'Retail Cashier';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken)
        || !hash_equals($_SESSION['temporary_pos_setup_token'], $submittedToken)) {
        http_response_code(400);
        $message = 'The form expired. Reload the page and try again.';
        $messageType = 'error';
    } else {
        $fullNameInput = $_POST['full_name'] ?? '';
        $usernameInput = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $roleInput = $_POST['user_role'] ?? '';

        if (!is_string($fullNameInput)
            || !is_string($usernameInput)
            || !is_string($password)
            || !is_string($roleInput)) {
            $message = 'Invalid form data. Reload the page and try again.';
            $messageType = 'error';
        } else {
            $fullName = trim($fullNameInput);
            $username = trim($usernameInput);
            $userRole = $roleInput;

            if ($fullName === '' || $username === '' || $password === '') {
                $message = 'Enter a full name, username, and password.';
                $messageType = 'error';
            } elseif (!in_array($userRole, $allowedRoles, true)) {
                $message = 'Select Retail Cashier or Retail Manager.';
                $messageType = 'error';
            } else {
                try {
                    $usernameCheck = $conn->prepare(
                        'SELECT 1 FROM `m15-user_account` WHERE `ua-username` = ? LIMIT 1'
                    );
                    $usernameCheck->bind_param('s', $username);
                    $usernameCheck->execute();
                    $usernameExists = $usernameCheck->get_result()->num_rows > 0;
                    $usernameCheck->close();

                    if ($usernameExists) {
                        $message = 'That username is already in use.';
                        $messageType = 'error';
                    } else {
                        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                        $statement = $conn->prepare(
                            'INSERT INTO `m15-user_account`
                                (`ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`,
                                 `ua-is_active`, `ua-createdAt`, `ua-updatedAt`)
                             VALUES (?, ?, ?, ?, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
                        );
                        $statement->bind_param('ssss', $fullName, $username, $passwordHash, $userRole);
                        $statement->execute();
                        $statement->close();

                        $message = 'POS account created successfully.';
                        $messageType = 'success';
                        $fullName = '';
                        $username = '';
                        $userRole = 'Retail Cashier';
                    }
                } catch (mysqli_sql_exception $exception) {
                    error_log('Temporary POS account setup failed: ' . $exception->getMessage());
                    $message = 'The account could not be created. Check the PHP error log for database details.';
                    $messageType = 'error';
                }
            }
        }
    }
}

function escapeHtml($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Temporary POS Account Setup · CakeLab POS</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
    <style>
        body { font-family: Arial, sans-serif; max-width: 32rem; margin: 3rem auto; padding: 0 1rem; color: #222; }
        label { display: block; margin: 1rem 0 .35rem; }
        input, select, button { box-sizing: border-box; width: 100%; padding: .65rem; }
        button { margin-top: 1.25rem; cursor: pointer; }
        .message { padding: .75rem; background: #f2f2f2; }
        .error { color: #8b0000; }
        .success { color: #176b2c; }
    </style>
</head>
<body>
    <h1>Temporary POS Account Setup</h1>
    <p>Create a Retail Cashier or Retail Manager account. The shared Owner account is managed in the other systems.</p>

    <?php if ($message !== ''): ?>
        <p class="message <?= escapeHtml($messageType) ?>" role="status"><?= escapeHtml($message) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['temporary_pos_setup_token']) ?>">

        <label for="full_name">Full name</label>
        <input id="full_name" name="full_name" type="text" required autocomplete="name"
               value="<?= escapeHtml($fullName) ?>">

        <label for="username">Username</label>
        <input id="username" name="username" type="text" required autocomplete="username"
               value="<?= escapeHtml($username) ?>">

        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="new-password">

        <label for="user_role">Role</label>
        <select id="user_role" name="user_role" required>
            <?php foreach ($allowedRoles as $role): ?>
                <option value="<?= escapeHtml($role) ?>" <?= $userRole === $role ? 'selected' : '' ?>>
                    <?= escapeHtml($role) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Create account</button>
    </form>
</body>
</html>