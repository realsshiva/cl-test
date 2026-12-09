<?php
require_once __DIR__ . '/../invtest/db.php';
require_once __DIR__ . '/custom/coptions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function kioskCartEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function kioskCentsToDecimal(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function kioskCartVariant(mysqli $conn, int $variantId): ?array
{
    $statement = $conn->prepare(
        'SELECT v.`cfv-Id`, v.`recvar-Id`, v.`cfv-Price`,
                r.`rec-Name`, rv.`recvar-Type`
         FROM `m13.3-cakefamily_variant` v
         INNER JOIN `m13.2-cakefamily_item` i ON i.`cfi-Id` = v.`cfi-Id`
         INNER JOIN `m22-recipe_master` r ON r.`rec-Id` = i.`rec-Id`
         LEFT JOIN `m222-recipe_variant3` rv ON rv.`recvar-Id` = v.`recvar-Id`
         WHERE v.`cfv-Id` = ?
         LIMIT 1'
    );
    $statement->bind_param('i', $variantId);
    $statement->execute();
    $variant = $statement->get_result()->fetch_assoc();
    $statement->close();

    return $variant ?: null;
}

// The name of a standard cake line: "<cake> - <size>".
function kioskCartStandardName(array $variant): string
{
    $variantType = trim((string) ($variant['recvar-Type'] ?? ''));
    $productName = trim((string) $variant['rec-Name']);
    if ($variantType !== '') {
        $productName .= ' - ' . $variantType;
    }
    return $productName;
}

// One line of text typed by a customer: no control characters, single spaces, trimmed.
function kioskCartCleanText($value): string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
}

// What the customer designed for a custom cake line, as readable lines for the cart.
function kioskCartCustomDetails(array $entry): array
{
    $design = array_merge(cakeDefaultDesign(), (array) ($entry['design'] ?? []));
    $message = (string) ($entry['message'] ?? '');
    [, $finish] = kioskCustomSplitVariant((string) ($entry['variant_name'] ?? ''));

    $lines = [
        'Color' => kioskCustomColorText($design),
        'Side design' => kioskCustomSideText($design),
        'Toppings' => kioskCustomToppingText($design),
        'Message' => $message !== '' ? '"' . $message . '"' : '',
    ] + kioskCustomExtraDetails($design, $finish, $message);

    $details = [];
    foreach ($lines as $label => $value) {
        if ($value !== '') {
            $details[] = $label . ': ' . $value;
        }
    }
    return $details;
}

// The client's details from the checkout modal. Returns [name, contact, address, error].
function kioskCartClientDetails(array $post): array
{
    $name = kioskCartCleanText($post['client_name'] ?? '');
    $contactTyped = kioskCartCleanText($post['client_contact'] ?? '');
    $address = kioskCartCleanText($post['client_address'] ?? '');
    // 0917 123 4567, 0917-123-4567 and +63 (917) 123 4567 are all fine: only the digits are kept.
    $contact = preg_replace('/[\s\-().]+/', '', $contactTyped) ?? '';

    $error = '';
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || !preg_match('/\p{L}/u', $name)) {
        $error = 'Please enter your name (2 to 100 characters).';
    } elseif (!preg_match('/^(09\d{9}|\+639\d{9})$/', $contact)) {
        $error = 'Please enter a valid mobile number, like 0917 123 4567 or +63 917 123 4567.';
    } elseif (mb_strlen($address) < 5 || mb_strlen($address) > 255) {
        $error = 'Please enter your address (5 to 255 characters).';
    }

    // On an error the customer gets back exactly what they typed.
    return [$name, $error === '' ? $contact : $contactTyped, $address, $error];
}

