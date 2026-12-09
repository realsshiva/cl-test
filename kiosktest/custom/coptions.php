<?php
// coptions.php - everything the kiosk's "Design Your Own" cakes share: the choices the Cake Builder
// (custom.php) offers, the check of a design the builder sends, and how a saved design is read back.
// Used by custom.php, cphoto.php, ../cart.php and the staff pages
// (through ../kiosk_auth.php). A design is only saved after kioskCustomReadPost() has checked it, so
// the counter and the bakers can trust what is in m13.7-custom_cake_addition.
//
// What is saved per custom cake (m13.7):
//   cca-Color, cca-side, cca-Toppings, cca-Message   readable text, shown as is
//   cca-Design                                       the full design as JSON (see kioskCustomReadPost)

const KIOSK_CUSTOM_MAX_TOPPINGS = 4;
const KIOSK_CUSTOM_MESSAGE_MAX = 40;
const KIOSK_CUSTOM_NOTES_MAX = 200;
const KIOSK_CUSTOM_MAX_QUANTITY = 50;

// Toppings that stand on the cake as separate pieces the customer can move, copy and resize.
const CAKE_PIECE_KEYS = ['strawberries', 'cherries', 'macarons', 'flowers', 'candles'];
const CAKE_MAX_PIECES_EACH = 8;

// Photos customers add to be printed on top of the cake (edible print). The builder uploads a square
// JPEG through cphoto.php, which stores it here under a random 32-character id.
const CAKE_PHOTO_DIR = __DIR__ . '/../uploads/cake-photos';
const CAKE_PHOTO_URL = '/cl-test/kiosktest/uploads/cake-photos/';

// The builder's scripts, artwork and rendered cake layers.
const CAKE_BUILDER_DIR = __DIR__ . '/../assets/builder';
const CAKE_BUILDER_URL = '/cl-test/kiosktest/assets/builder/';

// ---------------------------------------------------------------------------
// Choices
// ---------------------------------------------------------------------------

// hex => display name
function cakeBaseColors(): array
{
    return [
        '#FFF4DC' => 'Vanilla Cream',
        '#FFFFFF' => 'Classic White',
        '#F9C6D0' => 'Blush Pink',
        '#FCD5B5' => 'Peach',
        '#FBE7A1' => 'Butter Yellow',
        '#C6EBD9' => 'Mint',
        '#C5E1F5' => 'Sky Blue',
        '#D9C8F0' => 'Lavender',
        '#B23A48' => 'Red Velvet',
        '#7B4B36' => 'Chocolate',
    ];
}

function cakeAccentColors(): array
{
    return [
        '#E8738A' => 'Rose',
        '#D4A63A' => 'Gold',
        '#4A2C21' => 'Dark Chocolate',
        '#9B2C5C' => 'Berry',
        '#2A9D8F' => 'Teal',
        '#9D7BD8' => 'Lilac',
        '#F08A5D' => 'Coral',
        '#FFFFFF' => 'Snow White',
    ];
}

// Drip colors (the default drip is chocolate).
function cakeDripColors(): array
{
    return [
        '#FFF8EC' => 'White Chocolate',
        '#C98A3C' => 'Caramel',
        '#E8738A' => 'Strawberry',
        '#D4A63A' => 'Gold',
        '#9B2C5C' => 'Berry',
        '#2A9D8F' => 'Teal',
    ];
}

// Message colors (the default is picked to read well on the cake).
function cakeInkColors(): array
{
    return [
        '#FFFFFF' => 'White',
        '#4A2C21' => 'Chocolate',
        '#9B2C5C' => 'Berry',
        '#D4A63A' => 'Gold',
        '#E8738A' => 'Rose',
        '#2A9D8F' => 'Teal',
        '#3F51B5' => 'Royal Blue',
    ];
}

// How the cake's own color is used: key => label.
function cakeStyles(): array
{
    return ['solid' => 'One color', 'ombre' => 'Ombre', 'tiers' => 'Two-tone tiers'];
}

// Buttercream top border: key => label.
function cakePipingStyles(): array
{
    return ['rosette' => 'Rosettes', 'shell' => 'Shells', 'bead' => 'Beads'];
}

