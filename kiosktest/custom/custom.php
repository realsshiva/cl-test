<?php
// Design Your Own: the Cake Builder, the original one-page builder in its kiosk look. The customer
// goes through eight steps on a live picture of the cake: shape, size, finish, side designs, colors,
// toppings (which can be moved around, plus a photo on top), the message, and a review with the
// quantity and, for the bakers, a pickup date, the allergens to avoid and notes.
//
// The cakes, sizes and finishes offered are the ones with a price in Custom Cake Setup (citem.php).
// The builder itself shows no prices; the cake goes into My Orders at its saved price.
// "Add to My Orders" posts to ../cart.php (action add_custom), which checks the design with
// kioskCustomReadPost() and saves it in m13.7-custom_cake_addition when the order is checked out.
// The page is drawn by assets/builder/cakedraw.js and run by assets/builder/cakebuilder.js.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../../invtest/db.php';
require_once __DIR__ . '/coptions.php';

function esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$recipes = [];
try {
    $recipes = kioskCustomBuilderCakes($conn);
} catch (mysqli_sql_exception $exception) {
    error_log('Cake Builder load error: ' . $exception->getMessage());
    http_response_code(500);
    exit('The Cake Builder could not be loaded. Please try again.');
}

if (!isset($_SESSION['kiosk_cart_csrf'])) {
    $_SESSION['kiosk_cart_csrf'] = bin2hex(random_bytes(32));
}

// A cake the cart refused a moment ago (see ../cart.php): shown once with its message, so the
// customer does not have to design it again.
$posted = null;
$error = '';
$flash = $_SESSION['kiosk_custom_flash'] ?? null;
unset($_SESSION['kiosk_custom_flash']);
if (is_array($flash) && is_array($flash['post'] ?? null)) {
    $posted = $flash['post'];
    $error = (string) ($flash['error'] ?? '');
}
$field = static fn(string $key, string $default = ''): string => is_string($posted[$key] ?? null) ? $posted[$key] : $default;
$postedList = static fn(string $key): array => is_array($posted[$key] ?? null) ? array_values(array_filter($posted[$key], 'is_string')) : [];

$baseColors = cakeBaseColors();
$accentColors = cakeAccentColors();
$toppings = cakeToppings();
$cakeStyles = cakeStyles();
$pipingStyles = cakePipingStyles();
$sideDesigns = cakeSideDesigns();
$cakeFonts = cakeFonts();

$steps = [
    ['Shape', 'bi-bounding-box-circles'],
    ['Size', 'bi-arrows-angle-expand'],
    ['Finish', 'bi-brush'],
    ['Sides', 'bi-layers'],
    ['Colors', 'bi-palette'],
    ['Toppings', 'bi-stars'],
    ['Message', 'bi-chat-heart'],
    ['Review', 'bi-clipboard-check'],
];

// Every color the customer can set: group => [label, ready-made shades, name of the "automatic" choice].
// Each group is a set of radio buttons named "<group>-color"; the color wheel edits whichever is selected.
$colorGroups = [
    'base' => ['Cake', $baseColors, null],
    'base2' => ['Second color', $baseColors, null],
    'accent' => ['Accent', $accentColors, null],
    'trim' => ['Piping & trim', $accentColors, 'Match accent'],
    'side' => ['Side design', $accentColors, 'Match trim'],
    'drip' => ['Drip', cakeDripColors(), 'Chocolate'],
    'ink' => ['Message', cakeInkColors(), 'Automatic'],
];

