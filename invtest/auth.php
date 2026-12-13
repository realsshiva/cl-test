<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function invtestRequireLogin(): void
{
    static $accountVerified = false;
    $role = $_SESSION['invtest_user_role'] ?? '';

    if (!in_array($role, ['owner', 'admin', 'baker'], true)) {
        invtestRedirectToSignIn();
    }

    if ($role === 'baker' || $accountVerified) {
        return;
    }

    global $conn;
    require_once __DIR__ . '/db.php';

    $userId = filter_var($_SESSION['invtest_user_id'] ?? '', FILTER_VALIDATE_INT);
    if ($userId === false || $userId < 1) {
        invtestRedirectToSignIn();
    }

    $statement = $conn->prepare(
        'SELECT `ua-fullName`, `ua-userRole`, `ua-is_active`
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
        invtestRedirectToSignIn();
    }

    $_SESSION['invtest_user_name'] = (string)$account['ua-fullName'];
    $accountVerified = true;
}

// True when the current request is a Sales system page (they share this sign-in session).
function invtestIsSalesRequest(): bool
{
    $requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    return is_string($requestedPath) && strpos($requestedPath, '/cl-test/salestest/') === 0;
}

function invtestRedirectToSignIn(): void
{
    $isSales = invtestIsSalesRequest();
    $_SESSION['invtest_after_login'] = $isSales
        ? '/cl-test/salestest/dashboard.php'
        : '/cl-test/invtest/dashboard.php';

    unset($_SESSION['invtest_user_id'], $_SESSION['invtest_user_name'], $_SESSION['invtest_user_role']);
    session_regenerate_id(true);
    header('Location: ' . ($isSales ? '/cl-test/salestest/slogin.php' : '/cl-test/invtest/invlogin.php'));
    exit;
}

function invtestRequireStaff(): void
{
    invtestRequireLogin();
    if (!in_array($_SESSION['invtest_user_role'], ['owner', 'admin'], true)) {
        if (invtestIsSalesRequest()) {
            // Sales is for owner and admin accounts; a Baker session is sent to the Sales sign-in.
            header('Location: /cl-test/salestest/slogin.php');
            exit;
        }
        http_response_code(403);
        exit('This action is available to owners and admins only.');
    }
}

function invtestRequireOwner(): void
{
    invtestRequireLogin();
    if ($_SESSION['invtest_user_role'] !== 'owner') {
        http_response_code(403);
        exit('This page is available to the owner only.');
    }
}

function invtestCanManageInventory(): bool
{
    return isset($_SESSION['invtest_user_role'])
        && in_array($_SESSION['invtest_user_role'], ['owner', 'admin'], true);
}

function invtestCsrfToken(): string
{
    if (empty($_SESSION['invtest_csrf_token'])) {
        $_SESSION['invtest_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['invtest_csrf_token'];
}

// The web address of a recipe photo (m22-recipe_master.rec-PhotoPath, a path from the project
// folder such as "assets/img/recipes/CLA-BBL-CHE.jpg"), or '' when there is none or the file is gone.
// Production pages use the recipe's photo too.
function invtestRecipePhotoUrl(?string $path): string
{
    require_once __DIR__ . '/../assets/photo.php';
    return clPhotoUrl($path);
}

// A name with the recipe's photo in front of it (a whisk when it has none), for production tables.
// $belowHtml (already escaped HTML, such as tags) is shown under the name.
function invtestRecipeThumbName(?string $photoPath, string $name, string $belowHtml = ''): string
{
    $url = invtestRecipePhotoUrl($photoPath);
    $thumb = $url !== ''
        ? '<img class="cl-thumb" src="' . invtestEscape($url) . '" alt="" loading="lazy">'
        : '<span class="cl-thumb" aria-hidden="true">' . (function_exists('clIcon') ? clIcon('whisk') : '') . '</span>';
    $text = $belowHtml === ''
        ? '<span>' . invtestEscape($name) . '</span>'
        : '<span class="cl-thumb-text"><span>' . invtestEscape($name) . '</span>' . $belowHtml . '</span>';
    return '<span class="cl-with-thumb">' . $thumb . $text . '</span>';
}

function invtestEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function invtestPostLoginLocation(): string
{
    $location = $_SESSION['invtest_after_login'] ?? '';
    unset($_SESSION['invtest_after_login']);

    return in_array($location, [
        '/cl-test/invtest/dashboard.php',
        '/cl-test/salestest/dashboard.php',
    ], true) ? $location : '/cl-test/invtest/dashboard.php';
}
