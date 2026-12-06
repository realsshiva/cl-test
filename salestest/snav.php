<?php
// Sales sidebar. Drawn by /cl-test/invtest/app_sidebar.php (shared with the Inventory and POS sidebars).
// Pages must load Bootstrap 5, Bootstrap Icons and /cl-test/invtest/nav.css in <head>,
// the Bootstrap bundle JS before </body>, and wrap their content in <main class="app-main">.
require_once __DIR__ . '/../invtest/app_sidebar.php';

// [label, href, icon, pages that should highlight this link]
// tretail.php is the PoS-Retail list shown inside Transaction History's frame.
appSidebarRender([
    'system' => 'sales',
    'id' => 'salesSidebar',
    'title' => 'Bakery Sales',
    'product' => 'Sales',
    'icon' => 'bi-graph-up-arrow',
    'home' => '/cl-test/salestest/dashboard.php',
    'base' => '/cl-test/salestest/',
    'label' => 'Sales navigation',
    'footer' => 'CakeLab Sales',
    'current' => basename($_SERVER['PHP_SELF'] ?? ''),
    'sections' => [
        '' => ['links' => [
            ['Dashboard', 'dashboard.php', 'svg:dashboard', ['dashboard.php']],
        ]],
        'Reports' => ['icon' => 'svg:records', 'links' => [
            ['Sales Report', 'sreport.php', 'bi-bar-chart-line', ['sreport.php']],
            ['Transaction History', 'thistory.php', 'bi-receipt', ['thistory.php', 'tretail.php', 'tkiosk.php', 'tb2b.php']],
        ]],
    ],
]);