// Patterns around the sides of the cake, chosen per tier: key => [label, short description].
// Drawn in the side design color (default: the piping & trim color).
function cakeSideDesigns(): array
{
    return [
        'none'    => ['Plain', 'Smooth sides'],
        'stripes' => ['Stripes', 'Up-and-down stripes'],
        'dots'    => ['Polka dots', 'Rows of little dots'],
        'quilted' => ['Quilted', 'Diamond lattice with beads'],
        'swags'   => ['Swags', 'Draped garlands near the top'],
        'ruffles' => ['Ruffles', 'Rows of soft frills'],
        'zigzag'  => ['Zigzag', 'Piped zigzag lines'],
    ];
}

// Message fonts: key => [label, CSS font-family]. The web fonts are local (assets/builder/vendor).
function cakeFonts(): array
{
    return [
        'script'   => ['Classic Script', "'Segoe Script','Brush Script MT','Lucida Handwriting',cursive"],
        'pacifico' => ['Pacifico', "'Pacifico','Segoe Script',cursive"],
        'dancing'  => ['Dancing Script', "'Dancing Script','Segoe Script',cursive"],
        'playfair' => ['Playfair', "'Playfair Display',Georgia,serif"],
        'fredoka'  => ['Fredoka', "'Fredoka','Trebuchet MS',sans-serif"],
    ];
}

// key => label
function cakeToppings(): array
{
    return [
        'sprinkles'      => 'Sprinkles',
        'strawberries'   => 'Strawberries',
        'cherries'       => 'Cherries',
        'macarons'       => 'Macarons',
        'flowers'        => 'Flowers',
        'pearls'         => 'Pearls',
        'chocolate_drip' => 'Drip',   // chocolate unless a drip color is picked
        'gold_leaf'      => 'Gold Leaf',
        'candles'        => 'Candles',
    ];
}

// Allergens the customer can ask the bakers to avoid: key => label.
function cakeAllergens(): array
{
    return ['nuts' => 'Nuts', 'peanuts' => 'Peanuts', 'gluten' => 'Gluten', 'dairy' => 'Dairy', 'eggs' => 'Eggs', 'soy' => 'Soy'];
}

// ---------------------------------------------------------------------------
// Base cakes and sizes
// ---------------------------------------------------------------------------

// How each known Custom Cake recipe is drawn, by recipe id. Listing a recipe here keeps its
// preview right even if it is renamed. Shapes: round, square, rectangle, bento, mini.
function cakeKnownShapes(): array
{
    return [
        'CUS-1TR-MIN' => ['shape' => 'mini', 'tiers' => 1],
        'CUS-1TR-RD6' => ['shape' => 'round', 'tiers' => 1],
        'CUS-1TR-RD8' => ['shape' => 'round', 'tiers' => 1],
        'CUS-2TR-MIN' => ['shape' => 'mini', 'tiers' => 2],
        'CUS-2TR-RND' => ['shape' => 'round', 'tiers' => 2],
        'CUS-2TR-RD6' => ['shape' => 'round', 'tiers' => 2],
        'CUS-CHC-BNT' => ['shape' => 'bento', 'tiers' => 1],
        'CUS-RDV-BNT' => ['shape' => 'bento', 'tiers' => 1],
        'CUS-REC-CAK' => ['shape' => 'rectangle', 'tiers' => 1],
        'CUS-SQR-CAK' => ['shape' => 'square', 'tiers' => 1],
    ];
}

// How to draw a recipe: the list above first, otherwise guessed from the name
// so new Custom Cake recipes still show up on their own.
function cakeShapeFor(string $recipeId, string $recipeName): array
{
    $known = cakeKnownShapes();
    if (isset($known[$recipeId])) return $known[$recipeId];

    $name = strtolower($recipeName);
    $tiers = preg_match('/\b(2|two|double)[\s-]*tier/', $name) ? 2 : 1;
    if (strpos($name, 'square') !== false) {
        $shape = 'square';
    } elseif (preg_match('/\brect|\bsheet\b|\bslab\b/', $name)) {
        $shape = 'rectangle';
    } elseif (strpos($name, 'bento') !== false || strpos($name, 'lunchbox') !== false) {
        $shape = 'bento';
    } elseif (strpos($name, 'mini') !== false) {
        $shape = 'mini';
    } else {
        $shape = 'round';
    }
    return ['shape' => $shape, 'tiers' => $tiers];
}

