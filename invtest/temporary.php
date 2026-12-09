<?php
$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('This temporary setup page can only be used from this computer.');
}

session_start();
require __DIR__ . '/db.php';

if (empty($_SESSION['temporary_setup_token'])) {
    $_SESSION['temporary_setup_token'] = bin2hex(random_bytes(32));
}

$ownerExists = ownerAccountExists($conn);
$message = '';
$messageType = '';
$fullName = '';
$username = '';
$userRole = 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['temporary_setup_token'], $submittedToken)) {
        http_response_code(400);
        $message = 'The form expired. Reload the page and try again.';
        $messageType = 'error';
    } else {
        $fullNameInput = $_POST['full_name'] ?? '';
        $usernameInput = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $userRole = $_POST['user_role'] ?? '';

        if (!is_string($fullNameInput) || !is_string($usernameInput) || !is_string($password) || !is_string($userRole)) {
            $message = 'Invalid form data. Reload the page and try again.';
            $messageType = 'error';
        } else {
            $fullName = trim($fullNameInput);
            $username = trim($usernameInput);

            if ($fullName === '' || $username === '' || $password === '') {
                $message = 'Enter a full name, username, and password.';
                $messageType = 'error';
            } elseif (!in_array($userRole, ['owner', 'admin'], true)) {
                $message = 'Select either owner or admin.';
                $messageType = 'error';
            } else {
                $ownerLockAcquired = false;
                try {
                    $canCreateAccount = $userRole !== 'owner';

                    if ($userRole === 'owner') {
                        $lockResult = $conn->query("SELECT GET_LOCK('cl_invtest_owner_account_setup', 10)");
                        $lockRow = $lockResult->fetch_row();
                        $lockResult->close();
                        $ownerLockAcquired = isset($lockRow[0]) && (int) $lockRow[0] === 1;

                        if (!$ownerLockAcquired) {
                            $message = 'Could not safely check owner availability. Please try again.';
                            $messageType = 'error';
                        } elseif (ownerAccountExists($conn)) {
                            $ownerExists = true;
                            $userRole = 'admin';
                            $message = 'An owner account already exists. Only one owner account can be created.';
                            $messageType = 'error';
                        } else {
                            $canCreateAccount = true;
                        }
                    }

                    if ($canCreateAccount) {
                        $createdRole = $userRole;
                        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                        $statement = $conn->prepare(
                            'INSERT INTO `m15-user_account` '
                            . '(`ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`, '
                            . '`ua-is_active`, `ua-createdAt`, `ua-updatedAt`) '
                            . 'VALUES (?, ?, ?, ?, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
                        );
                        $statement->bind_param('ssss', $fullName, $username, $passwordHash, $userRole);
                        $statement->execute();
                        $statement->close();

                        $message = 'Account created successfully.';
                        $messageType = 'success';
                        $fullName = '';
                        $username = '';
                        $userRole = 'admin';
                        if ($createdRole === 'owner') {
                            $ownerExists = true;
                        }
                    }
                } catch (mysqli_sql_exception $exception) {
                    error_log('Temporary account setup failed: ' . $exception->getMessage());
                    $message = 'The account could not be created. Check the PHP error log for database details.';
                    $messageType = 'error';
                } finally {
                    if ($ownerLockAcquired) {
                        $releaseResult = $conn->query("SELECT RELEASE_LOCK('cl_invtest_owner_account_setup')");
                        $releaseResult->close();
                    }
                }
            }
        }
    }
}

function escapeHtml($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function ownerAccountExists(mysqli $conn)
{
    $ownerRole = 'owner';
    $statement = $conn->prepare(
        'SELECT 1 FROM `m15-user_account` WHERE `ua-userRole` = ? LIMIT 1'
    );
    $statement->bind_param('s', $ownerRole);
    $statement->execute();
    $statement->store_result();
    $exists = $statement->num_rows > 0;
    $statement->close();

    return $exists;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Temporary Account Setup · CakeLab Inventory</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('inventory'); ?>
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
    <h1>Temporary Account Setup</h1>
    <p>Create an owner or admin account. Passwords are stored as secure hashes.</p>

    <?php if ($message !== ''): ?>
        <p class="message <?= escapeHtml($messageType) ?>" role="status"><?= escapeHtml($message) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['temporary_setup_token']) ?>">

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
            <option value="owner" <?= $userRole === 'owner' ? 'selected' : '' ?>
                <?= $ownerExists ? 'disabled' : '' ?>>Owner<?= $ownerExists ? ' (already created)' : '' ?></option>
            <option value="admin" <?= $userRole === 'admin' ? 'selected' : '' ?>>Admin</option>
        </select>

        <button type="submit">Create account</button>
    </form>
</body>
</html>