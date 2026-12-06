<?php
// Shared sidebar for the three staff systems (Inventory, Point of Sale, Sales).
// invtest/nav.php, postest/pos_nav.php and salestest/snav.php each describe their own links and
// call appSidebarRender(); this file draws them all the same way:
//   - a brand block in the system's own color,
//   - top-level links (Dashboard / Counter),
//   - collapsible groups whose pages are indented sub-buttons on a guide line
//     (the group holding the current page is always open; other groups remember open/closed),
//   - a "Switch System" panel listing every system in order, including the CakeLab Kiosk.
// Pages must load Bootstrap 5, Bootstrap Icons and /cl-test/invtest/nav.css in <head>,
// the Bootstrap bundle JS before </body>, and wrap their content in <main class="app-main">.

if (!function_exists('appSidebarRender')) {

    // Every system, in the order shown in the "Switch System" panel.
    function appSidebarSystems(): array
    {
        return [
            'inventory' => ['Bakery Inventory', '/cl-test/invtest/dashboard.php', 'bi-cup-hot', 'Stock, recipes & production', false],
            'pos' => ['Point of Sale', '/cl-test/postest/counter.php', 'bi-shop', 'Counter, stock & records', false],
            'sales' => ['Sales', '/cl-test/salestest/dashboard.php', 'bi-graph-up-arrow', 'Reports & transactions', false],
            // The kiosk is the customer screen, so it opens in its own tab and staff keep their place here.
            'kiosk' => ['CakeLab Kiosk', '/cl-test/kiosktest/landing.php', 'bi-shop-window', 'Customer self-ordering', true],
        ];
    }

    function appSidebarEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    // An icon: 'bi-...' draws a Bootstrap Icon; 'svg:name' draws the CakeLab icon
    // /cl-test/assets/icons/navigation/name.svg in the current text color (as a CSS mask).
    function appSidebarIcon(string $icon, string $extraClass = ''): string
    {
        $class = $extraClass !== '' ? ' ' . $extraClass : '';
        if (strncmp($icon, 'svg:', 4) === 0) {
            $file = preg_replace('/[^a-zA-Z0-9_-]/', '', substr($icon, 4));
            return '<span class="app-svg-icon' . $class . '" style="--app-icon: url(/cl-test/assets/icons/navigation/' . $file . '.svg)" aria-hidden="true"></span>';
        }
        return '<i class="bi ' . appSidebarEscape($icon) . $class . '" aria-hidden="true"></i>';
    }

    // $config:
    //   system      'inventory' | 'pos' | 'sales'  (sets the color and the "You're here" mark)
    //   id          id of the sidebar element (the mobile menu button opens it)
    //   title       brand name, e.g. 'Bakery Inventory'
    //   icon        system icon, e.g. 'bi-cup-hot' (footer; the brand itself shows the CakeLab logomark)
    //   product     product line under the CakeLab name, e.g. 'Inventory' (defaults to the title)
    //   home        brand link
    //   base        prefix for relative hrefs, e.g. '/cl-test/invtest/'
    //   label       aria-label of the <nav>
    //   footer      footer text
    //   current     current page file name (basename of PHP_SELF)
    //   sections    [group label => ['icon' => 'bi-...' or 'svg:name', 'links' => [[label, href, icon, highlight pages], ...]]]
    //               A group label of '' holds top-level links (no group header).
    function appSidebarRender(array $config): void
    {
        $system = (string) $config['system'];
        $id = (string) $config['id'];
        $current = (string) $config['current'];
        $base = (string) $config['base'];
        $href = static fn(string $link): string => $link !== '' && $link[0] === '/' ? $link : $base . $link;
        $brand = static function (string $extraClass, string $labelId = '') use ($config): void {
            ?>
            <a class="app-brand <?php echo $extraClass; ?>"<?php echo $labelId !== '' ? ' id="' . appSidebarEscape($labelId) . '"' : ''; ?> href="<?php echo appSidebarEscape((string) $config['home']); ?>">
                <span class="app-brand-mark"><img src="/cl-test/assets/favicon/android-chrome-192x192.png" alt="" width="40" height="40"></span>
                <span class="app-brand-text">
                    <span class="app-brand-name">CakeLab</span>
                    <span class="app-brand-sub"><?php echo appSidebarEscape((string) ($config['product'] ?? $config['title'])); ?></span>
                </span>
                <span class="visually-hidden"> &ndash; <?php echo appSidebarEscape((string) $config['title']); ?></span>
            </a>
            <?php
        };
        // The sidebar's styles, versioned by file time so browsers never keep an old copy.
        $cssVersion = (string) (@filemtime(__DIR__ . '/app_sidebar.css') ?: '1');
        ?>
<link rel="stylesheet" href="/cl-test/invtest/app_sidebar.css?v=<?php echo appSidebarEscape($cssVersion); ?>">
<!-- Top bar: only visible below the lg breakpoint -->
<header class="app-topbar app-theme-<?php echo appSidebarEscape($system); ?> navbar navbar-dark d-lg-none sticky-top px-3">
    <?php $brand(''); ?>
    <button class="btn btn-outline-light btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#<?php echo appSidebarEscape($id); ?>" aria-controls="<?php echo appSidebarEscape($id); ?>" aria-label="Open menu">
        <i class="bi bi-list fs-5"></i>
    </button>
</header>

<aside class="app-sidebar app-theme-<?php echo appSidebarEscape($system); ?> offcanvas-lg offcanvas-start" tabindex="-1" id="<?php echo appSidebarEscape($id); ?>" aria-labelledby="<?php echo appSidebarEscape($id); ?>Label">
    <div class="offcanvas-header">
        <?php $brand('', $id . 'Label'); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#<?php echo appSidebarEscape($id); ?>" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body">
        <?php $brand('app-brand-lg d-none d-lg-flex'); ?>

        <nav class="app-nav" aria-label="<?php echo appSidebarEscape((string) $config['label']); ?>">
            <?php foreach ($config['sections'] as $groupLabel => $group): ?>
                <?php
                $links = $group['links'];
                $groupHasActive = false;
                foreach ($links as $link) {
                    $groupHasActive = $groupHasActive || in_array($current, $link[3], true);
                }
                ?>
                <?php if ($groupLabel === ''): ?>
                    <ul class="app-nav-top">
                        <?php foreach ($links as [$label, $link, $icon, $pages]): ?>
                            <?php $active = in_array($current, $pages, true); ?>
                            <li>
                                <a class="app-nav-link<?php echo $active ? ' active' : ''; ?>" href="<?php echo appSidebarEscape($href($link)); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
                                    <?php echo appSidebarIcon($icon); ?>
                                    <span><?php echo appSidebarEscape($label); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <?php $groupKey = $system . ':' . preg_replace('/[^a-z0-9]+/', '-', strtolower($groupLabel)); ?>
                    <details class="app-nav-group<?php echo $groupHasActive ? ' has-active' : ''; ?>" data-nav-group="<?php echo appSidebarEscape($groupKey); ?>" open>
                        <summary class="app-nav-group-toggle">
                            <?php echo appSidebarIcon((string) ($group['icon'] ?? 'bi-folder2')); ?>
                            <span class="app-nav-group-label"><?php echo appSidebarEscape($groupLabel); ?></span>
                            <i class="bi bi-chevron-down app-nav-chevron" aria-hidden="true"></i>
                        </summary>
                        <ul class="app-subnav">
                            <?php foreach ($links as [$label, $link, $icon, $pages]): ?>
                                <?php $active = in_array($current, $pages, true); ?>
                                <li>
                                    <a class="app-subnav-link<?php echo $active ? ' active' : ''; ?>" href="<?php echo appSidebarEscape($href($link)); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
                                        <?php echo appSidebarIcon($icon); ?>
                                        <span><?php echo appSidebarEscape($label); ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <!-- Switch System: every system in order, the current one marked. -->
        <details class="app-switcher" data-nav-group="switch-system" open>
            <summary class="app-nav-group-toggle">
                <i class="bi bi-grid-3x3-gap"></i>
                <span class="app-nav-group-label">Switch System</span>
                <i class="bi bi-chevron-down app-nav-chevron" aria-hidden="true"></i>
            </summary>
            <ul class="app-switcher-list">
                <?php foreach (appSidebarSystems() as $key => [$name, $link, $icon, $blurb, $newTab]): ?>
                    <?php $here = $key === $system; ?>
                    <li>
                        <a class="app-switch app-switch-<?php echo appSidebarEscape($key); ?><?php echo $here ? ' is-current' : ''; ?>"
                           href="<?php echo appSidebarEscape($link); ?>"<?php echo $newTab ? ' target="_blank" rel="noopener"' : ''; ?><?php echo $here ? ' aria-current="true"' : ''; ?>>
                            <span class="app-switch-icon"><i class="bi <?php echo appSidebarEscape($icon); ?>"></i></span>
                            <span class="app-switch-text">
                                <span class="app-switch-name"><?php echo appSidebarEscape($name); ?></span>
                                <span class="app-switch-blurb"><?php echo $here ? "You're here" : appSidebarEscape($blurb); ?></span>
                            </span>
                            <?php if ($here): ?>
                                <i class="bi bi-check-circle-fill app-switch-here" title="You're here" aria-hidden="true"></i><span class="visually-hidden"> (you're here)</span>
                            <?php elseif ($newTab): ?>
                                <i class="bi bi-box-arrow-up-right app-switch-go" aria-hidden="true"></i><span class="visually-hidden"> (opens in a new tab)</span>
                            <?php else: ?>
                                <i class="bi bi-chevron-right app-switch-go" aria-hidden="true"></i>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>

        <div class="app-sidebar-footer">
            <?php echo appSidebarIcon((string) $config['icon'], 'me-1'); ?> <?php echo appSidebarEscape((string) $config['footer']); ?>
        </div>
    </div>
</aside>
<script>
// Remember which sidebar groups are open. A group holding the current page always stays open.
(() => {
    let store = null;
    try { store = window.localStorage; } catch (error) { store = null; }
    document.querySelectorAll('#<?php echo appSidebarEscape($id); ?> details[data-nav-group]').forEach((group) => {
        const key = 'appNav:' + group.dataset.navGroup;
        if (store && !group.classList.contains('has-active') && store.getItem(key) === 'closed') {
            group.open = false;
        }
        group.addEventListener('toggle', () => {
            if (store) store.setItem(key, group.open ? 'open' : 'closed');
        });
    });
})();
</script>
        <?php
    }
}