// "6x4 Buttercream" => ['6x4', 'Buttercream']; a variant without a space has the foundation 'Standard'.
function kioskCustomSplitVariant(string $variant): array
{
    $variant = trim($variant);
    $space = strpos($variant, ' ');
    if ($space === false) {
        return [$variant, 'Standard'];
    }
    return [substr($variant, 0, $space), trim(substr($variant, $space + 1))];
}

// A size the customer can read: '6x4' => '6" × 4"', '6x4/8x4' => '6" × 4" on 8" × 4"' (two tiers).
function kioskCustomSizeLabel(string $size): string
{
    $tiers = [];
    foreach (explode('/', $size) as $tier) {
        $parts = [];
        foreach (explode('x', strtolower(trim($tier))) as $part) {
            $parts[] = preg_match('/^\d+(?:\.\d+)?$/', $part) ? $part . '"' : $part;
        }
        $tiers[] = implode(' × ', $parts);
    }
    return implode(' on ', $tiers);
}

// A base cake may be shown on another base cake's card (ccf-ShownIn: the 8d 1-tier round on the 6d
// card, the 6d 2-tier round on the 8d card). The card a base cake is on, as an SQL expression of $f.
function kioskCustomCardOf(string $f): string
{
    return 'COALESCE(' . $f . '.`ccf-ShownIn`, ' . $f . '.`ccf-Id`)';
}

// A custom cake variant the kiosk can sell (it has a price). ccf-Id and ccf-Name are those of the
// card it is on (what the customer picked and the name saved with the order); rec-Id is its own recipe.
function kioskCustomVariant(mysqli $conn, int $variantId): ?array
{
    $statement = $conn->prepare(
        'SELECT v.`ccv-Id`, card.`ccf-Id`, v.`recvar-Id`, v.`ccv-variant`, v.`ccv-Price`, card.`ccf-Name`, f.`rec-Id`
         FROM `m13.6-custom_cake_variant` v
         INNER JOIN `m13.5-custom_cake_family` f ON f.`ccf-Id` = v.`ccf-Id`
         INNER JOIN `m13.5-custom_cake_family` card ON card.`ccf-Id` = ' . kioskCustomCardOf('f') . '
         WHERE v.`ccv-Id` = ? AND v.`ccv-Price` IS NOT NULL
         LIMIT 1'
    );
    $statement->bind_param('i', $variantId);
    $statement->execute();
    $variant = $statement->get_result()->fetch_assoc();
    $statement->close();

    return $variant ?: null;
}

// The cakes the builder offers: every card with at least one priced size, in the shape
// cakebuilder.js works with. A card holds its own sizes and those of the base cakes shown in it.
// Each size lists the finishes it is sold in; a finish's id is its ccv-Id (as a string), which is
// what the builder posts as ccv_id.
function kioskCustomBuilderCakes(mysqli $conn): array
{
    $result = $conn->query(
        'SELECT card.`ccf-Id`, card.`ccf-Name`, card.`rec-Id`, v.`ccv-Id`, v.`ccv-variant`
         FROM `m13.5-custom_cake_family` f
         INNER JOIN `m13.5-custom_cake_family` card ON card.`ccf-Id` = ' . kioskCustomCardOf('f') . '
         INNER JOIN `m13.6-custom_cake_variant` v ON v.`ccf-Id` = f.`ccf-Id`
         WHERE v.`ccv-Price` IS NOT NULL
         ORDER BY card.`ccf-Name`, card.`ccf-Id`, v.`ccv-variant`, v.`ccv-Id`'
    );
    $cakes = [];
    while ($row = $result->fetch_assoc()) {
        $id = (string) $row['ccf-Id'];
        if (!isset($cakes[$id])) {
            $cakes[$id] = ['id' => $id, 'name' => (string) $row['ccf-Name'], 'sizes' => []]
                + cakeShapeFor((string) $row['rec-Id'], (string) $row['ccf-Name']);
        }
        [$size, $finish] = kioskCustomSplitVariant((string) $row['ccv-variant']);
        $cakes[$id]['sizes'][$size][] = ['id' => (string) $row['ccv-Id'], 'name' => $finish];
    }
    // Sizes in natural order (6x2 before 6x10), reshaped for JavaScript.
    foreach ($cakes as &$cake) {
        uksort($cake['sizes'], 'strnatcasecmp');
        $sizes = [];
        foreach ($cake['sizes'] as $label => $finishes) {
            $sizes[] = ['label' => (string) $label, 'finishes' => $finishes];
        }
        $cake['sizes'] = $sizes;
    }
    unset($cake);
    return array_values($cakes);
}