if (!isset($_SESSION['kiosk_cart']) || !is_array($_SESSION['kiosk_cart'])) {
    $_SESSION['kiosk_cart'] = [];
}
if (!isset($_SESSION['kiosk_cart_csrf'])) {
    $_SESSION['kiosk_cart_csrf'] = bin2hex(random_bytes(32));
}
// A custom cake added before the Cake Builder has no design to save: drop it from the cart.
foreach ($_SESSION['kiosk_cart'] as $staleLineId => $staleLine) {
    if (($staleLine['type'] ?? 'standard') === 'custom' && !is_array($staleLine['design'] ?? null)) {
        unset($_SESSION['kiosk_cart'][$staleLineId]);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $redirect = 'cart.php';

    try {
        $csrfToken = $_POST['csrf_token'] ?? '';
        if (!is_string($csrfToken) || !hash_equals($_SESSION['kiosk_cart_csrf'], $csrfToken)) {
            throw new InvalidArgumentException('Your cart request expired. Please try again.');
        }

        $action = $_POST['action'] ?? '';
        if (!is_string($action)) {
            throw new InvalidArgumentException('The cart request is invalid.');
        }

        if ($action === 'add') {
            $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($variantId === false || $variantId < 1 || $quantity === false || $quantity < 1 || $quantity > 999999) {
                throw new InvalidArgumentException('Choose a valid cake size and quantity.');
            }

            $variant = kioskCartVariant($conn, $variantId);
            if (!$variant) {
                throw new InvalidArgumentException('That cake size is no longer available.');
            }

            // The same cake and size already in the cart: add to that line instead of a duplicate line.
            foreach ($_SESSION['kiosk_cart'] as $existingLineId => $existingLine) {
                if (($existingLine['type'] ?? 'standard') === 'standard'
                    && (int) ($existingLine['variant_id'] ?? 0) === $variantId) {
                    $_SESSION['kiosk_cart'][$existingLineId]['quantity'] =
                        min(999999, (int) ($existingLine['quantity'] ?? 0) + $quantity);
                    $_SESSION['kiosk_cart_message'] = 'Added to My Orders.';
                    header('Location: cart.php');
                    exit;
                }
            }

            $lineId = bin2hex(random_bytes(8));
            $_SESSION['kiosk_cart'][$lineId] = [
                'line_id' => $lineId,
                'variant_id' => $variantId,
                'product_id' => (string) $variant['recvar-Id'],
                'product_name' => kioskCartStandardName($variant),
                'unit_price' => (string) $variant['cfv-Price'],
                'quantity' => $quantity,
            ];
            $_SESSION['kiosk_cart_message'] = 'Added to My Orders.';
            $redirect = 'cart.php';
        } elseif ($action === 'add_custom') {
            // A cake from the "Design Your Own" Cake Builder (custom/custom.php). Every design is
            // its own line: two custom cakes are never merged, even when they look the same.
            $variantId = filter_var($_POST['ccv_id'] ?? null, FILTER_VALIDATE_INT);
            if ($variantId === false || $variantId === null || $variantId < 1) {
                throw new InvalidArgumentException('Choose a valid custom cake size.');
            }
            $variant = kioskCustomVariant($conn, $variantId);
            if (!$variant) {
                throw new InvalidArgumentException('That custom cake size is not available.');
            }

            try {
                $custom = kioskCustomReadPost(
                    $_POST,
                    kioskCustomCake((string) $variant['rec-Id'], (string) $variant['ccf-Name'], (string) $variant['ccv-variant']),
                    kioskCustomOtherFinishes($conn, $variant)
                );
            } catch (InvalidArgumentException $exception) {
                // Back to the builder with the design as it was sent and what is wrong with it.
                $_SESSION['kiosk_custom_flash'] = [
                    'ccv_id' => $variantId,
                    'post' => array_diff_key($_POST, ['csrf_token' => 1, 'action' => 1]),
                    'error' => $exception->getMessage(),
                ];
                header('Location: custom/custom.php');
                exit;
            }

            $lineId = bin2hex(random_bytes(8));
            $_SESSION['kiosk_cart'][$lineId] = [
                'line_id' => $lineId,
                'type' => 'custom',
                'ccv_id' => $variantId,
                'product_id' => (string) $variant['recvar-Id'],
                'product_name' => kioskCustomProductName($variant),
                'variant_name' => (string) $variant['ccv-variant'],
                'unit_price' => (string) $variant['ccv-Price'],
                'quantity' => $custom['quantity'],
                'message' => $custom['message'],
                'design' => $custom['design'],
            ];
            $_SESSION['kiosk_cart_message'] = 'Your custom cake was added to My Orders.';
            $redirect = 'cart.php';
        } elseif ($action === 'set_quantity') {
            $lineId = $_POST['line_id'] ?? '';
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
            if (!is_string($lineId) || !preg_match('/^[a-f0-9]{16}$/', $lineId)
                || $quantity === false || $quantity < 1 || $quantity > 999999
                || !isset($_SESSION['kiosk_cart'][$lineId])) {
                throw new InvalidArgumentException('Enter a valid quantity for an item in your cart.');
            }
            if (($_SESSION['kiosk_cart'][$lineId]['type'] ?? 'standard') === 'custom'
                && $quantity > KIOSK_CUSTOM_MAX_QUANTITY) {
                throw new InvalidArgumentException('A custom cake can be ordered up to ' . KIOSK_CUSTOM_MAX_QUANTITY . ' at a time.');
            }
            $_SESSION['kiosk_cart'][$lineId]['quantity'] = $quantity;
        } elseif ($action === 'remove') {
            $lineId = $_POST['line_id'] ?? '';
            if (!is_string($lineId) || !preg_match('/^[a-f0-9]{16}$/', $lineId)
                || !isset($_SESSION['kiosk_cart'][$lineId])) {
                throw new InvalidArgumentException('That item is not in your cart.');
            }
            unset($_SESSION['kiosk_cart'][$lineId]);
        } elseif ($action === 'checkout') {
            $cart = $_SESSION['kiosk_cart'];
            if ($cart === []) {
                throw new InvalidArgumentException('Your cart is empty.');
            }

            // The last step at the kiosk: who the order is for (name, contact number, address).
            [$clientName, $clientContact, $clientAddress, $clientError] = kioskCartClientDetails($_POST);
            if ($clientError !== '') {
                // Shown once, on the next page load, with the modal open again (see below).
                $_SESSION['kiosk_client_flash'] = [
                    'name' => mb_substr($clientName, 0, 100),
                    'contact' => mb_substr($clientContact, 0, 30),
                    'address' => mb_substr($clientAddress, 0, 255),
                    'error' => $clientError,
                ];
                header('Location: cart.php');
                exit;
            }

            $items = [];
            $customItems = [];
            $totalCents = 0;
            foreach ($cart as $entry) {
                $isCustom = ($entry['type'] ?? 'standard') === 'custom';
                $quantity = (int) ($entry['quantity'] ?? 0);
                $variantId = (int) ($entry[$isCustom ? 'ccv_id' : 'variant_id'] ?? 0);
                if ($variantId < 1 || $quantity < 1 || ($isCustom && $quantity > KIOSK_CUSTOM_MAX_QUANTITY)) {
                    throw new InvalidArgumentException('Your cart contains an invalid item. Please review it.');
                }

                // Prices are read again here, so the order is saved at the current price.
                $variant = $isCustom ? kioskCustomVariant($conn, $variantId) : kioskCartVariant($conn, $variantId);
                if (!$variant) {
                    throw new InvalidArgumentException('A cake size in your cart is no longer available.');
                }

                $unitPriceCents = (int) round((float) $variant[$isCustom ? 'ccv-Price' : 'cfv-Price'] * 100);
                if ($unitPriceCents < 0 || ($unitPriceCents > 0 && $quantity > intdiv(9999999999, $unitPriceCents))) {
                    throw new InvalidArgumentException('A cart item exceeds the supported order amount.');
                }
                $lineTotalCents = $unitPriceCents * $quantity;
                if ($totalCents > 9999999999 - $lineTotalCents) {
                    throw new InvalidArgumentException('The cart exceeds the supported order amount.');
                }
                $totalCents += $lineTotalCents;

                if ($isCustom) {
                    // The readable columns are written from the design, so they always agree with it.
                    $design = array_merge(cakeDefaultDesign(), (array) ($entry['design'] ?? []));
                    $customItems[] = [
                        'product_id' => (string) $variant['recvar-Id'],
                        'product_name' => kioskCustomProductName($variant),
                        'side' => mb_substr(kioskCustomSideText($design), 0, 100),
                        'color' => mb_substr(kioskCustomColorText($design), 0, 100),
                        'toppings' => mb_substr(kioskCustomToppingText($design), 0, 100),
                        'message' => mb_substr((string) ($entry['message'] ?? ''), 0, 255),
                        'design' => json_encode($design, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'quantity' => $quantity,
                        'unit_price' => kioskCentsToDecimal($unitPriceCents),
                        'line_total' => kioskCentsToDecimal($lineTotalCents),
                    ];
                    continue;
                }

                $items[] = [
                    'product_id' => (string) $variant['recvar-Id'],
                    'product_name' => kioskCartStandardName($variant),
                    'quantity' => $quantity,
                    'unit_price' => kioskCentsToDecimal($unitPriceCents),
                    'line_total' => kioskCentsToDecimal($lineTotalCents),
                ];
            }

            $dayResult = $conn->query("SELECT DATE_FORMAT(CURDATE(), '%Y%m%d') AS ticket_day");
            $ticketDay = (string) $dayResult->fetch_assoc()['ticket_day'];
            $lockName = 'kiosk_ticket_' . $ticketDay;
            $lockStatement = $conn->prepare('SELECT GET_LOCK(?, 10) AS lock_acquired');
            $lockStatement->bind_param('s', $lockName);
            $lockStatement->execute();
            $lockAcquired = (int) ($lockStatement->get_result()->fetch_assoc()['lock_acquired'] ?? 0) === 1;
            $lockStatement->close();
            if (!$lockAcquired) {
                throw new RuntimeException('Could not reserve an order ticket number. Please try again.');
            }

            $transactionStarted = false;
            try {
                $conn->begin_transaction();
                $transactionStarted = true;

                $sequenceResult = $conn->query(
                    'SELECT COALESCE(MAX(`kcm-OrderTicketNo`), 0) AS last_ticket
                     FROM `m14-kioskcart_master`
                     WHERE DATE(`kcm-OrderDate`) = CURDATE()'
                );
                $ticketNo = (int) $sequenceResult->fetch_assoc()['last_ticket'] + 1;
                $amountDue = kioskCentsToDecimal($totalCents);
                $orderStatus = 'Payment Pending';
                $orderStatement = $conn->prepare(
                    'INSERT INTO `m14-kioskcart_master`
                     (`kcm-OrderTicketNo`, `kcm-OrderAmountDue`, `kcm-OrderStatus`,
                      `kcm-ClientName`, `kcm-ClientContact`, `kcm-ClientAddress`)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $orderStatement->bind_param(
                    'isssss',
                    $ticketNo,
                    $amountDue,
                    $orderStatus,
                    $clientName,
                    $clientContact,
                    $clientAddress
                );
                $orderStatement->execute();
                $orderId = (int) $conn->insert_id;
                $orderStatement->close();

                if ($items !== []) {
                    $itemStatement = $conn->prepare(
                        'INSERT INTO `m14.2-kioskcart_item`
                         (`kcm-OrderId`, `kci-ProductId`, `kci-ProductName`, `kci-Quantity`,
                          `kci-UnitPrice`, `kci-LineTotal`,
                          `kci-ClientName`, `kci-ClientContact`, `kci-ClientAddress`)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    foreach ($items as $item) {
                        $itemStatement->bind_param(
                            'ississsss',
                            $orderId,
                            $item['product_id'],
                            $item['product_name'],
                            $item['quantity'],
                            $item['unit_price'],
                            $item['line_total'],
                            $clientName,
                            $clientContact,
                            $clientAddress
                        );
                        $itemStatement->execute();
                    }
                    $itemStatement->close();
                }

                // Custom cakes: the design goes in m13.7 (readable text plus the full design as JSON),
                // the cart line that points to it in m14.6.
                if ($customItems !== []) {
                    $additionStatement = $conn->prepare(
                        'INSERT INTO `m13.7-custom_cake_addition`
                         (`cca-Product-Id`, `cca-ProductName`, `cca-side`, `cca-Color`, `cca-Toppings`, `cca-Message`,
                          `cca-Design`)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    $customStatement = $conn->prepare(
                        'INSERT INTO `m14.6-kcustom_cart_item`
                         (`kcm-OrderId`, `cca-Id`, `kcc-Qty`, `kcc-UnitPrice`, `kcc-LineTotal`)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    foreach ($customItems as $item) {
                        $additionStatement->bind_param(
                            'sssssss',
                            $item['product_id'],
                            $item['product_name'],
                            $item['side'],
                            $item['color'],
                            $item['toppings'],
                            $item['message'],
                            $item['design']
                        );
                        $additionStatement->execute();
                        $additionId = (int) $conn->insert_id;

                        $customStatement->bind_param(
                            'iiiss',
                            $orderId,
                            $additionId,
                            $item['quantity'],
                            $item['unit_price'],
                            $item['line_total']
                        );
                        $customStatement->execute();
                    }
                    $additionStatement->close();
                    $customStatement->close();
                }

                $conn->commit();
                $transactionStarted = false;
                $_SESSION['kiosk_cart'] = [];
                $redirect = 'ticket.php?orderId=' . $orderId;
            } catch (Throwable $exception) {
                if ($transactionStarted) {
                    $conn->rollback();
                }
                throw $exception;
            } finally {
                $releaseStatement = $conn->prepare('SELECT RELEASE_LOCK(?)');
                $releaseStatement->bind_param('s', $lockName);
                $releaseStatement->execute();
                $releaseStatement->close();
            }
        } else {
            throw new InvalidArgumentException('The cart action is not supported.');
        }
    } catch (InvalidArgumentException $exception) {
        $_SESSION['kiosk_cart_message'] = $exception->getMessage();
    } catch (mysqli_sql_exception $exception) {
        error_log('Kiosk cart database error: ' . $exception->getMessage());
        $_SESSION['kiosk_cart_message'] = 'Your order could not be saved. Please try again.';
    } catch (RuntimeException $exception) {
        error_log('Kiosk cart order error: ' . $exception->getMessage());
        $_SESSION['kiosk_cart_message'] = $exception->getMessage();
    }

    header('Location: ' . $redirect);
    exit;
}

$cartItems = [];
$cartTotalCents = 0;
$cartQuantity = 0;
$cartIsValid = true;
$loadError = '';
try {
    foreach ($_SESSION['kiosk_cart'] as $entry) {
        $isCustom = ($entry['type'] ?? 'standard') === 'custom';
        $variantId = (int) ($entry[$isCustom ? 'ccv_id' : 'variant_id'] ?? 0);
        $variant = null;
        if ($variantId > 0) {
            $variant = $isCustom ? kioskCustomVariant($conn, $variantId) : kioskCartVariant($conn, $variantId);
        }
        $details = $isCustom ? kioskCartCustomDetails($entry) : [];
        $maxQuantity = $isCustom ? KIOSK_CUSTOM_MAX_QUANTITY : 999999;

        if (!$variant) {
            $cartIsValid = false;
            $loadError = 'A cake size in your cart is no longer available. Remove it to continue.';
            $quantity = max(1, (int) ($entry['quantity'] ?? 1));
            $unitPriceCents = (int) round((float) ($entry['unit_price'] ?? 0) * 100);
            $cartItems[] = [
                'line_id' => (string) ($entry['line_id'] ?? ''),
                'product_name' => (string) ($entry['product_name'] ?? 'Unavailable cake size'),
                'quantity' => $quantity,
                'unit_price_cents' => $unitPriceCents,
                'line_total_cents' => $unitPriceCents * $quantity,
                'available' => false,
                'custom' => $isCustom,
                'details' => $details,
                'max_quantity' => $maxQuantity,
            ];
            $cartTotalCents += $unitPriceCents * $quantity;
            $cartQuantity += $quantity;
            continue;
        }

        $quantity = (int) ($entry['quantity'] ?? 0);
        $unitPriceCents = (int) round((float) $variant[$isCustom ? 'ccv-Price' : 'cfv-Price'] * 100);
        $lineTotalCents = $unitPriceCents * $quantity;
        $cartItems[] = [
            'line_id' => (string) ($entry['line_id'] ?? ''),
            'product_name' => $isCustom ? kioskCustomProductName($variant) : kioskCartStandardName($variant),
            'quantity' => $quantity,
            'unit_price_cents' => $unitPriceCents,
            'line_total_cents' => $lineTotalCents,
            'available' => true,
            'custom' => $isCustom,
            'details' => $details,
            'max_quantity' => $maxQuantity,
        ];
        $cartTotalCents += $lineTotalCents;
        $cartQuantity += $quantity;
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Kiosk cart load error: ' . $exception->getMessage());
    $loadError = 'Your cart could not be loaded. Please try again.';
    $cartIsValid = false;
}

$cartMessage = (string) ($_SESSION['kiosk_cart_message'] ?? '');
unset($_SESSION['kiosk_cart_message']);
$csrfToken = (string) $_SESSION['kiosk_cart_csrf'];

// Client details that failed the check a moment ago: shown once, then forgotten, so the
// next customer at this kiosk never sees them.
$clientFlash = isset($_SESSION['kiosk_client_flash']) && is_array($_SESSION['kiosk_client_flash'])
    ? $_SESSION['kiosk_client_flash']
    : [];
unset($_SESSION['kiosk_client_flash']);
$clientError = (string) ($clientFlash['error'] ?? '');
$canCheckout = $cartItems !== [] && $cartIsValid;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | My Orders</title>
    <link rel="stylesheet" href="assets/kiosk.css?v=6">
    <?php require_once __DIR__ . '/../assets/brand_head.php'; clBrandHead('kiosk'); ?>
</head>
<body>
    <main class="kiosk-cart-page">
        <header class="kiosk-cart-page__header">
            <h1>My Orders</h1>
            <a href="4cards.php">Back to Kiosk</a>
        </header>

        <?php if ($cartMessage !== ''): ?>
            <p class="kiosk-cart-message" role="status"><?= kioskCartEscape($cartMessage) ?></p>
        <?php endif; ?>
        <?php if ($loadError !== ''): ?>
            <p class="kiosk-cart-message kiosk-cart-message--error" role="alert"><?= kioskCartEscape($loadError) ?></p>
        <?php endif; ?>

        <?php if ($cartItems === []): ?>
            <p class="kiosk-cart-empty">Your cart is empty.</p>
        <?php else: ?>
            <section class="kiosk-cart-items" aria-label="Order items">
                <?php foreach ($cartItems as $item): ?>
                    <article class="kiosk-cart-item">
                        <div class="kiosk-cart-item__top">
                            <h2>
                                <?= kioskCartEscape($item['product_name']) ?>
                                <?php if ($item['custom']): ?>
                                    <span class="kiosk-cart-item__tag">Custom design</span>
                                <?php endif; ?>
                            </h2>
                            <div class="kiosk-cart-quantity" aria-label="Quantity">
                                <form method="post" action="cart.php">
                                    <input type="hidden" name="csrf_token" value="<?= kioskCartEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="set_quantity">
                                    <input type="hidden" name="line_id" value="<?= kioskCartEscape($item['line_id']) ?>">
                                    <input type="hidden" name="quantity" value="<?= (int) $item['quantity'] - 1 ?>">
                                    <button type="submit" aria-label="Decrease quantity" <?= $item['quantity'] <= 1 ? 'disabled' : '' ?>>−</button>
                                </form>
                                <output><?= (int) $item['quantity'] ?></output>
                                <form method="post" action="cart.php">
                                    <input type="hidden" name="csrf_token" value="<?= kioskCartEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="set_quantity">
                                    <input type="hidden" name="line_id" value="<?= kioskCartEscape($item['line_id']) ?>">
                                    <input type="hidden" name="quantity" value="<?= (int) $item['quantity'] + 1 ?>">
                                    <button type="submit" aria-label="Increase quantity" <?= $item['quantity'] >= $item['max_quantity'] ? 'disabled' : '' ?>>+</button>
                                </form>
                            </div>
                        </div>
                        <?php if (!$item['available']): ?>
                            <p class="kiosk-cart-message--error">This cake size is no longer available.</p>
                        <?php endif; ?>
                        <?php if ($item['details'] !== []): ?>
                            <ul class="kiosk-cart-item__details">
                                <?php foreach ($item['details'] as $detail): ?>
                                    <li><?= kioskCartEscape($detail) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <div class="kiosk-cart-item__prices">
                            <p><span><?= $item['custom'] ? 'Custom Cake Price:' : 'Base Price:' ?></span><strong>₱<?= number_format($item['unit_price_cents'] / 100, 2) ?></strong></p>
                            <p><span>Line Total:</span><strong>₱<?= number_format($item['line_total_cents'] / 100, 2) ?></strong></p>
                        </div>
                        <form method="post" action="cart.php">
                            <input type="hidden" name="csrf_token" value="<?= kioskCartEscape($csrfToken) ?>">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="line_id" value="<?= kioskCartEscape($item['line_id']) ?>">
                            <button class="kiosk-cart-item__remove" type="submit">Remove</button>
                        </form>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="kiosk-cart-summary" aria-label="Order total">
            <p><span>Total Price:</span><strong>₱<?= number_format($cartTotalCents / 100, 2) ?></strong></p>
            <p><span>Items:</span><strong><?= $cartQuantity ?></strong></p>
        </section>
        <footer class="kiosk-cart-actions">
            <a href="4cards.php">Back</a>
            <button type="button" id="checkoutOpen" <?= $canCheckout ? '' : 'disabled' ?>>Proceed To Checkout</button>
        </footer>
    </main>

    <?php if ($canCheckout): ?>
        <!-- The last step: the client's name, contact number and address, saved with the order. -->
        <dialog class="kiosk-client-dialog" id="clientDialog" aria-labelledby="clientDialogTitle" <?= $clientError !== '' ? 'data-open' : '' ?>>
            <form method="post" action="cart.php" id="clientForm">
                <input type="hidden" name="csrf_token" value="<?= kioskCartEscape($csrfToken) ?>">
                <input type="hidden" name="action" value="checkout">
                <header class="kiosk-client-dialog__head">
                    <h2 id="clientDialogTitle">Almost done!</h2>
                    <p>Who is this order for? We use these details to prepare and release your order.</p>
                </header>
                <p class="kiosk-client-dialog__error" id="clientError" role="alert" <?= $clientError === '' ? 'hidden' : '' ?>><?= kioskCartEscape($clientError) ?></p>
                <label class="kiosk-client-field">
                    <span>Name</span>
                    <input type="text" name="client_name" id="clientName" required minlength="2" maxlength="100"
                           autocomplete="off" autocapitalize="words" placeholder="Juan Dela Cruz"
                           value="<?= kioskCartEscape((string) ($clientFlash['name'] ?? '')) ?>">
                </label>
                <label class="kiosk-client-field">
                    <span>Contact number</span>
                    <input type="tel" name="client_contact" id="clientContact" required maxlength="20" inputmode="tel"
                           autocomplete="off" placeholder="0917 123 4567"
                           value="<?= kioskCartEscape((string) ($clientFlash['contact'] ?? '')) ?>">
                    <small>Mobile number, like 0917 123 4567 or +63 917 123 4567</small>
                </label>
                <label class="kiosk-client-field">
                    <span>Address</span>
                    <textarea name="client_address" id="clientAddress" required minlength="5" maxlength="255" rows="3"
                              autocomplete="off" placeholder="House no., street, barangay, city"><?= kioskCartEscape((string) ($clientFlash['address'] ?? '')) ?></textarea>
                </label>
                <p class="kiosk-client-dialog__total"><span>Amount to pay at the counter</span><strong>₱<?= number_format($cartTotalCents / 100, 2) ?></strong></p>
                <footer class="kiosk-client-dialog__actions">
                    <button type="button" class="kiosk-client-dialog__cancel" id="clientCancel">Back to My Orders</button>
                    <button type="submit" class="kiosk-client-dialog__submit">Place Order</button>
                </footer>
            </form>
        </dialog>
        <script>
            (() => {
                const dialog = document.getElementById('clientDialog');
                const form = document.getElementById('clientForm');
                const error = document.getElementById('clientError');
                const contact = document.getElementById('clientContact');

                document.getElementById('checkoutOpen').addEventListener('click', () => dialog.showModal());
                document.getElementById('clientCancel').addEventListener('click', () => dialog.close());
                if (dialog.hasAttribute('data-open')) {
                    dialog.showModal();
                }

                // The same mobile-number check as the server, so a slip is caught before the page reloads.
                form.addEventListener('submit', (event) => {
                    const number = contact.value.replace(/[\s\-().]+/g, '');
                    if (!/^(09\d{9}|\+639\d{9})$/.test(number)) {
                        event.preventDefault();
                        error.textContent = 'Please enter a valid mobile number, like 0917 123 4567 or +63 917 123 4567.';
                        error.hidden = false;
                        contact.focus();
                    }
                });
            })();
        </script>
    <?php endif; ?>
    <script src="assets/idle.js?v=1"></script>
</body>
</html>