$builderData = [
    'renders' => cakeRenders(),
    'recipes' => $recipes,
    'baseColors' => $baseColors,
    'accentColors' => $accentColors,
    'colorGroups' => array_map(static fn($g) => ['label' => $g[0], 'colors' => $g[1], 'auto' => $g[2]], $colorGroups),
    'styles' => $cakeStyles,
    'pipingStyles' => $pipingStyles,
    'sideDesigns' => array_map(static fn($d) => $d[0], $sideDesigns),
    'fonts' => array_map(static fn($f) => $f[0], $cakeFonts),
    'toppings' => $toppings,
    'maxToppings' => KIOSK_CUSTOM_MAX_TOPPINGS,
    'maxPiecesEach' => CAKE_MAX_PIECES_EACH,
    'photoUrl' => CAKE_PHOTO_URL,
    'photoUpload' => 'cphoto.php',
    'csrf' => (string) $_SESSION['kiosk_cart_csrf'],
    'kiosk' => true,
    'initial' => $posted === null ? null : [
        'recipe' => $field('rec-Id'),
        'size' => $field('size'),
        'variant' => $field('ccv_id'),
        'finish2' => $field('finish2'),
        'base' => $field('base-color'),
        'base2' => $field('base2-color'),
        'accent' => $field('accent-color'),
        'trim' => $field('trim-color'),
        'side' => $field('side-color'),
        'drip' => $field('drip-color'),
        'ink' => $field('ink-color'),
        'style' => $field('cake-style'),
        'piping' => $field('piping'),
        'font' => $field('msg-font'),
        'sides' => [$field('side-t1', 'none'), $field('side-t2', 'none')],
        'toppings' => $postedList('toppings'),
        'layout' => $field('layout'),
    ],
];

// Header: how many items are already in the customer's order.
$cartCount = 0;
foreach ((array) ($_SESSION['kiosk_cart'] ?? []) as $cartLine) {
    $cartCount += max(0, (int) ($cartLine['quantity'] ?? 0));
}

$asset = static fn(string $file): string => CAKE_BUILDER_URL . $file . '?v=' . (@filemtime(CAKE_BUILDER_DIR . '/' . $file) ?: 1);
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$postedAllergens = $postedList('allergens');
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CakeLab | Design Your Own Cake</title>
    <link rel="stylesheet" href="<?= esc($asset('vendor/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= esc($asset('vendor/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= esc($asset('vendor/cake-fonts.css')) ?>">
    <?php require_once __DIR__ . '/../../assets/brand_head.php'; clBrandHead('staff', 'kiosk'); ?>
    <link rel="stylesheet" href="<?= esc($asset('cakebuilder.css')) ?>">
</head>
<body class="bg-body-tertiary cb-kiosk">
<?php readfile(CAKE_BUILDER_DIR . '/cake-sprite.svg'); ?>

<header class="cb-kiosk-bar">
    <a class="cb-kiosk-back" href="../4cards.php"><i class="bi bi-arrow-left"></i><span>Menu</span></a>
    <div class="cb-kiosk-title">
        <img src="../assets/logo.png" alt="CakeLab">
        <span>Design Your Own Cake</span>
    </div>
    <div class="cb-kiosk-tools">
        <?php if ($recipes): ?>
            <button class="btn cb-btn-surprise" type="button" id="cb-surprise"><i class="bi bi-dice-5 me-1"></i>Surprise me</button>
        <?php endif; ?>
        <a class="cb-kiosk-cart" href="../cart.php"><i class="bi bi-bag"></i><span>My Orders</span><span class="cb-kiosk-cart-count"><?= $cartCount ?></span></a>
    </div>
</header>

