<?php
// Shared <head> tags for every CakeLab page: favicons, the brand fonts and (for the staff systems)
// the CakeLab theme with the system's accent color.
//
// Staff pages (Inventory, POS, Sales) call it in <head>, right AFTER Bootstrap and nav.css:
//     require_once __DIR__ . '/../assets/brand_head.php'; clBrandHead();
// Kiosk pages only take the favicons and fonts (kiosk.css draws everything else):
//     require_once __DIR__ . '/../assets/brand_head.php'; clBrandHead('kiosk');
//
// The system is read from the page's folder (invtest / postest / salestest / kiosktest), so pages
// opened inside another page's frame (POS records, Sales transactions) get the same accent color.
// Every file is versioned by its modified time, so browsers never keep an old copy.

if (!function_exists('clBrandHead')) {

    // Accent colors per system: [accent, darker hover shade, second gradient color].
    // Each accent keeps white button text at 4.5:1 contrast or better.
    // app_sidebar.css repeats them for the "Switch System" tiles.
    function clBrandSystems(): array
    {
        return [
            'inventory' => ['#2563eb', '#1d4ed8', '#4f46e5'],
            'pos' => ['#0f766e', '#115e59', '#0d9488'],
            'sales' => ['#7c3aed', '#6d28d9', '#c026d3'],
            'kiosk' => ['#e5322d', '#c81e1e', '#ff914d'],
        ];
    }

    function clBrandSystem(): string
    {
        $self = str_replace('\\', '/', (string) ($_SERVER['PHP_SELF'] ?? ''));
        foreach (['/postest/' => 'pos', '/salestest/' => 'sales', '/kiosktest/' => 'kiosk'] as $folder => $system) {
            if (strpos($self, $folder) !== false) {
                return $system;
            }
        }
        return 'inventory';
    }

    // $mode:   'staff' (theme + fonts + favicons) or 'kiosk' (fonts + favicons only).
    // $system: the accent to use, when the page's folder is not the right answer
    //          (the Cake Builder lives in invtest/ but takes the kiosk colors in kiosk mode).
    function clBrandHead(string $mode = 'staff', ?string $system = null): void
    {
        $base = '/cl-test/assets/';
        $version = static fn(string $file): string => (string) (@filemtime(__DIR__ . '/' . $file) ?: '1');
        $system = isset(clBrandSystems()[$system ?? '']) ? $system : clBrandSystem();
        [$accent, $accentDark, $accent2] = clBrandSystems()[$system];
        $rgb = implode(', ', array_map('hexdec', str_split(ltrim($accent, '#'), 2)));
        ?>
<link rel="icon" type="image/png" sizes="32x32" href="<?php echo $base; ?>favicon/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="<?php echo $base; ?>favicon/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="<?php echo $base; ?>favicon/apple-touch-icon.png">
    <link rel="manifest" href="<?php echo $base; ?>favicon/site.webmanifest">
    <meta name="theme-color" content="<?php echo $mode === 'kiosk' ? '#ff3131' : '#191512'; ?>">
    <link rel="stylesheet" href="<?php echo $base; ?>css/fonts.css?v=<?php echo $version('css/fonts.css'); ?>">
<?php if ($mode !== 'kiosk'): ?>
    <link rel="stylesheet" href="<?php echo $base; ?>css/cakelab.css?v=<?php echo $version('css/cakelab.css'); ?>">
    <style>:root { --cl-accent: <?php echo $accent; ?>; --cl-accent-rgb: <?php echo $rgb; ?>; --cl-accent-dark: <?php echo $accentDark; ?>; --cl-accent-2: <?php echo $accent2; ?>; }</style>
<?php endif; ?>
        <?php
    }
}