// The other finishes the size of $variant (a kioskCustomVariant() row) is sold in: what the upper
// tier of a two-tier cake may be finished with instead.
function kioskCustomOtherFinishes(mysqli $conn, array $variant): array
{
    [$size, $finish] = kioskCustomSplitVariant((string) $variant['ccv-variant']);
    // Every base cake on the same card ($variant's ccf-Id is its card).
    $statement = $conn->prepare(
        'SELECT v.`ccv-variant`
         FROM `m13.6-custom_cake_variant` v
         INNER JOIN `m13.5-custom_cake_family` f ON f.`ccf-Id` = v.`ccf-Id`
         WHERE ' . kioskCustomCardOf('f') . ' = ? AND v.`ccv-Price` IS NOT NULL'
    );
    $familyId = (int) $variant['ccf-Id'];
    $statement->bind_param('i', $familyId);
    $statement->execute();
    $others = [];
    foreach ($statement->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        [$otherSize, $otherFinish] = kioskCustomSplitVariant((string) $row['ccv-variant']);
        if ($otherSize === $size && $otherFinish !== $finish) $others[] = $otherFinish;
    }
    $statement->close();
    return array_values(array_unique($others));
}

// The name saved with the order: "<base cake> - <size and foundation>".
function kioskCustomProductName(array $variant): string
{
    return mb_substr(trim((string) $variant['ccf-Name']) . ' - ' . trim((string) $variant['ccv-variant']), 0, 100);
}

// The size and foundation of a saved cake, from the name saved with it ("<base cake> - <size and
// foundation>", see kioskCustomProductName): "Base Square Cake - 6x6x2.5 Buttercream" => "6x6x2.5 Buttercream".
function kioskCustomVariantOfName(string $productName): string
{
    $dash = strrpos($productName, ' - ');
    return $dash === false ? '' : trim(substr($productName, $dash + 3));
}

// What the drawing needs to know about a base cake: shape, tiers, size and finish (foundation).
// $recipeId and $familyName decide the shape; $variantName is "<size> <foundation>".
function kioskCustomCake(string $recipeId, string $familyName, string $variantName): array
{
    [$size, $finish] = kioskCustomSplitVariant($variantName);
    $shape = cakeShapeFor($recipeId, $familyName);
    // "6x4/8x4" is two tiers even when the recipe's name does not say so.
    $sizeTiers = 0;
    foreach (explode('/', $size) as $part) {
        if (preg_match_all('/\d+(?:\.\d+)?/', $part) >= 2) $sizeTiers++;
    }
    return [
        'shape' => $shape['shape'],
        'tiers' => max(1, min(2, max($shape['tiers'], $sizeTiers))),
        'size' => $size,
        'finish' => $finish,
    ];
}

// ---------------------------------------------------------------------------
// Rendered cake layers and photos
// ---------------------------------------------------------------------------

// The pre-rendered image layers of the cakes, or null when they are missing; the pages then fall
// back to the drawn SVG cake.
function cakeRenders(): ?array
{
    $manifestFile = CAKE_BUILDER_DIR . '/cake-renders/manifest.json';
    if (!is_file($manifestFile)) return null;
    $manifest = json_decode((string) file_get_contents($manifestFile), true);
    if (!is_array($manifest) || empty($manifest['rigs'])) return null;
    return [
        'base' => CAKE_BUILDER_URL . 'cake-renders/',
        'version' => (string) filemtime($manifestFile),
        'rigs' => $manifest['rigs'],
        'pieces' => $manifest['pieces'] ?? null,
    ];
}

function cakePhotoFile(string $id): ?string
{
    if (!preg_match('/^[a-f0-9]{32}$/', $id)) return null;
    $file = CAKE_PHOTO_DIR . '/' . $id . '.jpg';
    return is_file($file) ? $file : null;
}

// ---------------------------------------------------------------------------
// Colors as text
// ---------------------------------------------------------------------------

