<?php
require_once __DIR__ . '/../invtest/db.php';
require_once __DIR__ . '/../invtest/cake_options.php';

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

if (!isset($_SESSION['kiosk_cart']) || !is_array($_SESSION['kiosk_cart'])) {
    $_SESSION['kiosk_cart'] = [];
}
if (!isset($_SESSION['kiosk_cart_csrf'])) {
    $_SESSION['kiosk_cart_csrf'] = bin2hex(random_bytes(32));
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

            $variantType = trim((string) ($variant['recvar-Type'] ?? ''));
            $productName = trim((string) $variant['rec-Name']);
            if ($variantType !== '') {
                $productName .= ' - ' . $variantType;
            }
            $lineId = bin2hex(random_bytes(8));
            $_SESSION['kiosk_cart'][$lineId] = [
                'line_id' => $lineId,
                'variant_id' => $variantId,
                'product_id' => (string) $variant['recvar-Id'],
                'product_name' => $productName,
                'unit_price' => (string) $variant['cfv-Price'],
                'quantity' => $quantity,
            ];
            $_SESSION['kiosk_cart_message'] = 'Added to My Orders.';
            $redirect = 'cart.php';
        } elseif ($action === 'set_quantity') {
            $lineId = $_POST['line_id'] ?? '';
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
            if (!is_string($lineId) || !preg_match('/^[a-f0-9]{16}$/', $lineId)
                || $quantity === false || $quantity < 1 || $quantity > 999999
                || !isset($_SESSION['kiosk_cart'][$lineId])) {
                throw new InvalidArgumentException('Enter a valid quantity for an item in your cart.');
            }
            if (($_SESSION['kiosk_cart'][$lineId]['type'] ?? 'standard') === 'custom' && $quantity > CAKE_MAX_QUANTITY) {
                throw new InvalidArgumentException('A custom cake can be ordered up to ' . CAKE_MAX_QUANTITY . ' at a time.');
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

            $items = [];
            $totalCents = 0;
            foreach ($cart as $entry) {
                $quantity = (int) ($entry['quantity'] ?? 0);

                // A custom cake from the Cake Builder: no price yet (staff confirm it at the Kiosk Counter).
                if (($entry['type'] ?? 'standard') === 'custom') {
                    $custom = $entry['custom'] ?? null;
                    $customVariant = is_array($custom) ? (string) ($custom['recvar'] ?? '') : '';
                    if ($customVariant === '' || $quantity < 1 || $quantity > CAKE_MAX_QUANTITY) {
                        throw new InvalidArgumentException('Your custom cake is incomplete. Please remove it and design it again.');
                    }
                    $customCheck = $conn->prepare(
                        'SELECT 1 FROM `m222-recipe_variant3` WHERE `recvar-Id` = ? LIMIT 1'
                    );
                    $customCheck->bind_param('s', $customVariant);
                    $customCheck->execute();
                    $customExists = (bool) $customCheck->get_result()->fetch_row();
                    $customCheck->close();
                    if (!$customExists) {
                        throw new InvalidArgumentException('A custom cake size in your cart is no longer available.');
                    }
                    $items[] = [
                        'product_id' => $customVariant,
                        'product_name' => mb_substr((string) ($entry['product_name'] ?? 'Custom Cake'), 0, 255),
                        'quantity' => $quantity,
                        'unit_price' => '0.00',
                        'line_total' => '0.00',
                        'custom' => $custom,
                    ];
                    continue;
                }

                $variantId = (int) ($entry['variant_id'] ?? 0);
                if ($variantId < 1 || $quantity < 1) {
                    throw new InvalidArgumentException('Your cart contains an invalid item. Please review it.');
                }

                $variant = kioskCartVariant($conn, $variantId);
                if (!$variant) {
                    throw new InvalidArgumentException('A cake size in your cart is no longer available.');
                }

                $unitPriceCents = (int) round((float) $variant['cfv-Price'] * 100);
                if ($unitPriceCents < 0 || ($unitPriceCents > 0 && $quantity > intdiv(9999999999, $unitPriceCents))) {
                    throw new InvalidArgumentException('A cart item exceeds the supported order amount.');
                }
                $lineTotalCents = $unitPriceCents * $quantity;
                if ($totalCents > 9999999999 - $lineTotalCents) {
                    throw new InvalidArgumentException('The cart exceeds the supported order amount.');
                }
                $totalCents += $lineTotalCents;

                $variantType = trim((string) ($variant['recvar-Type'] ?? ''));
                $productName = trim((string) $variant['rec-Name']);
                if ($variantType !== '') {
                    $productName .= ' - ' . $variantType;
                }
                $items[] = [
                    'product_id' => (string) $variant['recvar-Id'],
                    'product_name' => $productName,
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
                     (`kcm-OrderTicketNo`, `kcm-OrderAmountDue`, `kcm-OrderStatus`)
                     VALUES (?, ?, ?)'
                );
                $orderStatement->bind_param('iss', $ticketNo, $amountDue, $orderStatus);
                $orderStatement->execute();
                $orderId = (int) $conn->insert_id;
                $orderStatement->close();

                $itemStatement = $conn->prepare(
                    'INSERT INTO `m14.2-kioskcart_item`
                     (`kcm-OrderId`, `kci-ProductId`, `kci-ProductName`, `kci-Quantity`,
                      `kci-UnitPrice`, `kci-LineTotal`)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $customStatement = $conn->prepare(
                    'INSERT INTO `m14.4-kioskcart_customcake`
                     (`kci-ItemId`, `recvar-Id`, `kcc-BatchName`, `kcc-BaseColor`, `kcc-AccentColor`,
                      `kcc-Toppings`, `kcc-Message`, `kcc-CustomerName`, `kcc-PickupDate`, `kcc-Notes`, `kcc-Design`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                foreach ($items as $item) {
                    $itemStatement->bind_param(
                        'ississ',
                        $orderId,
                        $item['product_id'],
                        $item['product_name'],
                        $item['quantity'],
                        $item['unit_price'],
                        $item['line_total']
                    );
                    $itemStatement->execute();

                    if (isset($item['custom'])) {
                        // The design is kept with the order; it goes to the production queue once paid.
                        $itemId = (int) $conn->insert_id;
                        $custom = $item['custom'];
                        $batchName = (string) ($custom['batch_name'] ?? '');
                        $baseColor = (string) ($custom['base'] ?? '');
                        $accentColor = (string) ($custom['accent'] ?? '');
                        $toppingList = (string) ($custom['toppings'] ?? '');
                        $message = (string) ($custom['message'] ?? '');
                        $customer = isset($custom['customer']) ? (string) $custom['customer'] : null;
                        $pickup = isset($custom['pickup']) ? (string) $custom['pickup'] : null;
                        $notes = isset($custom['notes']) ? (string) $custom['notes'] : null;
                        $design = isset($custom['design']) ? (string) $custom['design'] : null;
                        $customStatement->bind_param(
                            'issssssssss',
                            $itemId,
                            $item['product_id'],
                            $batchName,
                            $baseColor,
                            $accentColor,
                            $toppingList,
                            $message,
                            $customer,
                            $pickup,
                            $notes,
                            $design
                        );
                        $customStatement->execute();
                    }
                }
                $itemStatement->close();
                $customStatement->close();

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
$cartHasCustom = false;
$loadError = '';
try {
    foreach ($_SESSION['kiosk_cart'] as $entry) {
        if (($entry['type'] ?? 'standard') === 'custom') {
            $quantity = max(1, (int) ($entry['quantity'] ?? 1));
            $custom = is_array($entry['custom'] ?? null) ? $entry['custom'] : [];
            $details = [];
            if (($custom['message'] ?? '') !== '') {
                $details[] = 'Message: "' . $custom['message'] . '"';
            }
            if (($custom['base'] ?? '') !== '') {
                $details[] = 'Colors: ' . cakeColorName((string) $custom['base'])
                    . ' & ' . cakeColorName((string) ($custom['accent'] ?? ''), true);
            }
            $toppingLabels = array_map(
                static fn($topping) => is_array($topping) ? (string) $topping[0] : (string) $topping,
                array_values(cakeToppingLabels((string) ($custom['toppings'] ?? '')))
            );
            if ($toppingLabels !== []) {
                $details[] = 'Toppings: ' . implode(', ', $toppingLabels);
            }
            if (!empty($custom['pickup'])) {
                $details[] = 'Pickup: ' . date('M j, Y', strtotime((string) $custom['pickup']));
            }
            $cartItems[] = [
                'line_id' => (string) ($entry['line_id'] ?? ''),
                'variant_id' => 0,
                'product_name' => (string) ($entry['product_name'] ?? 'Custom Cake'),
                'quantity' => $quantity,
                'unit_price_cents' => 0,
                'line_total_cents' => 0,
                'available' => true,
                'custom' => true,
                'max_quantity' => CAKE_MAX_QUANTITY,
                'details' => $details,
            ];
            $cartQuantity += $quantity;
            $cartHasCustom = true;
            continue;
        }

        $variantId = (int) ($entry['variant_id'] ?? 0);
        $variant = $variantId > 0 ? kioskCartVariant($conn, $variantId) : null;
        if (!$variant) {
            $cartIsValid = false;
            $loadError = 'A cake size in your cart is no longer available. Remove it to continue.';
            $quantity = max(1, (int) ($entry['quantity'] ?? 1));
            $unitPriceCents = (int) round((float) ($entry['unit_price'] ?? 0) * 100);
            $cartItems[] = [
                'line_id' => (string) ($entry['line_id'] ?? ''),
                'variant_id' => $variantId,
                'product_name' => (string) ($entry['product_name'] ?? 'Unavailable cake size'),
                'quantity' => $quantity,
                'unit_price_cents' => $unitPriceCents,
                'line_total_cents' => $unitPriceCents * $quantity,
                'available' => false,
            ];
            $cartTotalCents += $unitPriceCents * $quantity;
            $cartQuantity += $quantity;
            continue;
        }

        $quantity = (int) ($entry['quantity'] ?? 0);
        $unitPriceCents = (int) round((float) $variant['cfv-Price'] * 100);
        $lineTotalCents = $unitPriceCents * $quantity;
        $variantType = trim((string) ($variant['recvar-Type'] ?? ''));
        $productName = trim((string) $variant['rec-Name']);
        if ($variantType !== '') {
            $productName .= ' - ' . $variantType;
        }
        $cartItems[] = [
            'line_id' => (string) ($entry['line_id'] ?? ''),
            'variant_id' => $variantId,
            'product_name' => $productName,
            'quantity' => $quantity,
            'unit_price_cents' => $unitPriceCents,
            'line_total_cents' => $lineTotalCents,
            'available' => true,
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | My Orders</title>
    <link rel="stylesheet" href="assets/kiosk.css?v=4">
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
                            <h2><?= kioskCartEscape($item['product_name']) ?></h2>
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
                                    <button type="submit" aria-label="Increase quantity" <?= $item['quantity'] >= ($item['max_quantity'] ?? 999999) ? 'disabled' : '' ?>>+</button>
                                </form>
                            </div>
                        </div>
                        <?php if (!$item['available']): ?>
                            <p class="kiosk-cart-message--error">This cake size is no longer available.</p>
                        <?php endif; ?>
                        <?php if (!empty($item['custom'])): ?>
                            <?php if ($item['details'] !== []): ?>
                                <ul class="kiosk-cart-item__details">
                                    <?php foreach ($item['details'] as $detail): ?>
                                        <li><?= kioskCartEscape($detail) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <div class="kiosk-cart-item__prices">
                                <p class="kiosk-cart-item__quote"><span>Price:</span><strong>To be confirmed at the counter</strong></p>
                            </div>
                        <?php else: ?>
                        <div class="kiosk-cart-item__prices">
                            <p><span>Base Price:</span><strong>₱<?= number_format($item['unit_price_cents'] / 100, 2) ?></strong></p>
                            <p><span>Line Total:</span><strong>₱<?= number_format($item['line_total_cents'] / 100, 2) ?></strong></p>
                        </div>
                        <?php endif; ?>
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
            <?php if ($cartHasCustom): ?>
                <p class="kiosk-cart-summary__note">Custom cake prices are added by our staff at the counter before you pay.</p>
            <?php endif; ?>
        </section>
        <footer class="kiosk-cart-actions">
            <a href="4cards.php">Back</a>
            <form method="post" action="cart.php">
                <input type="hidden" name="csrf_token" value="<?= kioskCartEscape($csrfToken) ?>">
                <input type="hidden" name="action" value="checkout">
                <button type="submit" <?= $cartItems === [] || !$cartIsValid ? 'disabled' : '' ?>>Proceed To Checkout</button>
            </form>
        </footer>
    </main>
    <script src="assets/idle.js?v=1"></script>
</body>
</html>