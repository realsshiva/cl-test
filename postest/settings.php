<?php
require_once __DIR__ . '/pos_auth.php';
posRequireLogin();
if (posIsManager()) {
	http_response_code(403);
	exit('Settings are unavailable to Retail Managers.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings · CakeLab POS</title>
    <?php require_once __DIR__ . '/../assets/staff.php'; clStaffHead('pos'); ?>
    <style>
        .settings-cards { max-width: 760px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
        a.settings-card { display: flex; align-items: flex-start; gap: 16px; padding: 22px; }
        a.settings-card:hover { transform: translateY(-2px); }
        .settings-card-icon {
            display: grid;
            place-items: center;
            flex: 0 0 44px;
            width: 44px;
            height: 44px;
            border-radius: var(--cl-radius);
            background: var(--cl-accent-soft);
            color: var(--cl-accent);
        }
        .settings-card-icon .cl-icon { width: 22px; height: 22px; }
        .settings-card h2 { margin: 0 0 4px; }
        .settings-card p { margin: 0; color: var(--cl-muted); }
        .settings-card-arrow { margin-left: auto; align-self: center; color: var(--cl-faint); }
    </style>
</head>
<body>
    <?php include __DIR__ . '/pos_nav.php'; ?>
    <main class="cl-main">
        <header class="cl-page-header">
            <div>
                <p class="cl-eyebrow">Point of Sale</p>
                <h1 class="cl-title">Settings</h1>
                <p class="cl-subtitle"><?= posIsOwner() ? 'Products and accounts used at the counter.' : 'Products used at the counter.' ?></p>
            </div>
        </header>
        <div class="settings-cards cl-grid">
            <a class="settings-card cl-card" href="/cl-test/postest/pcat.php">
                <span class="settings-card-icon"><?= clIcon('box') ?></span>
                <div>
                    <h2>Products</h2>
                    <p>Manage product categories.</p>
                </div>
                <?= clIcon('arrow-right', 'cl-icon settings-card-arrow') ?>
            </a>
            <?php if (posIsOwner()): ?>
                <a class="settings-card cl-card" href="/cl-test/postest/paccmgmt.php">
                    <span class="settings-card-icon"><?= clIcon('users') ?></span>
                    <div>
                        <h2>Accounts</h2>
                        <p>Manage retail cashier and manager accounts.</p>
                    </div>
                    <?= clIcon('arrow-right', 'cl-icon settings-card-arrow') ?>
                </a>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>