// Any 6-digit hex color, e.g. #F9C6D0 (the color wheel can produce any of them).
function cakeIsColor(string $hex): bool
{
    return (bool) preg_match('/^#[0-9A-F]{6}$/', $hex);
}

// Preset name for a color, or a description of a custom one ("Custom, near Rose", "Custom light green").
// cakebuilder.js (describeColor) uses the same rules, so the builder and the staff pages agree.
// $own: the palette to look in first (a color can have another name in another palette).
function cakeColorName(string $hex, array $own = []): string
{
    $hex = strtoupper($hex);
    $all = $own + cakeBaseColors() + cakeAccentColors() + cakeDripColors() + cakeInkColors();
    if (isset($all[$hex])) return $all[$hex];
    if (!cakeIsColor($hex)) return 'Custom';
    return cakeDescribeColor($hex, $all);
}

function cakeHexToRgb(string $hex): array
{
    $n = hexdec(substr($hex, 1));
    return [($n >> 16) & 255, ($n >> 8) & 255, $n & 255];
}

function cakeDescribeColor(string $hex, array $palette): string
{
    [$r, $g, $b] = cakeHexToRgb($hex);

    // Nearest preset, using the "redmean" distance (closer to how eyes see color than plain RGB).
    $nearest = '';
    $best = INF;
    foreach ($palette as $presetHex => $presetName) {
        [$pr, $pg, $pb] = cakeHexToRgb($presetHex);
        $mean = ($r + $pr) / 2;
        $distance = sqrt((2 + $mean / 256) * ($r - $pr) ** 2 + 4 * ($g - $pg) ** 2 + (2 + (255 - $mean) / 256) * ($b - $pb) ** 2);
        if ($distance < $best) {
            $best = $distance;
            $nearest = $presetName;
        }
    }
    if ($best <= 40) return 'Custom, near ' . $nearest;

    // Otherwise describe it by hue and lightness.
    $rf = $r / 255; $gf = $g / 255; $bf = $b / 255;
    $max = max($rf, $gf, $bf);
    $min = min($rf, $gf, $bf);
    $d = $max - $min;
    $l = ($max + $min) / 2;
    $s = $d == 0 ? 0 : $d / (1 - abs(2 * $l - 1));
    if ($s < 0.15) {
        if ($l >= 0.92) return 'Custom white';
        if ($l >= 0.7) return 'Custom light gray';
        if ($l >= 0.35) return 'Custom gray';
        if ($l >= 0.15) return 'Custom dark gray';
        return 'Custom black';
    }
    if ($max == $rf) $h = fmod(($gf - $bf) / $d + 6, 6);
    elseif ($max == $gf) $h = ($bf - $rf) / $d + 2;
    else $h = ($rf - $gf) / $d + 4;
    $h *= 60;

    if ($h < 15 || $h >= 345) $hue = $l >= 0.7 ? 'pink' : 'red';
    elseif ($h < 45) $hue = $l < 0.4 ? 'brown' : 'orange';
    elseif ($h < 70) $hue = $l < 0.35 ? 'olive' : 'yellow';
    elseif ($h < 165) $hue = 'green';
    elseif ($h < 195) $hue = 'teal';
    elseif ($h < 255) $hue = 'blue';
    elseif ($h < 290) $hue = 'purple';
    else $hue = 'pink';

    $shade = '';
    if ($hue !== 'brown' && $hue !== 'olive') {
        if ($l >= 0.8) $shade = 'pale ';
        elseif ($l >= 0.62) $shade = 'light ';
        elseif ($l < 0.3) $shade = 'dark ';
    }
    return 'Custom ' . $shade . $hue;
}

// ---------------------------------------------------------------------------
// A design: checking what the builder sends, and reading a saved one back
// ---------------------------------------------------------------------------

// A design with nothing customised.
function cakeDefaultDesign(): array
{
    return [
        'base' => '#FFF4DC', 'accent' => '#E8738A', 'toppings' => [],
        'style' => 'solid', 'base2' => '', 'trim' => 'auto', 'drip' => 'auto', 'board' => 'auto', 'ink' => 'auto',
        'sides' => [], 'side' => 'auto',
        'piping' => 'rosette', 'font' => 'script', 'msg' => [0, 0, 1], 'items' => null,
        'finish2' => '',
        'photo' => null, 'allergens' => [], 'pickup' => null, 'notes' => '',
    ];
}

