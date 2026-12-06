<?php
// POS sidebar. Drawn by /cl-test/invtest/app_sidebar.php (shared with the Inventory and Sales sidebars).
// Pages must load Bootstrap 5, Bootstrap Icons and /cl-test/invtest/nav.css in <head>,
// the Bootstrap bundle JS before </body>, and wrap their content in <main class="app-main">.
// Variables are prefixed with $posNav so they never clash with the including page.
require_once __DIR__ . '/../invtest/app_sidebar.php';

$posNavCurrentPage = basename($_SERVER['PHP_SELF'] ?? '');
$posNavInventoryView = ($_GET['view'] ?? '') === 'inventory';

// Product pages belong to Inventory when opened in inventory view, otherwise to Settings.
$posNavProductPages = ['pcat.php', 'pmaster.php'];

// [label, href, icon, pages that should highlight this link]
// Hrefs starting with "/" are used as-is; others are relative to /cl-test/postest/.
appSidebarRender([
    'system' => 'pos',
    'id' => 'posSidebar',
    'title' => 'Bakery POS',
    'product' => 'POS · Retail',
    'icon' => 'bi-shop',
    'home' => '/cl-test/postest/counter.php',
    'base' => '/cl-test/postest/',
    'label' => 'POS navigation',
    'footer' => 'CakeLab Point of Sale',
    'current' => $posNavCurrentPage,
    'sections' => [
        'Sales' => ['icon' => 'bi-cart3', 'links' => [
            ['Counter', 'counter.php', 'bi-calculator', ['counter.php']],
            ['Kiosk Counter', '/cl-test/kiosktest/posk/kcounter.php', 'bi-ticket-perforated', []],
        ]],
        'Stock' => ['icon' => 'svg:inventory', 'links' => [
            ['Supply', 'supply.php', 'bi-truck', ['supply.php', 'incoming.php']],
            ['Inventory', 'inventory.php', 'bi-box-seam', array_merge(['inventory.php', 'pinfo.php'], $posNavInventoryView ? $posNavProductPages : [])],
            ['Records', 'records.php', 'bi-journal-text', ['records.php', 'transaction.php', 'dprecords.php', 'pos_waste.php', 'voidrecord.php']],
        ]],
        'Manage' => ['icon' => 'bi-sliders', 'links' => [
            ['Settings', 'settings.php', 'bi-gear', array_merge(['settings.php'], $posNavInventoryView ? [] : $posNavProductPages)],
            ['Account', 'pos_account.php', 'bi-person-circle', ['pos_account.php']],
        ]],
    ],
]);
