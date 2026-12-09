<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/account_menu.php';
require_once __DIR__ . '/../assets/staff.php';
invtestRequireLogin();

// Sidebar for the Inventory pages, drawn by clSidebar() (assets/staff.php).
// Pages reached from a menu entry (item list, recipe detail, queue, log) count as that entry.
$invtestNavPage = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$invtestNavOwners = [
    'category.php' => 'category.php', 'item.php' => 'category.php', 'master.php' => 'category.php',
    'finishg.php' => 'finishg.php',
    'rcategory.php' => 'rcategory.php', 'ritem.php' => 'rcategory.php', 'rmaster.php' => 'rcategory.php',
    'prodform.php' => 'prodform.php', 'prodqueue.php' => 'prodform.php', 'prodlog.php' => 'prodform.php',
];
$invtestNavActive = $invtestNavOwners[$invtestNavPage] ?? $invtestNavPage;
$invtestNavItem = static fn(string $file, string $label): array => [
    'label' => $label,
    'href' => '/cl-test/invtest/' . $file,
    'active' => $file === $invtestNavActive,
];

$invtestNavItems = [
    $invtestNavItem('dashboard.php', 'Dashboard') + ['icon' => 'dashboard'],
    ['label' => 'Inventory', 'icon' => 'box', 'children' => [
        $invtestNavItem('category.php', 'Raw Ingredients'),
        $invtestNavItem('finishg.php', 'Finished Goods'),
    ]],
    ['label' => 'Operations', 'icon' => 'whisk', 'children' => [
        $invtestNavItem('rcategory.php', 'Recipes'),
        $invtestNavItem('prodform.php', 'Production'),
    ]],
    ['label' => 'Records', 'icon' => 'clipboard', 'children' => [
        $invtestNavItem('dispatchlog.php', 'Dispatch Log'),
        $invtestNavItem('waste.php', 'Waste Log'),
        $invtestNavItem('history.php', 'History'),
    ]],
];
if ($_SESSION['invtest_user_role'] === 'owner') {
    $invtestNavItems[] = $invtestNavItem('accmgmt.php', 'Account Management') + ['icon' => 'users'];
}

clSidebar([
    'system' => 'inventory',
    'label' => 'Inventory navigation',
    'home' => '/cl-test/invtest/dashboard.php',
    'items' => $invtestNavItems,
    'user' => ['name' => $_SESSION['invtest_user_name'] ?? '', 'role' => $_SESSION['invtest_user_role'] ?? ''],
    'menu' => invtestAccountMenuItems(),
]);