// Reads a saved design (the cca-Design column). A cake saved without one gets the defaults.
function cakeDecodeDesign(?string $json): array
{
    $saved = $json ? json_decode($json, true) : null;
    return is_array($saved) ? array_merge(cakeDefaultDesign(), $saved) : cakeDefaultDesign();
}

// One line of text typed by a customer: no control characters, no emoji (the database connection
// is 3-byte utf8), single spaces, trimmed.
function kioskCustomCleanText($value): string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    $value = preg_replace('/[\x{0}-\x{1F}\x{7F}\x{10000}-\x{10FFFF}]+/u', ' ', $value) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
}

// True when the text has characters the database connection can't store, such as emoji.
function cakeHasEmoji(string $value): bool
{
    return (bool) preg_match('/[\x{10000}-\x{10FFFF}]/u', $value);
}

// Checks a cake sent by the builder for the base cake $cake (see kioskCustomCake) and returns
// ['quantity' => int, 'message' => string, 'design' => array]. Throws InvalidArgumentException with a
// sentence for the customer when a required choice is missing or wrong; optional extras that are
// not on the lists above quietly fall back to their defaults.
//
// Fields: base-color, accent-color, base2-color, trim-color, side-color, drip-color, board-color,
// ink-color, cake-style, piping, msg-font, side-t1, side-t2, toppings[], message, allergens[], pickup,
// notes, quantity and layout (JSON: {items: [[key,u,v,size]], msg: [dx,dy,size], photo: [id,u,v,size]}).
function kioskCustomReadPost(array $post, array $cake, array $otherFinishes = []): array
{
    $text = static fn(string $key): string => is_string($post[$key] ?? null) ? trim($post[$key]) : '';
    $color = static function (string $key) use ($text): string {
        $value = strtoupper($text($key));
        return cakeIsColor($value) ? $value : 'auto';
    };
    $number = static fn($value, float $min, float $max, float $default): float
        => is_numeric($value) ? round(max($min, min($max, (float) $value)), 3) : $default;

    $quantity = filter_var($post['quantity'] ?? null, FILTER_VALIDATE_INT);
    if ($quantity === false || $quantity === null || $quantity < 1 || $quantity > KIOSK_CUSTOM_MAX_QUANTITY) {
        throw new InvalidArgumentException('Choose a quantity from 1 to ' . KIOSK_CUSTOM_MAX_QUANTITY . ' for a custom cake.');
    }

    $design = cakeDefaultDesign();
    $design['base'] = $color('base-color');
    $design['accent'] = $color('accent-color');
    if ($design['base'] === 'auto' || $design['accent'] === 'auto') {
        throw new InvalidArgumentException('Please choose a cake color and an accent color.');
    }

    $posted = $post['toppings'] ?? [];
    if (!is_array($posted)) {
        throw new InvalidArgumentException('Please choose toppings from the list.');
    }
    $posted = array_values(array_unique(array_filter($posted, 'is_string')));
    if (array_diff($posted, array_keys(cakeToppings())) || count($posted) > KIOSK_CUSTOM_MAX_TOPPINGS) {
        throw new InvalidArgumentException('Please choose up to ' . KIOSK_CUSTOM_MAX_TOPPINGS . ' toppings from the list.');
    }
    // Kept in the menu's order.
    $design['toppings'] = array_values(array_intersect(array_keys(cakeToppings()), $posted));

    // The message is piped onto the cake, so don't quietly save something different from what was typed.
    if (cakeHasEmoji($text('message'))) {
        throw new InvalidArgumentException("Emoji can't be piped onto a cake. Please remove them from the message.");
    }
    $message = kioskCustomCleanText($post['message'] ?? '');
    if (mb_strlen($message) > KIOSK_CUSTOM_MESSAGE_MAX) {
        throw new InvalidArgumentException('The cake message can be up to ' . KIOSK_CUSTOM_MESSAGE_MAX . ' characters.');
    }

    $notes = kioskCustomCleanText($post['notes'] ?? '');
    if (mb_strlen($notes) > KIOSK_CUSTOM_NOTES_MAX) {
        throw new InvalidArgumentException('Notes can be up to ' . KIOSK_CUSTOM_NOTES_MAX . ' characters.');
    }
    $design['notes'] = $notes;

    $pickup = $text('pickup');
    if ($pickup !== '') {
        $parsed = DateTime::createFromFormat('!Y-m-d', $pickup);
        if (!$parsed || $parsed->format('Y-m-d') !== $pickup || $parsed < new DateTime('today')) {
            throw new InvalidArgumentException('The pickup date must be today or later.');
        }
        $design['pickup'] = $pickup;
    }

    // ---- Extras: anything unexpected falls back to its default. ----
    $tiers = (int) $cake['tiers'];
    $style = $text('cake-style');
    $base2 = $color('base2-color');
    if (isset(cakeStyles()[$style]) && $style !== 'solid' && $base2 !== 'auto' && ($style !== 'tiers' || $tiers > 1)) {
        $design['style'] = $style;
        $design['base2'] = $base2;
    }
    // The stand is always white: the builder does not offer a stand color.
    foreach (['trim', 'drip', 'ink', 'side'] as $key) {
        $design[$key] = $color($key . '-color');
    }
    if (!in_array('chocolate_drip', $design['toppings'], true)) $design['drip'] = 'auto';
    if ($message === '') $design['ink'] = 'auto';

    // One side design per tier; a cake with plain sides all round stores none.
    $sides = [];
    for ($i = 1; $i <= $tiers; $i++) {
        $key = $text('side-t' . $i);
        $sides[] = isset(cakeSideDesigns()[$key]) ? $key : 'none';
    }
    $design['sides'] = array_diff($sides, ['none']) ? $sides : [];
    if (!$design['sides']) $design['side'] = 'auto';

    // Two-tier cakes: the upper tier may have another finish this size is sold in. It is for the
    // bakers and the picture; the cake is charged for the finish that was chosen for it.
    if ($tiers > 1 && in_array($text('finish2'), $otherFinishes, true)) $design['finish2'] = $text('finish2');
    if (isset(cakePipingStyles()[$text('piping')])) $design['piping'] = $text('piping');
    if (isset(cakeFonts()[$text('msg-font')])) $design['font'] = $text('msg-font');
    if (is_array($post['allergens'] ?? null)) {
        $design['allergens'] = array_values(array_intersect(
            array_keys(cakeAllergens()),
            array_filter($post['allergens'], 'is_string')
        ));
    }

    $layout = json_decode($text('layout'), true);
    if (is_array($layout)) {
        $photo = $layout['photo'] ?? null;
        if (is_array($photo) && is_string($photo[0] ?? null) && cakePhotoFile($photo[0]) !== null) {
            $design['photo'] = [$photo[0], $number($photo[1] ?? 0, -1, 1, 0), $number($photo[2] ?? 0, -1, 1, 0), $number($photo[3] ?? 1, 0.6, 1.6, 1)];
        }
        $msg = $layout['msg'] ?? null;
        if (is_array($msg)) {
            $design['msg'] = [$number($msg[0] ?? 0, -1, 1, 0), $number($msg[1] ?? 0, -1, 1, 0), $number($msg[2] ?? 1, 0.6, 1.6, 1)];
        }
        if (is_array($layout['items'] ?? null)) {
            $items = [];
            $counts = [];
            foreach ($layout['items'] as $item) {
                if (!is_array($item) || !is_string($item[0] ?? null)) continue;
                $key = $item[0];
                if (!in_array($key, CAKE_PIECE_KEYS, true) || !in_array($key, $design['toppings'], true)) continue;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                if ($counts[$key] > CAKE_MAX_PIECES_EACH) continue;
                $items[] = [$key, $number($item[1] ?? 0, -1, 1, 0), $number($item[2] ?? 0, -1, 1, 0), $number($item[3] ?? 1, 0.6, 1.6, 1)];
            }
            $design['items'] = $items;
        }
    }

    return ['quantity' => $quantity, 'message' => $message, 'design' => $design];
}

