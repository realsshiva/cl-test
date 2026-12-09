<?php
// staff.php - shared building blocks for the CakeLab staff systems (Inventory, POS, Sales, Kiosk counter).
//
//   clStaffHead()          <head> tags: favicons, brand fonts, staff.css and the system's accent.
//   clIcon('name')         a small inline line icon (inherits the text color).
//   clSidebar([...])       the header and sidebar every staff system draws.
//   clCrumbs([...])        breadcrumb trail for drill-down pages (replaces the eyebrow).
//   clLoginLogo() ...      sign-in screens: clLoginLogo, clLoginSwitch, clLoginFooter, clLoginFormScript.
//
// The look itself lives in /cl-test/assets/css/staff.css. Its header comment lists the
// components and the conventions a page should follow.
//
// The system (and so the accent color) is read from the page's folder, so pages shown inside
// another page's frame (POS records, Sales transactions) match their parent.

if (!function_exists('clStaffHead')) {

    function clStaffSystems(): array
    {
        // [label, accent, darker shade, soft tint, logo for login screens, header logo, entry page, one-line description]
        return [
            'inventory' => ['Inventory', '#2563eb', '#1d4ed8', '#eaf1fe', 'cakelab-inventory/clInventoryMid.svg', 'cakelab-inventory/clInventory.svg', '/cl-test/invtest/dashboard.php', 'Ingredients, production and dispatch'],
            'pos' => ['Point of Sale', '#0f766e', '#115e59', '#e6f4f2', 'cakelab-retail/clRetailMid.svg', 'cakelab-retail/clRetail.svg', '/cl-test/postest/plogin.php', 'Counter, shift and branch records'],
            'sales' => ['Sales', '#7c3aed', '#6d28d9', '#f1eafe', 'cakelab-sales/clSalesMid.svg', 'cakelab-sales/clSales.svg', '/cl-test/salestest/dashboard.php', 'Revenue, reports and transactions'],
            'kiosk' => ['Kiosk', '#d92323', '#b51c1c', '#fdecea', 'cakelab-kiosk/clKioskMid.svg', 'cakelab-kiosk/clKiosk.svg', '/cl-test/kiosktest/custom/login.php', 'Kiosk orders, counter and cake stock'],
        ];
    }

    // Systems an account role may open; the header's system switcher lists only these.
    // Inventory and Sales sign in owner/admin accounts (baker is a shared Inventory mode,
    // kept out of Sales); POS signs in owner, Retail Manager and Retail Cashier accounts;
    // the Kiosk counter signs in owner and Bakeshop Cashier accounts.
    function clStaffSystemsForRole(string $role): array
    {
        $access = [
            'owner' => ['inventory', 'pos', 'sales', 'kiosk'],
            'admin' => ['inventory', 'sales'],
            'baker' => ['inventory'],
            'Retail Manager' => ['pos'],
            'Retail Cashier' => ['pos'],
            'Bakeshop Cashier' => ['kiosk'],
        ];

        return $access[$role] ?? [];
    }

    function clStaffSystem(): string
    {
        $self = str_replace('\\', '/', (string) ($_SERVER['PHP_SELF'] ?? ''));
        if (strpos($self, '/postest/') !== false) {
            return 'pos';
        }
        if (strpos($self, '/salestest/') !== false) {
            return 'sales';
        }
        if (strpos($self, '/kiosktest/') !== false) {
            return 'kiosk';
        }
        return 'inventory';
    }

    function clStaffAsset(string $file): string
    {
        $version = @filemtime(__DIR__ . '/' . $file) ?: 1;
        return '/cl-test/assets/' . $file . '?v=' . $version;
    }

    // Call inside <head>, in place of any other stylesheet link for the shell.
    // $system: 'inventory' | 'pos' | 'sales' | 'kiosk'; null reads it from the page's folder.
    function clStaffHead(?string $system = null): void
    {
        $systems = clStaffSystems();
        $system = isset($systems[$system ?? '']) ? $system : clStaffSystem();
        [, $accent, $accentDark, $accentSoft] = $systems[$system];
        $rgb = implode(', ', array_map('hexdec', str_split(ltrim($accent, '#'), 2)));
        // Each system's own surroundings: a dark header/sidebar and a lightly tinted page in the
        // system's hue (Inventory blueberry, POS mint, Sales plum). Cards stay white.
        $palette = [
            'inventory' => [
                '--cl-side-bg' => '#0f1d36', '--cl-side-text' => '#c5d0e4', '--cl-side-muted' => '#8796b2',
                '--cl-side-hover' => 'rgba(197, 214, 255, .08)', '--cl-side-border' => 'rgba(197, 214, 255, .11)',
                '--cl-canvas' => '#f2f5fa', '--cl-surface-2' => '#f7f9fc', '--cl-hover' => '#edf1f8',
                '--cl-track' => '#e5ebf4', '--cl-border' => '#e2e8f1', '--cl-border-strong' => '#d2dae6', '--cl-border-hover' => '#bcc8d9', '--cl-shadow-rgb' => '24, 40, 72',
            ],
            'pos' => [
                '--cl-side-bg' => '#0b2622', '--cl-side-active-bg' => '#c9ede3', '--cl-side-active-text' => '#06352f', '--cl-side-text' => '#c2d9d3', '--cl-side-muted' => '#82a69e',
                '--cl-side-hover' => 'rgba(190, 240, 226, .08)', '--cl-side-border' => 'rgba(190, 240, 226, .11)',
                '--cl-canvas' => '#f1f6f4', '--cl-surface-2' => '#f6faf8', '--cl-hover' => '#eaf2ef',
                '--cl-track' => '#e0ebe7', '--cl-border' => '#dee8e4', '--cl-border-strong' => '#ccdbd5', '--cl-border-hover' => '#b5c9c1', '--cl-shadow-rgb' => '16, 52, 44',
            ],
            'sales' => [
                '--cl-side-bg' => '#1c1333', '--cl-side-text' => '#d0c7e4', '--cl-side-muted' => '#978bb5',
                '--cl-side-hover' => 'rgba(222, 205, 255, .08)', '--cl-side-border' => 'rgba(222, 205, 255, .11)',
                '--cl-canvas' => '#f5f3fa', '--cl-surface-2' => '#f9f7fc', '--cl-hover' => '#efebf7',
                '--cl-track' => '#e7e2f1', '--cl-border' => '#e6e1ee', '--cl-border-strong' => '#d6cee4', '--cl-border-hover' => '#c1b6d6', '--cl-shadow-rgb' => '46, 30, 78',
            ],
            'kiosk' => [
                '--cl-side-bg' => '#2b1413', '--cl-side-active-bg' => '#fbd9d3', '--cl-side-active-text' => '#5c1310', '--cl-side-text' => '#e6d0cb', '--cl-side-muted' => '#b3928c',
                '--cl-side-hover' => 'rgba(255, 214, 205, .08)', '--cl-side-border' => 'rgba(255, 214, 205, .12)',
                '--cl-canvas' => '#faf5f3', '--cl-surface-2' => '#fcf9f7', '--cl-hover' => '#f6eeeb',
                '--cl-track' => '#f1e5e1', '--cl-border' => '#eee4e0', '--cl-border-strong' => '#e0d3cd', '--cl-border-hover' => '#cdbbb4', '--cl-shadow-rgb' => '74, 44, 30',
            ],
        ][$system];
        $paletteCss = '';
        foreach ($palette as $name => $value) {
            $paletteCss .= ' ' . $name . ': ' . $value . ';';
        }
        ?>
    <link rel="icon" type="image/png" sizes="32x32" href="/cl-test/assets/favicon/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/cl-test/assets/favicon/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/cl-test/assets/favicon/apple-touch-icon.png">
    <meta name="theme-color" content="<?= $palette['--cl-side-bg'] ?>">
    <link rel="stylesheet" href="<?= clStaffAsset('css/fonts.css') ?>">
    <link rel="stylesheet" href="<?= clStaffAsset('css/staff.css') ?>">
    <style>:root { --cl-accent: <?= $accent ?>; --cl-accent-rgb: <?= $rgb ?>; --cl-accent-dark: <?= $accentDark ?>; --cl-accent-soft: <?= $accentSoft ?>;<?= $paletteCss ?> }</style>
<?php
    }

    // For pages that show another page in an <iframe class="..." data-cl-autoheight>:
    // grows the frame to its content so the page scrolls as one.
    function clFrameAutoHeightScript(): void
    {
        ?>
<script>
    (function () {
        document.querySelectorAll('iframe[data-cl-autoheight]').forEach(function (frame) {
            function fit() {
                try {
                    var doc = frame.contentDocument;
                    if (!doc || !doc.body) { return; }
                    frame.style.height = Math.max(320, doc.documentElement.scrollHeight) + 'px';
                } catch (error) { /* another origin: keep the CSS height */ }
            }
            frame.addEventListener('load', function () {
                fit();
                try {
                    new ResizeObserver(fit).observe(frame.contentDocument.body);
                } catch (error) { /* no observer: the load-time height stays */ }
            });
        });
    }());
</script>
<?php
    }

    // Logo shown on the system's login screen.
    function clStaffLogo(?string $system = null): string
    {
        $systems = clStaffSystems();
        $system = isset($systems[$system ?? '']) ? $system : clStaffSystem();
        return '/cl-test/assets/logos/' . $systems[$system][4];
    }

    // Breadcrumb trail shown above a drill-down page's title, in place of the eyebrow.
    // $trail: [['Label', '/url'], ..., ['Current page']]; the last entry is not a link.
    function clCrumbs(array $trail): string
    {
        $e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $parts = [];
        $last = count($trail) - 1;
        foreach (array_values($trail) as $index => $crumb) {
            $label = $e($crumb[0] ?? '');
            $parts[] = ($index < $last && !empty($crumb[1]))
                ? '<a href="' . $e($crumb[1]) . '">' . $label . '</a>'
                : '<span' . ($index === $last ? ' aria-current="page"' : '') . '>' . $label . '</span>';
        }
        return '<nav class="cl-crumbs" aria-label="Breadcrumb">' . implode('', $parts) . '</nav>';
    }

    function clIcon(string $name, string $class = 'cl-icon'): string
    {
        static $paths = [
            'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
            'box' => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
            'whisk' => '<path d="M5 19l7.5-7.5"/><path d="M12.5 11.5c-2-4 .5-8.5 4.5-8.5s5 3.5 3 6.5-6 4-7.5 2z"/><path d="M14.5 9.5l3-3"/><path d="M3.5 20.5l2-2"/>',
            'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1"/><path d="M9 10h6M9 14h6M9 18h3"/>',
            'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 010 6.8"/><path d="M18 14.8c2 .7 3.2 2.4 3.5 5.2"/>',
            'store' => '<path d="M4 10v10h16V10"/><path d="M2.5 6.5L4.5 3h15l2 3.5c0 1.9-1.6 3.5-3.4 3.5S15 8.4 15 6.5c0 1.9-1.4 3.5-3 3.5s-3-1.6-3-3.5c0 1.9-1.4 3.5-3.1 3.5S2.5 8.4 2.5 6.5z"/><path d="M10 20v-5h4v5"/>',
            'truck' => '<path d="M2 6h11v10H2z"/><path d="M13 9h4.5L21 12.5V16h-8z"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="16.5" cy="17.5" r="1.8"/>',
            'receipt' => '<path d="M5 3h14v18l-2.5-1.5L14 21l-2-1.5L10 21l-2.5-1.5L5 21z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
            'chart' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-6"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'history' => '<path d="M3 12a9 9 0 103-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
            'switch' => '<path d="M16 3l4 4-4 4"/><path d="M20 7H4"/><path d="M8 21l-4-4 4-4"/><path d="M4 17h16"/>',
            'logout' => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6.5 8-6.5s7.2 2.5 8 6.5"/>',
            'chevron' => '<path d="M6 9l6 6 6-6"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
            'grid' => '<circle cx="5" cy="5" r="1.6" fill="currentColor"/><circle cx="12" cy="5" r="1.6" fill="currentColor"/><circle cx="19" cy="5" r="1.6" fill="currentColor"/><circle cx="5" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="19" cy="12" r="1.6" fill="currentColor"/><circle cx="5" cy="19" r="1.6" fill="currentColor"/><circle cx="12" cy="19" r="1.6" fill="currentColor"/><circle cx="19" cy="19" r="1.6" fill="currentColor"/>',
            'print' => '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/>',
            'arrow-left' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
            'chevron-right' => '<path d="M9 6l6 6-6 6"/>',
            'eye' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
            'eye-off' => '<path d="M10.6 5.1A10.8 10.8 0 0112 5c6.4 0 10 7 10 7a17.6 17.6 0 01-3.2 4.2"/><path d="M6.6 6.6C3.8 8.4 2 12 2 12s3.6 7 10 7c1.8 0 3.4-.5 4.8-1.3"/><path d="M9.9 9.9a3 3 0 004.2 4.2"/><path d="M3 3l18 18"/>',
            'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>',
            'chef' => '<path d="M7 14.5V20h10v-5.5"/><path d="M17 14.5a4 4 0 00.8-7.9 5 5 0 00-11.6 0A4 4 0 007 14.5z"/><path d="M7 17h10"/>',
            'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5"/><circle cx="12" cy="16.5" r=".6" fill="currentColor"/>',
            'cake' => '<path d="M4 20h16"/><path d="M5 20v-7a2 2 0 012-2h10a2 2 0 012 2v7"/><path d="M5 15.5c1.2 0 1.2 1 2.3 1s1.2-1 2.4-1 1.1 1 2.3 1 1.2-1 2.3-1 1.2 1 2.4 1 1.1-1 2.3-1"/><path d="M12 11V8"/><path d="M12 5.2c.9-1 .9-1.7 0-2.7-.9 1-.9 1.7 0 2.7z"/>',
            'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
            'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        ];
        $body = $paths[$name] ?? $paths['box'];
        return '<svg class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
    }

    // The system's logo (cropped to its artwork), shown at the top of the sign-in card.
    function clLoginLogo(string $system): string
    {
        $systems = clStaffSystems();
        $system = isset($systems[$system]) ? $system : clStaffSystem();
        $logoBox = ['inventory' => [156, 2772], 'pos' => [172, 2734], 'sales' => [656, 1756], 'kiosk' => [172, 2616]][$system];
        $label = htmlspecialchars('CakeLab ' . $systems[$system][0], ENT_QUOTES, 'UTF-8');
        return '<span class="cl-login-logo" style="--logo-x: ' . $logoBox[0] . '; --logo-w: ' . $logoBox[1] . ';">'
            . '<img src="/cl-test/assets/logos/' . htmlspecialchars($systems[$system][5], ENT_QUOTES, 'UTF-8') . '" alt="' . $label . '" width="240" height="240"></span>';
    }

    // Links from one sign-in screen to the other two, each with its system's color dot.
    function clLoginSwitch(string $current): string
    {
        $pages = [
            'inventory' => ['Inventory', '/cl-test/invtest/invlogin.php'],
            'pos' => ['Point of Sale', '/cl-test/postest/plogin.php'],
            'sales' => ['Sales', '/cl-test/salestest/slogin.php'],
            'kiosk' => ['Kiosk', '/cl-test/kiosktest/custom/login.php'],
        ];
        $colors = array_map(static fn(array $system): string => $system[1], clStaffSystems());
        $links = '';
        foreach ($pages as $key => [$label, $href]) {
            if ($key === $current) {
                continue;
            }
            $links .= '<a class="cl-login-system" href="' . $href . '" style="--dot: ' . $colors[$key] . ';">'
                . '<span class="cl-login-system-dot" aria-hidden="true"></span>' . $label . '</a>';
        }
        return '<nav class="cl-login-switch" aria-label="Other CakeLab systems"><span>Other systems</span>' . $links . '</nav>';
    }

    // Under the sign-in card: links to the other systems' sign-in pages and a copyright line.
    function clLoginFooter(string $current): string
    {
        return clLoginSwitch($current) . '<p class="cl-login-copy">&copy; ' . date('Y') . ' CakeLab</p>';
    }

    // Sign-in form helpers: show/hide password buttons, a Caps Lock warning, and a busy
    // state on submit so a slow sign-in is not clicked twice.
    function clLoginFormScript(): void
    {
        ?>
<script>
(function () {
    var hour = new Date().getHours();
    var greeting = hour < 12 ? 'Good morning' : (hour < 18 ? 'Good afternoon' : 'Good evening');
    document.querySelectorAll('[data-cl-greeting]').forEach(function (el) { el.textContent = greeting; });
    document.querySelectorAll('[data-cl-reveal]').forEach(function (button) {
        var input = document.getElementById(button.getAttribute('data-cl-reveal'));
        var show = button.querySelector('[data-icon="show"]');
        var hide = button.querySelector('[data-icon="hide"]');
        button.addEventListener('click', function () {
            var reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
            button.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
            show.hidden = reveal;
            hide.hidden = !reveal;
            input.focus();
        });
    });
    document.querySelectorAll('[data-cl-capslock]').forEach(function (hint) {
        var input = document.getElementById(hint.getAttribute('data-cl-capslock'));
        function check(event) {
            if (event.getModifierState) { hint.hidden = !event.getModifierState('CapsLock'); }
        }
        input.addEventListener('keydown', check);
        input.addEventListener('keyup', check);
        input.addEventListener('blur', function () { hint.hidden = true; });
    });
    document.querySelectorAll('form[data-cl-busy]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var button = form.querySelector('[type="submit"]');
            if (!button) { return; }
            window.setTimeout(function () {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                var label = button.querySelector('[data-busy-label]');
                if (label) { label.textContent = label.getAttribute('data-busy-label'); }
            }, 0);
        });
    });
})();
</script>
        <?php
    }

    // Draws the shell of a staff page: the top header and the left sidebar.
    //   Header (Facebook-style): system logo on the left, one icon tab per main section in the
    //   middle (the active one underlined), a system switcher and the account menu on the right.
    //   Sidebar: the full labeled menu, with sub-pages.
    //
    //   system  'inventory' | 'pos' | 'sales' | 'kiosk'
    //   label   accessible name of the menu, e.g. 'Inventory navigation'
    //   home    URL of the logo link
    //   items   list of ['label', 'href', 'icon', 'active'] or
    //                   ['label', 'icon', 'children' => [['label', 'href', 'active'], ...]]
    //   user    ['name' => ..., 'role' => ...]
    //   menu    HTML for the account menu entries (already escaped by the caller);
    //           use class "cl-menu-item" on each <a> / <button>.
    //   systems which systems the switcher lists (default: all three)
    function clSidebar(array $options): void
    {
        $e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $systems = clStaffSystems();
        $system = isset($systems[$options['system'] ?? '']) ? $options['system'] : clStaffSystem();
        $items = $options['items'] ?? [];
        $userName = trim((string) ($options['user']['name'] ?? ''));
        $userRole = ucfirst((string) ($options['user']['role'] ?? ''));
        $initials = '';
        foreach (preg_split('/\s+/', $userName) ?: [] as $part) {
            if ($part !== '' && strlen($initials) < 2) {
                $initials .= strtoupper(substr($part, 0, 1));
            }
        }
        $initials = $initials !== '' ? $initials : '?';
        // Where the artwork sits inside each square header logo (x and width, in its 3072-unit
        // viewBox; all three share the band y 1182-1806), so the logo can be cropped flush left.
        $logoBox = ['inventory' => [156, 2772], 'pos' => [172, 2734], 'sales' => [656, 1756], 'kiosk' => [172, 2616]][$system];
        $switcherSystems = $options['systems'] ?? clStaffSystemsForRole((string) ($options['user']['role'] ?? ''));
        if (!in_array($system, $switcherSystems, true)) {
            array_unshift($switcherSystems, $system);
        }
        ?>
<header class="cl-topbar" data-system="<?= $e($system) ?>">
    <a class="cl-topbar-brand" href="<?= $e($options['home'] ?? '#') ?>" aria-label="CakeLab <?= $e($systems[$system][0]) ?> home" style="--logo-x: <?= $logoBox[0] ?>; --logo-w: <?= $logoBox[1] ?>;">
        <img class="cl-topbar-logo" src="/cl-test/assets/logos/<?= $e($systems[$system][5]) ?>" alt="" width="184" height="184">
    </a>
    <div class="cl-clock" role="timer" aria-live="off" aria-label="Current date and time">
        <?= clIcon('clock') ?>
        <span class="cl-clock-text">
            <span class="cl-clock-date" data-cl-clock="long"></span><span class="cl-clock-date cl-clock-date-short" data-cl-clock="short"></span>
            <span class="cl-clock-time" data-cl-clock="time"></span>
        </span>
    </div>
    <script>
    (function () {
        // Live date and time from the device's own clock, e.g. "Wednesday, December 9 · 1:08:22 PM".
        var clock = document.currentScript.previousElementSibling;
        var parts = {};
        clock.querySelectorAll('[data-cl-clock]').forEach(function (el) { parts[el.getAttribute('data-cl-clock')] = el; });
        var long = new Intl.DateTimeFormat('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
        var short = new Intl.DateTimeFormat('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
        var time = new Intl.DateTimeFormat('en-US', { hour: 'numeric', minute: '2-digit', second: '2-digit' });
        function tick() {
            var now = new Date();
            parts.long.textContent = long.format(now);
            parts.short.textContent = short.format(now);
            parts.time.textContent = time.format(now);
            window.setTimeout(tick, 1000 - now.getMilliseconds() + 5);
        }
        tick();
    })();
    </script>
    <div class="cl-topbar-actions">
        <details class="cl-popover cl-switcher">
            <summary class="cl-round-btn" data-tip="Systems" aria-label="Switch system"><?= clIcon('grid') ?></summary>
            <div class="cl-popover-panel">
                <p class="cl-popover-title">CakeLab systems</p>
                <?php foreach ($switcherSystems as $key): ?>
                    <?php if (!isset($systems[$key])) { continue; } ?>
                    <a class="cl-system-link" href="<?= $e($systems[$key][6]) ?>" data-system="<?= $e($key) ?>"<?= $key === $system ? ' aria-current="true"' : '' ?>>
                        <span class="cl-system-dot" aria-hidden="true"><?= clIcon(['inventory' => 'box', 'pos' => 'store', 'sales' => 'chart', 'kiosk' => 'cake'][$key]) ?></span>
                        <span><strong><?= $e($systems[$key][0]) ?></strong><small><?= $e($systems[$key][7]) ?></small></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </details>
        <details class="cl-popover cl-account">
            <summary class="cl-avatar-btn" aria-label="Account: <?= $e($userName) ?>">
                <span class="cl-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="cl-avatar-badge" aria-hidden="true"><?= clIcon('chevron') ?></span>
            </summary>
            <div class="cl-popover-panel cl-account-menu">
                <div class="cl-account-card">
                    <span class="cl-avatar cl-avatar-lg" aria-hidden="true"><?= $e($initials) ?></span>
                    <span class="cl-account-text">
                        <span class="cl-account-name" data-account-name><?= $e($userName !== '' ? $userName : 'Signed in') ?></span>
                        <span class="cl-account-role"><?= $e($userRole) ?> · <?= $e($systems[$system][0]) ?></span>
                    </span>
                </div>
                <div class="cl-menu-divider" role="presentation"></div>
                <?= $options['menu'] ?? '' ?>
            </div>
        </details>
    </div>
</header>
<aside class="cl-sidebar" data-system="<?= $e($system) ?>">
    <p class="cl-sidebar-heading"><?= $e($systems[$system][0]) ?></p>
    <nav class="cl-nav" aria-label="<?= $e($options['label'] ?? 'Main navigation') ?>">
        <ul>
            <?php foreach ($items as $item): ?>
                <?php if (!empty($item['children'])): ?>
                    <?php $groupOpen = (bool) array_filter($item['children'], static fn($child) => !empty($child['active'])); ?>
                    <li>
                        <details class="cl-nav-group"<?= $groupOpen ? ' open' : '' ?>>
                            <summary class="cl-nav-link<?= $groupOpen ? ' is-within' : '' ?>">
                                <?= clIcon($item['icon'] ?? 'box') ?>
                                <span><?= $e($item['label']) ?></span>
                                <?= clIcon('chevron', 'cl-icon cl-nav-chevron') ?>
                            </summary>
                            <ul class="cl-subnav">
                                <?php foreach ($item['children'] as $child): ?>
                                    <li><a class="cl-subnav-link" href="<?= $e($child['href']) ?>"<?= !empty($child['active']) ? ' aria-current="page"' : '' ?>><?= $e($child['label']) ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    </li>
                <?php else: ?>
                    <li>
                        <a class="cl-nav-link" href="<?= $e($item['href']) ?>"<?= !empty($item['active']) ? ' aria-current="page"' : '' ?>>
                            <?= clIcon($item['icon'] ?? 'box') ?>
                            <span><?= $e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </nav>
    <p class="cl-sidebar-foot">CakeLab <?= $e($systems[$system][0]) ?></p>
</aside>
<script>
    // Only one header menu open at a time; a click elsewhere or Esc closes it.
    (function () {
        var menus = document.querySelectorAll('.cl-topbar .cl-popover');
        menus.forEach(function (menu) {
            menu.addEventListener('toggle', function () {
                if (menu.open) { menus.forEach(function (other) { if (other !== menu) { other.open = false; } }); }
            });
        });
        document.addEventListener('click', function (event) {
            menus.forEach(function (menu) { if (menu.open && !menu.contains(event.target)) { menu.open = false; } });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { menus.forEach(function (menu) { menu.open = false; }); }
        });
    }());
</script>
<?php
    }
}