<main class="app-main">
    <div class="container-fluid py-4 px-3 px-lg-4">
        <noscript><div class="alert alert-warning">The Cake Builder needs JavaScript turned on.</div></noscript>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle me-2"></i><?= esc($error) ?></div>
        <?php endif; ?>

        <?php if (!$recipes): ?>
            <div class="card border-0 shadow-sm"><div class="card-body text-center text-body-secondary py-5">
                <i class="bi bi-inbox fs-1 d-block mb-2"></i>Custom cakes are not available yet. Please ask our staff.
            </div></div>
        <?php else: ?>
        <form id="cake-form" method="post" action="../cart.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= esc((string) $_SESSION['kiosk_cart_csrf']) ?>">
            <input type="hidden" name="action" value="add_custom">
            <!-- Where the toppings and the message sit on the cake (JSON, kept up to date by cakebuilder.js). -->
            <input type="hidden" name="layout" id="cb-layout" value="">
            <div class="row g-4">
                <!-- Live preview -->
                <div class="col-lg-5">
                    <div class="cb-stage-wrap">
                        <div class="cb-stage" id="cb-stage">
                            <svg id="cb-cake" class="cb-cake" viewBox="0 0 400 360" role="img" aria-labelledby="cb-caption"></svg>
                            <div class="cb-fx" id="cb-fx" aria-hidden="true"></div>
                            <div class="cb-zoom" role="group" aria-label="Zoom">
                                <!-- Bento cakes only: show or hide the box around the cake. -->
                                <button class="btn btn-sm" type="button" id="cb-box-toggle" title="Hide the box" aria-label="Show the box" aria-pressed="true" hidden><i class="bi bi-box-seam"></i></button>
                                <button class="btn btn-sm" type="button" id="cb-zoom-in" title="Zoom in" aria-label="Zoom in"><i class="bi bi-zoom-in"></i></button>
                                <button class="btn btn-sm" type="button" id="cb-zoom-out" title="Zoom out" aria-label="Zoom out" disabled><i class="bi bi-zoom-out"></i></button>
                                <button class="btn btn-sm" type="button" id="cb-zoom-reset" title="Show the whole cake" aria-label="Show the whole cake" disabled><i class="bi bi-arrows-fullscreen"></i></button>
                            </div>
                        </div>
                        <div class="cb-caption" id="cb-caption" aria-live="polite">Pick a shape to start baking!</div>

                        <!-- Shown while a topping piece or the message is selected on the cake. -->
                        <div class="cb-piece-bar" id="cb-piece-bar" role="toolbar" aria-label="Selected item" hidden>
                            <span class="cb-piece-name" id="cb-piece-name"></span>
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-piece="smaller" title="Smaller" aria-label="Smaller"><i class="bi bi-dash-lg"></i></button>
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-piece="bigger" title="Bigger" aria-label="Bigger"><i class="bi bi-plus-lg"></i></button>
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-piece="copy" id="cb-piece-copy"><i class="bi bi-copy me-1"></i>Add another</button>
                            <button class="btn btn-sm btn-outline-danger" type="button" data-piece="remove" id="cb-piece-remove"><i class="bi bi-trash me-1"></i>Remove</button>
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-piece="center" id="cb-piece-center"><i class="bi bi-bullseye me-1"></i>Center</button>
                            <button class="btn btn-sm btn-link text-body-secondary" type="button" data-piece="done">Done</button>
                        </div>
                        <p class="cb-drag-hint" id="cb-drag-hint" hidden><i class="bi bi-hand-index-thumb me-1"></i>Drag the toppings and the message to move them. Tap one for more options.</p>

                        <div class="cb-history">
                            <button class="btn btn-link btn-sm text-body-secondary" type="button" id="cb-undo" disabled><i class="bi bi-arrow-90deg-left me-1"></i>Undo</button>
                            <button class="btn btn-link btn-sm text-body-secondary" type="button" id="cb-redo" disabled><i class="bi bi-arrow-90deg-right me-1"></i>Redo</button>
                            <button class="btn btn-link btn-sm text-body-secondary" type="button" id="cb-reset"><i class="bi bi-arrow-counterclockwise me-1"></i>Start over</button>
                        </div>
                    </div>
                </div>

                <!-- Steps -->
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm cb-panel">
                        <div class="card-body p-3 p-md-4">
                            <ol class="cb-steps" id="cb-steps">
                                <?php foreach ($steps as $index => [$label, $icon]): ?>
                                    <li>
                                        <button type="button" class="cb-step-dot" data-goto="<?= $index ?>">
                                            <span class="cb-step-num"><i class="bi <?= esc($icon) ?>"></i></span>
                                            <span class="cb-step-label"><?= esc($label) ?></span>
                                        </button>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                            <div class="progress cb-progress mb-4" role="progressbar" aria-label="Builder progress" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar" id="cb-progress-bar"></div>
                            </div>

                            <!-- 1. Shape -->
                            <section class="cb-step" data-step="0" aria-labelledby="cb-h0">
                                <h2 class="cb-step-title" id="cb-h0">Choose your cake</h2>
                                <p class="cb-step-hint">Every great cake starts with a shape.</p>
                                <div class="cb-grid cb-grid-shapes" role="radiogroup" aria-labelledby="cb-h0">
                                    <?php foreach ($recipes as $recipe): ?>
                                        <?php $inputId = 'rec-' . preg_replace('/[^A-Za-z0-9_-]/', '', $recipe['id']); ?>
                                        <div>
                                            <input class="btn-check" type="radio" name="rec-Id" id="<?= esc($inputId) ?>" value="<?= esc($recipe['id']) ?>">
                                            <label class="cb-option cb-shape" for="<?= esc($inputId) ?>">
                                                <svg class="cb-thumb" viewBox="10 100 380 250" aria-hidden="true" data-shape="<?= esc($recipe['shape']) ?>" data-tiers="<?= esc($recipe['tiers']) ?>" data-size="<?= esc($recipe['sizes'][0]['label'] ?? '') ?>"></svg>
                                                <span class="cb-option-name"><?= esc($recipe['name']) ?></span>
                                                <span class="cb-option-meta"><?= esc($recipe['tiers']) ?> tier<?= $recipe['tiers'] > 1 ? 's' : '' ?> · <?= count($recipe['sizes']) ?> size<?= count($recipe['sizes']) > 1 ? 's' : '' ?></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </section>

                            <!-- 2. Size -->
                            <section class="cb-step" data-step="1" aria-labelledby="cb-h1" hidden>
                                <h2 class="cb-step-title" id="cb-h1">How big?</h2>
                                <p class="cb-step-hint">Sizes are shown as they're listed in the recipe. The preview grows with your choice.</p>
                                <div class="cb-chips" id="cb-sizes" role="radiogroup" aria-labelledby="cb-h1"></div>
                            </section>

                            <!-- 3. Finish -->
                            <section class="cb-step" data-step="2" aria-labelledby="cb-h2" hidden>
                                <h2 class="cb-step-title" id="cb-h2">Pick a finish</h2>
                                <p class="cb-step-hint">How the outside of the cake is covered.</p>
                                <div class="cb-grid cb-grid-finishes" id="cb-finishes" role="radiogroup" aria-labelledby="cb-h2"></div>

                                <!-- Two-tier cakes: the upper tier can have another finish. Filled in by cakebuilder.js. -->
                                <div class="mt-4" id="cb-finish2" hidden>
                                    <h3 class="cb-sub" id="cb-finish2-label">Upper tier finish</h3>
                                    <div class="cb-chips" id="cb-finish2-options" role="radiogroup" aria-labelledby="cb-finish2-label"></div>
                                    <p class="small text-body-secondary mt-2 mb-0">The cake is ordered under the finish chosen above; the upper tier's finish is passed on to the bakers.</p>
                                </div>

                                <!-- Buttercream only: the piped border around the top. -->
                                <div class="mt-4" id="cb-piping" hidden>
                                    <h3 class="cb-sub" id="cb-piping-label">Top border</h3>
                                    <div class="cb-chips" role="radiogroup" aria-labelledby="cb-piping-label">
                                        <?php foreach ($pipingStyles as $key => $label): ?>
                                            <input class="btn-check" type="radio" name="piping" id="piping-<?= esc($key) ?>" value="<?= esc($key) ?>"<?= $key === 'rosette' ? ' checked' : '' ?>>
                                            <label class="cb-chip" for="piping-<?= esc($key) ?>"><?= esc($label) ?></label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </section>

                            <!-- 4. Sides: a pattern around the sides, chosen for each tier. -->
                            <section class="cb-step" data-step="3" aria-labelledby="cb-h3" hidden>
                                <h2 class="cb-step-title" id="cb-h3">Design the sides</h2>
                                <p class="cb-step-hint" id="cb-sides-hint">Pick a pattern for the sides of the cake, or keep them plain.</p>
                                <?php foreach ([1 => 'Bottom tier', 2 => 'Top tier'] as $tier => $tierLabel): ?>
                                    <!-- Tier 2 is only shown for two-tier cakes (cakebuilder.js). -->
                                    <div class="cb-side-tier" id="cb-side-t<?= $tier ?>"<?= $tier > 1 ? ' hidden' : '' ?>>
                                        <div class="cb-side-head">
                                            <h3 class="cb-sub" id="cb-side-t<?= $tier ?>-label"><?= esc($tierLabel) ?></h3>
                                            <button class="btn btn-link btn-sm p-0" type="button" data-side-copy="<?= $tier ?>" hidden>
                                                <i class="bi bi-copy me-1"></i>Use on both tiers
                                            </button>
                                        </div>
                                        <div class="cb-grid cb-grid-sides" role="radiogroup" aria-labelledby="cb-side-t<?= $tier ?>-label">
                                            <?php foreach ($sideDesigns as $key => [$label, $blurb]): ?>
                                                <?php $sideId = 'side-t' . $tier . '-' . $key; ?>
                                                <div>
                                                    <input class="btn-check" type="radio" name="side-t<?= $tier ?>" id="<?= esc($sideId) ?>" value="<?= esc($key) ?>"<?= $key === 'none' ? ' checked' : '' ?>>
                                                    <label class="cb-option cb-side-option" for="<?= esc($sideId) ?>">
                                                        <!-- A small cake with this pattern, in the cake's colors (drawn by cakebuilder.js). -->
                                                        <svg class="cb-thumb cb-side-thumb" viewBox="10 100 380 250" aria-hidden="true" data-side="<?= esc($key) ?>"></svg>
                                                        <span class="cb-option-name"><?= esc($label) ?></span>
                                                        <span class="cb-option-meta"><?= esc($blurb) ?></span>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <div class="cb-inline-color mt-3" id="cb-side-color" hidden>
                                    <span class="cb-dot" id="cb-side-dot"></span><span id="cb-side-name">Side design color</span>
                                    <button class="btn btn-sm btn-outline-secondary ms-2" type="button" data-color-target="side"><i class="bi bi-palette me-1"></i>Change side design color</button>
                                </div>
                            </section>

                            <!-- 5. Colors -->
                            <section class="cb-step" data-step="4" aria-labelledby="cb-h4" hidden>
                                <h2 class="cb-step-title" id="cb-h4">Make it colorful</h2>
                                <p class="cb-step-hint">Pick what to color, then tap a ready-made shade or drag on the color wheel to mix your own.</p>

                                <!-- One color all over, a fade between two colors, or a different color per tier. -->
                                <h3 class="cb-sub" id="cb-style-label">Cake color style</h3>
                                <div class="cb-chips mb-3" role="radiogroup" aria-labelledby="cb-style-label">
                                    <?php foreach ($cakeStyles as $key => $label): ?>
                                        <input class="btn-check" type="radio" name="cake-style" id="style-<?= esc($key) ?>" value="<?= esc($key) ?>"<?= $key === 'solid' ? ' checked' : '' ?>>
                                        <label class="cb-chip cb-chip-style" for="style-<?= esc($key) ?>"><span class="cb-style-art cb-style-<?= esc($key) ?>" aria-hidden="true"></span><?= esc($label) ?></label>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Which color the wheel edits. The server ignores this field; the wheel,
                                     brightness and code box have no name, so they are never sent. -->
                                <h3 class="cb-sub" id="cb-target-label">Color to change</h3>
                                <div class="cb-target mb-3" role="radiogroup" aria-labelledby="cb-target-label">
                                    <?php foreach ($colorGroups as $group => [$label]): ?>
                                        <input class="btn-check" type="radio" name="cb-target" id="target-<?= $group ?>" value="<?= $group ?>"<?= $group === 'base' ? ' checked' : '' ?>>
                                        <label class="cb-target-btn" for="target-<?= $group ?>"><span class="cb-dot" id="cb-target-<?= $group ?>-dot"></span><?= esc($label) ?></label>
                                    <?php endforeach; ?>
                                </div>

                                <div class="cb-color-layout">
                                    <div class="cb-wheel" id="cb-wheel">
                                        <div class="cb-wheel-shade" id="cb-wheel-shade"></div>
                                        <div class="cb-wheel-handle" id="cb-wheel-handle" role="slider" tabindex="0"
                                             aria-label="Color wheel. Left and right arrows change the hue, up and down change the strength."
                                             aria-valuemin="0" aria-valuemax="360" aria-valuenow="0"></div>
                                    </div>

                                    <div class="cb-color-side">
                                        <label class="cb-sub d-block" for="cb-brightness">Brightness</label>
                                        <input class="form-range cb-brightness mb-3" type="range" id="cb-brightness" min="10" max="100" step="1" value="100">

                                        <label class="cb-sub d-block" for="cb-hex">Color code</label>
                                        <div class="input-group mb-3 cb-hex-group">
                                            <span class="input-group-text"><span class="cb-dot m-0" id="cb-hex-dot"></span></span>
                                            <input class="form-control font-monospace" type="text" id="cb-hex" maxlength="7" spellcheck="false" autocomplete="off" aria-describedby="cb-hex-help">
                                        </div>
                                        <div class="visually-hidden" id="cb-hex-help">Type a 6-digit hex code such as #F9C6D0.</div>

                                        <h3 class="cb-sub" id="cb-preset-label">Ready-made shades</h3>
                                        <?php foreach ($colorGroups as $group => [, $palette, $autoName]): ?>
                                            <div class="cb-swatches" data-group="<?= $group ?>" role="radiogroup" aria-labelledby="cb-preset-label"<?= $group === 'base' ? '' : ' hidden' ?>>
                                                <?php if ($autoName !== null): ?>
                                                    <!-- Follows the rest of the design instead of a fixed color. -->
                                                    <input class="btn-check" type="radio" name="<?= $group ?>-color" id="<?= $group ?>-auto" value="auto" checked>
                                                    <label class="cb-swatch cb-swatch-auto" for="<?= $group ?>-auto" title="<?= esc($autoName) ?>">
                                                        <span class="visually-hidden"><?= esc($autoName) ?></span>
                                                    </label>
                                                <?php endif; ?>
                                                <?php $i = 0; foreach ($palette as $hex => $name): $id = $group . '-' . $i++; ?>
                                                    <input class="btn-check" type="radio" name="<?= $group ?>-color" id="<?= $id ?>" value="<?= esc($hex) ?>">
                                                    <label class="cb-swatch" for="<?= $id ?>" style="--sw: <?= esc($hex) ?>" title="<?= esc($name) ?>">
                                                        <span class="visually-hidden"><?= esc($name) ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                                <!-- Filled in by the color wheel -->
                                                <input class="btn-check cb-custom" type="radio" name="<?= $group ?>-color" id="<?= $group ?>-custom" value="" disabled>
                                                <label class="cb-swatch cb-swatch-custom" for="<?= $group ?>-custom" title="Your color" hidden>
                                                    <span class="visually-hidden">Your color</span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <p class="small text-body-secondary mt-3 mb-0" id="cb-color-names" aria-live="polite"></p>
                            </section>

                            <!-- 6. Toppings -->
                            <section class="cb-step" data-step="5" aria-labelledby="cb-h5" hidden>
                                <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
                                    <h2 class="cb-step-title" id="cb-h5">Add toppings</h2>
                                    <span class="badge rounded-pill cb-count" id="cb-topping-count">0/<?= KIOSK_CUSTOM_MAX_TOPPINGS ?> chosen</span>
                                </div>
                                <p class="cb-step-hint">Choose up to <?= KIOSK_CUSTOM_MAX_TOPPINGS ?>, or skip this step for a clean look. Toppings on top of the cake can be dragged around, resized and copied.</p>
                                <div class="cb-chips" role="group" aria-labelledby="cb-h5">
                                    <?php foreach ($toppings as $key => $label): ?>
                                        <input class="btn-check cb-topping" type="checkbox" name="toppings[]" id="top-<?= esc($key) ?>" value="<?= esc($key) ?>">
                                        <label class="cb-chip cb-chip-topping" for="top-<?= esc($key) ?>">
                                            <svg class="cb-chip-art" viewBox="-20 -40 40 44" aria-hidden="true"><use href="#cb-ico-<?= esc($key) ?>"/></svg><?= esc($label) ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <div class="cb-photo-card mt-4">
                                    <div>
                                        <h3 class="cb-sub mb-1">Photo on top</h3>
                                        <p class="small text-body-secondary mb-0" id="cb-photo-status">Add a picture to be printed on edible paper and laid on top of the cake.</p>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <input class="visually-hidden" type="file" id="cb-photo-file" accept="image/*" tabindex="-1">
                                        <button class="btn btn-outline-secondary btn-sm" type="button" id="cb-photo-add"><i class="bi bi-image me-1"></i><span id="cb-photo-add-label">Add a photo</span></button>
                                        <button class="btn btn-outline-danger btn-sm" type="button" id="cb-photo-remove" hidden><i class="bi bi-trash me-1"></i>Remove photo</button>
                                    </div>
                                </div>
                                <div class="cb-inline-color mt-3" id="cb-drip-color" hidden>
                                    <span class="cb-dot" id="cb-drip-dot"></span><span id="cb-drip-name">Chocolate drip</span>
                                    <button class="btn btn-sm btn-outline-secondary ms-2" type="button" data-color-target="drip"><i class="bi bi-palette me-1"></i>Change drip color</button>
                                </div>
                            </section>

                            <!-- 7. Message -->
                            <section class="cb-step" data-step="6" aria-labelledby="cb-h6" hidden>
                                <h2 class="cb-step-title" id="cb-h6">Write a message</h2>
                                <p class="cb-step-hint">Optional. It's piped onto the cake.</p>
                                <label class="form-label" for="cb-message">Cake message</label>
                                <input class="form-control form-control-lg" type="text" id="cb-message" name="message" maxlength="<?= KIOSK_CUSTOM_MESSAGE_MAX ?>" placeholder="Happy Birthday, Mia!" value="<?= esc($field('message')) ?>" autocomplete="off">
                                <div class="d-flex justify-content-between small text-body-secondary mt-1">
                                    <span>Ideas:
                                        <?php foreach (['Happy Birthday!', 'Congrats!', 'Love you', 'Cheers!'] as $idea): ?>
                                            <button class="btn btn-link btn-sm p-0 align-baseline cb-idea" type="button"><?= esc($idea) ?></button><span class="cb-sep">·</span>
                                        <?php endforeach; ?>
                                    </span>
                                    <span id="cb-message-count">0/<?= KIOSK_CUSTOM_MESSAGE_MAX ?></span>
                                </div>
                                <div class="small text-warning-emphasis mt-1 cb-emoji-hint" id="cb-message-emoji" aria-live="polite" hidden>
                                    <i class="bi bi-info-circle me-1"></i>Emoji can't be piped onto a cake, so they were left out.
                                </div>

                                <h3 class="cb-sub mt-4" id="cb-font-label">Lettering</h3>
                                <div class="cb-chips" role="radiogroup" aria-labelledby="cb-font-label">
                                    <?php foreach ($cakeFonts as $key => [$label, $family]): ?>
                                        <input class="btn-check" type="radio" name="msg-font" id="font-<?= esc($key) ?>" value="<?= esc($key) ?>"<?= $key === 'script' ? ' checked' : '' ?>>
                                        <label class="cb-chip cb-chip-font" for="font-<?= esc($key) ?>" style="font-family: <?= esc($family) ?>"><?= esc($label) ?></label>
                                    <?php endforeach; ?>
                                </div>
                                <div class="cb-inline-color mt-3">
                                    <span class="cb-dot" id="cb-ink-dot"></span><span id="cb-ink-name">Automatic color</span>
                                    <button class="btn btn-sm btn-outline-secondary ms-2" type="button" data-color-target="ink"><i class="bi bi-palette me-1"></i>Change message color</button>
                                </div>
                                <p class="small text-body-secondary mt-3 mb-0"><i class="bi bi-hand-index-thumb me-1"></i>Drag the message on the cake to move it. Tap it to make it bigger or smaller.</p>
                            </section>

                            <!-- 8. Review -->
                            <section class="cb-step" data-step="7" aria-labelledby="cb-h7" hidden>
                                <h2 class="cb-step-title" id="cb-h7">Ready for the oven?</h2>
                                <p class="cb-step-hint">Check your cake, then add it to your order. You'll see the price in My Orders and pay at the counter.</p>
                                <dl class="cb-summary" id="cb-summary"></dl>
                                <div class="row g-3 mt-1">
                                    <div class="col-sm-5">
                                        <label class="form-label" for="cb-qty">Quantity</label>
                                        <div class="input-group cb-qty">
                                            <button class="btn btn-outline-secondary" type="button" data-qty="-1" aria-label="Decrease quantity"><i class="bi bi-dash-lg"></i></button>
                                            <input class="form-control text-center" type="number" id="cb-qty" name="quantity" min="1" max="<?= KIOSK_CUSTOM_MAX_QUANTITY ?>" step="1" value="<?= esc($field('quantity', '1')) ?>" required>
                                            <button class="btn btn-outline-secondary" type="button" data-qty="1" aria-label="Increase quantity"><i class="bi bi-plus-lg"></i></button>
                                        </div>
                                    </div>
                                    <div class="col-sm-7">
                                        <label class="form-label" for="cb-pickup">Pickup date <span class="text-body-secondary">(optional)</span></label>
                                        <input class="form-control" type="date" id="cb-pickup" name="pickup" min="<?= esc(date('Y-m-d')) ?>" value="<?= esc($field('pickup')) ?>">
                                    </div>
                                    <div class="col-12">
                                        <span class="form-label d-block" id="cb-allergen-label">Allergies to avoid <span class="text-body-secondary">(optional)</span></span>
                                        <div class="cb-chips" role="group" aria-labelledby="cb-allergen-label">
                                            <?php foreach (cakeAllergens() as $key => $label): ?>
                                                <input class="btn-check" type="checkbox" name="allergens[]" id="allergen-<?= esc($key) ?>" value="<?= esc($key) ?>"<?= in_array($key, $postedAllergens, true) ? ' checked' : '' ?>>
                                                <label class="cb-chip cb-chip-allergen" for="allergen-<?= esc($key) ?>"><i class="bi bi-exclamation-triangle"></i><?= esc($label) ?></label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="cb-notes">Notes for the bakers <span class="text-body-secondary">(optional)</span></label>
                                        <textarea class="form-control" id="cb-notes" name="notes" rows="2" maxlength="<?= KIOSK_CUSTOM_NOTES_MAX ?>" placeholder="Allergies, theme, extra details..."><?= esc($field('notes')) ?></textarea>
                                        <div class="small text-warning-emphasis mt-1 cb-emoji-hint" id="cb-notes-emoji" aria-live="polite" hidden>
                                            <i class="bi bi-info-circle me-1"></i>Emoji can't be saved here, so they were left out.
                                        </div>
                                    </div>
                                </div>
                            </section>

                            <div class="cb-nav">
                                <button class="btn btn-outline-secondary" type="button" id="cb-back"><i class="bi bi-arrow-left me-1"></i>Back</button>
                                <button class="btn btn-primary cb-next" type="button" id="cb-next">Next<i class="bi bi-arrow-right ms-1"></i></button>
                                <button class="btn btn-lg cb-submit" type="submit" id="cb-submit" hidden><i class="bi bi-bag-plus-fill me-2"></i>Add to My Orders</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
        <?php endif; ?>
    </div>
</main>

<?php if ($recipes): ?>
<script type="application/json" id="cb-data"><?= json_encode($builderData, $jsonFlags) ?></script>
<script src="<?= esc($asset('cakedraw.js')) ?>"></script>
<script src="<?= esc($asset('cakebuilder.js')) ?>"></script>
<?php endif; ?>
<script src="../assets/idle.js?v=1"></script>
</body>
</html>