// ---------------------------------------------------------------------------
// A design as text (the readable columns of m13.7, the cart, the ticket and the staff pages)
// ---------------------------------------------------------------------------

// "Blush Pink cake, Rose accents", "Blush Pink to Lavender ombre, Rose accents" or
// "Blush Pink and Lavender tiers, Rose accents".
function kioskCustomColorText(array $design): string
{
    $base = cakeColorName((string) $design['base'], cakeBaseColors());
    $base2 = cakeColorName((string) $design['base2'], cakeBaseColors());
    if ($design['style'] === 'ombre') {
        $cake = $base . ' to ' . $base2 . ' ombre';
    } elseif ($design['style'] === 'tiers') {
        $cake = $base . ' and ' . $base2 . ' tiers';
    } else {
        $cake = $base . ' cake';
    }
    return $cake . ', ' . cakeColorName((string) $design['accent'], cakeAccentColors()) . ' accents';
}

// "Plain", "Stripes", "Stripes (both tiers)" or "Bottom tier: Stripes · Top tier: Plain".
function kioskCustomSideText(array $design): string
{
    $sides = array_values((array) $design['sides']);
    if (!array_diff($sides, ['none'])) return 'Plain';
    $names = array_map(static fn($key) => cakeSideDesigns()[$key][0] ?? 'Plain', $sides);
    if (count($names) < 2) return $names[0];
    if ($names[0] === $names[1]) return $names[0] . ' (both tiers)';
    return 'Bottom tier: ' . $names[0] . ' · Top tier: ' . $names[1];
}

