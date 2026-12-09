<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../assets/staff.php';
invtestRequireLogin();

// Entries of the account menu at the foot of the Inventory and Sales sidebars.
if (!function_exists('invtestAccountMenuItems')) {
    function invtestAccountMenuItems(): string
    {
        $userRole = $_SESSION['invtest_user_role'] ?? '';
        $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $isSalesSystem = is_string($requestPath) && strpos($requestPath, '/cl-test/salestest/') === 0;

        ob_start();
        if (in_array($userRole, ['owner', 'admin'], true)): ?>
            <a class="cl-menu-item" href="/cl-test/invtest/myacc.php"><?= clIcon('user') ?>Manage your account</a>
            <?php if ($isSalesSystem): ?>
                <a class="cl-menu-item" href="/cl-test/invtest/dashboard.php"><?= clIcon('switch') ?>Inventory System</a>
            <?php else: ?>
                <a class="cl-menu-item" href="/cl-test/salestest/dashboard.php"><?= clIcon('switch') ?>Sales System</a>
            <?php endif; ?>
            <div class="cl-menu-divider" role="presentation"></div>
        <?php endif; ?>
        <form method="post" action="/cl-test/invtest/logout.php">
            <input type="hidden" name="csrf_token" value="<?= invtestEscape(invtestCsrfToken()) ?>">
            <?php if ($isSalesSystem): ?><input type="hidden" name="from" value="sales"><?php endif; ?>
            <button class="cl-menu-item" type="submit"><?= clIcon('logout') ?>Log out</button>
        </form>
        <?php
        return (string) ob_get_clean();
    }
}
