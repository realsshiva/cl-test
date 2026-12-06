<?php
// Inventory sidebar. Drawn by app_sidebar.php (shared with the POS and Sales sidebars).
// Pages using it must load Bootstrap 5, Bootstrap Icons and nav.css in <head>,
// the Bootstrap bundle JS before </body>, and wrap their content in <main class="app-main">.
require_once __DIR__ . '/app_sidebar.php';

// [label, href, icon, pages that should highlight this link]
// Hrefs starting with "/" are used as-is; others are relative to /cl-test/invtest/.
appSidebarRender([
    'system' => 'inventory',
    'id' => 'appSidebar',
    'title' => 'Bakery Inventory',
    'product' => 'Inventory',
    'icon' => 'bi-cup-hot',
    'home' => '/cl-test/invtest/dashboard.php',
    'base' => '/cl-test/invtest/',
    'label' => 'Main navigation',
    'footer' => 'CakeLab Inventory Manager',
    'current' => basename($_SERVER['PHP_SELF'] ?? ''),
    'sections' => [
        '' => ['links' => [
            ['Dashboard', 'dashboard.php', 'svg:dashboard', ['dashboard.php']],
        ]],
        'Inventory' => ['icon' => 'svg:inventory', 'links' => [
            ['Raw Ingredients', 'category.php', 'bi-basket', ['category.php', 'item.php', 'master.php']],
            ['Finished Goods', 'finishg.php', 'bi-box-seam', ['finishg.php']],
            ['Dispatch Log', 'dispatchlog.php', 'bi-truck', ['dispatchlog.php']],
        ]],
        'Recipes & Production' => ['icon' => 'svg:operations', 'links' => [
            ['Recipe Categories', 'rcategory.php', 'bi-journal-richtext', ['rcategory.php', 'ritem.php', 'rmaster.php']],
            ['Cake Builder', 'cakebuilder.php', 'bi-cake2', ['cakebuilder.php']],
            ['Production Form', 'prodform.php', 'bi-clipboard-check', ['prodform.php', 'prodqueue.php', 'prodlog.php']],
        ]],
        'Records' => ['icon' => 'svg:records', 'links' => [
            ['Stock History', 'history.php', 'bi-clock-history', ['history.php']],
            ['Waste Log', 'waste.php', 'bi-trash3', ['waste.php']],
        ]],
    ],
]);