// "Strawberries ×3, Sprinkles, Photo on top", or '' for a cake without toppings.
function kioskCustomToppingText(array $design): string
{
    $counts = [];
    foreach ((array) ($design['items'] ?? []) as $item) {
        $counts[$item[0]] = ($counts[$item[0]] ?? 0) + 1;
    }
    $parts = [];
    foreach ((array) $design['toppings'] as $key) {
        $label = cakeToppings()[$key] ?? null;
        if ($label === null) continue;
        $parts[] = isset($counts[$key]) ? $label . ' ×' . $counts[$key] : $label;
    }
    if ($design['photo']) $parts[] = 'Photo on top';
    return implode(', ', $parts);
}

// The rest of a design as label => text, after Color, Side, Toppings and Message: only what the
// customer changed or asked for. $finish is the cake's foundation ("Buttercream"), $message its text.
function kioskCustomExtraDetails(array $design, string $finish, string $message): array
{
    $details = [];
    $finish2 = (string) ($design['finish2'] ?? '');
    if ($finish2 !== '') $details['Upper tier finish'] = $finish2;
    // The border is piped when any tier is buttercream.
    if ((stripos($finish, 'butter') !== false || stripos($finish2, 'butter') !== false) && $design['piping'] !== 'rosette') {
        $details['Top border'] = cakePipingStyles()[$design['piping']] ?? 'Rosettes';
    }
    if ($message !== '') {
        $details['Lettering'] = cakeFonts()[$design['font']][0] ?? 'Classic Script';
    }
    $others = [];
    foreach ([
        'trim' => ['piping & trim', cakeAccentColors()],
        'side' => ['side design', cakeAccentColors()],
        'drip' => ['drip', cakeDripColors()],
        'ink' => ['message', cakeInkColors()],
    ] as $key => [$what, $palette]) {
        if (cakeIsColor((string) $design[$key])) {
            $others[] = cakeColorName((string) $design[$key], $palette) . ' ' . $what;
        }
    }
    if ($others) $details['Other colors'] = implode(', ', $others);
    if ($design['allergens']) {
        $details['Avoid'] = implode(', ', array_intersect_key(cakeAllergens(), array_flip((array) $design['allergens'])));
    }
    if ($design['pickup']) {
        $date = DateTime::createFromFormat('!Y-m-d', (string) $design['pickup']);
        $details['Pickup'] = $date ? $date->format('M j, Y (D)') : (string) $design['pickup'];
    }
    if ((string) $design['notes'] !== '') $details['Notes'] = (string) $design['notes'];
    return $details;
}

// What cakedraw.js needs to draw a saved cake (see cpreview.php). $cake comes from kioskCustomCake().
function kioskCustomPreview(array $cake, array $design, string $message): array
{
    $photoId = $design['photo'] ? (string) $design['photo'][0] : '';
    return $cake + [
        'message' => $message,
        'design' => $design,
        // The photo printed on top, if the customer added one and the file is still there.
        'photoUrl' => $photoId !== '' && cakePhotoFile($photoId) !== null ? CAKE_PHOTO_URL . $photoId . '.jpg' : null,
    ];
}
