<?php
require_once __DIR__ . '/../../invtest/db.php';
require_once __DIR__ . '/../../invtest/cake_options.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function kioskCounterEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function kioskCounterCentsToDecimal(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

// Locks a kiosk order that is still waiting for payment (or throws if it isn't).
function kioskCounterLockPendingOrder(mysqli $conn, int $orderId): array
{
    $statement = $conn->prepare(
        'SELECT `kcm-OrderId`, `kcm-OrderTicketNo`, `kcm-OrderStatus`
         FROM `m14-kioskcart_master`
         WHERE `kcm-OrderId` = ?
         FOR UPDATE'
    );
    $statement->bind_param('i', $orderId);
    $statement->execute();
    $order = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!$order || (string) $order['kcm-OrderStatus'] !== 'Payment Pending') {
        throw new InvalidArgumentException('This order is no longer waiting for payment.');
    }
    return $order;
}

// Sets the order's amount due to the sum of its lines (keeping the original order date).
function kioskCounterRecalculate(mysqli $conn, int $orderId): void
{
    $totalStatement = $conn->prepare(
        'SELECT COALESCE(SUM(`kci-LineTotal`), 0) AS `amount_due`
         FROM `m14.2-kioskcart_item`
         WHERE `kcm-OrderId` = ?'
    );
    $totalStatement->bind_param('i', $orderId);
    $totalStatement->execute();
    $amountDue = (string) $totalStatement->get_result()->fetch_assoc()['amount_due'];
    $totalStatement->close();
    if ((int) round((float) $amountDue * 100) > 9999999999) {
        throw new InvalidArgumentException('The order exceeds the supported total amount.');
    }
    $masterUpdate = $conn->prepare(
        'UPDATE `m14-kioskcart_master`
         SET `kcm-OrderAmountDue` = ?, `kcm-OrderDate` = `kcm-OrderDate`
         WHERE `kcm-OrderId` = ? AND `kcm-OrderStatus` = ?'
    );
    $pendingStatus = 'Payment Pending';
    $masterUpdate->bind_param('sis', $amountDue, $orderId, $pendingStatus);
    $masterUpdate->execute();
    $masterUpdate->close();
}

// Adds a paid kiosk custom cake to the production queue, the same two rows the staff Cake Builder
// (invtest/cakebuilder.php) saves: a Pending batch in m3-production_batch and its design in
// m3.1-custom_cake_design. Runs inside the caller's transaction. Returns the new batch id.
function kioskCounterSendToProduction(mysqli $conn, array $custom): int
{
    $variantId = (string) $custom['recvar-Id'];
    $batchName = (string) $custom['kcc-BatchName'];
    $quantity = (int) $custom['kci-Quantity'];
    $status = 'Pending';
    $insert = $conn->prepare('INSERT INTO `m3-production_batch` (`recvar-Id`, `prodbatch-Name`, `prodbatch-Qty`, `prodbatch-Status`) VALUES (?, ?, ?, ?)');
    $insert->bind_param('ssis', $variantId, $batchName, $quantity, $status);
    $insert->execute();
    $batchId = (int) $conn->insert_id;
    $insert->close();

    $baseColor = (string) $custom['kcc-BaseColor'];
    $accentColor = (string) $custom['kcc-AccentColor'];
    $toppings = (string) $custom['kcc-Toppings'];
    $message = (string) $custom['kcc-Message'];
    $customer = $custom['kcc-CustomerName'] !== null ? (string) $custom['kcc-CustomerName'] : null;
    $pickup = $custom['kcc-PickupDate'] !== null ? (string) $custom['kcc-PickupDate'] : null;
    $notes = $custom['kcc-Notes'] !== null ? (string) $custom['kcc-Notes'] : null;
    $design = $custom['kcc-Design'] !== null ? (string) $custom['kcc-Design'] : null;
    $designInsert = $conn->prepare(
        'INSERT INTO `m3.1-custom_cake_design`
         (`prodbatch-Id`, `ccd-BaseColor`, `ccd-AccentColor`, `ccd-Toppings`, `ccd-Message`, `ccd-CustomerName`, `ccd-PickupDate`, `ccd-Notes`, `ccd-Design`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $designInsert->bind_param('issssssss', $batchId, $baseColor, $accentColor, $toppings, $message, $customer, $pickup, $notes, $design);
    $designInsert->execute();
    $designInsert->close();

    return $batchId;
}

if (!isset($_SESSION['kiosk_counter_csrf'])) {
    $_SESSION['kiosk_counter_csrf'] = bin2hex(random_bytes(32));
}

$counterError = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $transactionStarted = false;
    $lockName = '';
    try {
        $csrfToken = $_POST['csrf_token'] ?? '';
        if (!is_string($csrfToken) || !hash_equals($_SESSION['kiosk_counter_csrf'], $csrfToken)) {
            throw new InvalidArgumentException('Your counter request expired. Please try again.');
        }

        $action = (string) ($_POST['action'] ?? 'quantity');
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        if ($orderId === false || $orderId < 1) {
            throw new InvalidArgumentException('Select a valid order.');
        }

        if ($action === 'pay') {
            // ---------- Complete the payment ----------
            $paymentMode = (string) ($_POST['payment_mode'] ?? '');
            if (!in_array($paymentMode, ['Cash', 'E-Wallet', 'Bank'], true)) {
                throw new InvalidArgumentException('Choose a payment mode.');
            }
            $referenceNo = trim((string) ($_POST['reference_no'] ?? ''));
            if ($paymentMode !== 'Cash' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-\/]{2,49}$/', $referenceNo)) {
                throw new InvalidArgumentException('Enter the reference number of the ' . $paymentMode . ' payment.');
            }

            // One invoice number at a time (KS-YYYYMMDD-001, KS-YYYYMMDD-002, ... per day).
            $dayResult = $conn->query("SELECT DATE_FORMAT(CURDATE(), '%Y%m%d') AS invoice_day");
            $invoiceDay = (string) $dayResult->fetch_assoc()['invoice_day'];
            $lockName = 'kiosk_invoice_' . $invoiceDay;
            $lockStatement = $conn->prepare('SELECT GET_LOCK(?, 10) AS lock_acquired');
            $lockStatement->bind_param('s', $lockName);
            $lockStatement->execute();
            $lockAcquired = (int) ($lockStatement->get_result()->fetch_assoc()['lock_acquired'] ?? 0) === 1;
            $lockStatement->close();
            if (!$lockAcquired) {
                $lockName = '';
                throw new RuntimeException('The counter is busy. Please try again.');
            }

            $conn->begin_transaction();
            $transactionStarted = true;
            $order = kioskCounterLockPendingOrder($conn, $orderId);

            $itemStatement = $conn->prepare(
                'SELECT i.`kci-ItemId`, i.`kci-Quantity`, i.`kci-UnitPrice`,
                        c.`kcc-Id`, c.`recvar-Id`, c.`kcc-BatchName`, c.`kcc-BaseColor`, c.`kcc-AccentColor`,
                        c.`kcc-Toppings`, c.`kcc-Message`, c.`kcc-CustomerName`, c.`kcc-PickupDate`,
                        c.`kcc-Notes`, c.`kcc-Design`, c.`kcc-PriceConfirmed`, c.`prodbatch-Id`
                 FROM `m14.2-kioskcart_item` i
                 LEFT JOIN `m14.4-kioskcart_customcake` c ON c.`kci-ItemId` = i.`kci-ItemId`
                 WHERE i.`kcm-OrderId` = ?
                 ORDER BY i.`kci-ItemId`
                 FOR UPDATE'
            );
            $itemStatement->bind_param('i', $orderId);
            $itemStatement->execute();
            $payItems = $itemStatement->get_result()->fetch_all(MYSQLI_ASSOC);
            $itemStatement->close();
            if ($payItems === []) {
                throw new InvalidArgumentException('This order has no items.');
            }

            $amountDueCents = 0;
            foreach ($payItems as $payItem) {
                if ($payItem['kcc-Id'] !== null && (int) $payItem['kcc-PriceConfirmed'] !== 1) {
                    throw new InvalidArgumentException('Set the price of every custom cake before payment.');
                }
                $amountDueCents += (int) round((float) $payItem['kci-UnitPrice'] * 100) * (int) $payItem['kci-Quantity'];
            }
            if ($amountDueCents <= 0) {
                throw new InvalidArgumentException('The amount due must be more than ₱0.00.');
            }

            if ($paymentMode === 'Cash') {
                $tenderedInput = trim((string) ($_POST['amount_tendered'] ?? ''));
                if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $tenderedInput)) {
                    throw new InvalidArgumentException('Enter the cash amount received.');
                }
                $tenderedCents = (int) round((float) $tenderedInput * 100);
                if ($tenderedCents < $amountDueCents) {
                    throw new InvalidArgumentException('The cash received is less than the amount due.');
                }
                $referenceNo = '';
            } else {
                $tenderedCents = $amountDueCents;
            }
            $changeCents = $tenderedCents - $amountDueCents;

            $sequenceStatement = $conn->prepare(
                "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`ktm-InvoiceNo`, '-', -1) AS UNSIGNED)), 0) AS last_sequence
                 FROM `m14.3-kiosktransaction_master`
                 WHERE `ktm-InvoiceNo` LIKE CONCAT('KS-', ?, '-%')"
            );
            $sequenceStatement->bind_param('s', $invoiceDay);
            $sequenceStatement->execute();
            $sequence = (int) $sequenceStatement->get_result()->fetch_assoc()['last_sequence'] + 1;
            $sequenceStatement->close();
            $invoiceNo = sprintf('KS-%s-%03d', $invoiceDay, $sequence);

            $amountDue = kioskCounterCentsToDecimal($amountDueCents);
            $amountTendered = kioskCounterCentsToDecimal($tenderedCents);
            $change = kioskCounterCentsToDecimal($changeCents);
            $paidStatus = 'Completed';
            $transactionStatement = $conn->prepare(
                'INSERT INTO `m14.3-kiosktransaction_master`
                 (`kcm-OrderId`, `ktm-InvoiceNo`, `ktm-AmountDue`, `ktm-AmountTendered`, `ktm-Change`,
                  `ktm-PaymentMode`, `ktm-ReferenceNo`, `ktm-Status`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $transactionStatement->bind_param(
                'isssssss',
                $orderId,
                $invoiceNo,
                $amountDue,
                $amountTendered,
                $change,
                $paymentMode,
                $referenceNo,
                $paidStatus
            );
            $transactionStatement->execute();
            $transactionStatement->close();

            // Paid custom cakes go to the production queue, saved exactly like the staff Cake Builder saves them.
            $sentToProduction = 0;
            foreach ($payItems as $payItem) {
                if ($payItem['kcc-Id'] === null || $payItem['prodbatch-Id'] !== null) {
                    continue;
                }
                $batchId = kioskCounterSendToProduction($conn, $payItem);
                $linkStatement = $conn->prepare(
                    'UPDATE `m14.4-kioskcart_customcake` SET `prodbatch-Id` = ? WHERE `kcc-Id` = ?'
                );
                $customId = (int) $payItem['kcc-Id'];
                $linkStatement->bind_param('ii', $batchId, $customId);
                $linkStatement->execute();
                $linkStatement->close();
                $sentToProduction++;
            }

            $orderUpdate = $conn->prepare(
                "UPDATE `m14-kioskcart_master`
                 SET `kcm-OrderStatus` = 'Paid', `kcm-OrderAmountDue` = ?, `kcm-OrderDate` = `kcm-OrderDate`
                 WHERE `kcm-OrderId` = ? AND `kcm-OrderStatus` = 'Payment Pending'"
            );
            $orderUpdate->bind_param('si', $amountDue, $orderId);
            $orderUpdate->execute();
            $orderUpdate->close();

            $conn->commit();
            $transactionStarted = false;

            $success = 'Order #' . (int) $order['kcm-OrderTicketNo'] . ' paid (' . $paymentMode . '). Invoice ' . $invoiceNo . '.';
            if ($paymentMode === 'Cash') {
                $success .= ' Change: ₱' . number_format($changeCents / 100, 2) . '.';
            }
            if ($sentToProduction > 0) {
                $success .= ' ' . $sentToProduction . ' custom cake' . ($sentToProduction > 1 ? 's were' : ' was') . ' sent to the production queue.';
            }
            $_SESSION['kiosk_counter_success'] = $success;
            $orderId = 0; // Back to the list: the order is no longer pending.
        } elseif ($action === 'set_price') {
            // ---------- Staff set the price of a custom cake ----------
            $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
            $priceInput = trim((string) ($_POST['unit_price'] ?? ''));
            if ($itemId === false || $itemId < 1) {
                throw new InvalidArgumentException('Select a custom cake to price.');
            }
            if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $priceInput) || (float) $priceInput <= 0) {
                throw new InvalidArgumentException('Enter a price greater than ₱0.00 (for example 1250 or 1250.50).');
            }

            $conn->begin_transaction();
            $transactionStarted = true;
            kioskCounterLockPendingOrder($conn, $orderId);

            $customStatement = $conn->prepare(
                'SELECT i.`kci-Quantity`, c.`kcc-Id`
                 FROM `m14.2-kioskcart_item` i
                 INNER JOIN `m14.4-kioskcart_customcake` c ON c.`kci-ItemId` = i.`kci-ItemId`
                 WHERE i.`kci-ItemId` = ? AND i.`kcm-OrderId` = ? AND c.`prodbatch-Id` IS NULL
                 FOR UPDATE'
            );
            $customStatement->bind_param('ii', $itemId, $orderId);
            $customStatement->execute();
            $customItem = $customStatement->get_result()->fetch_assoc();
            $customStatement->close();
            if (!$customItem) {
                throw new InvalidArgumentException('That custom cake is not part of this order.');
            }

            $unitPriceCents = (int) round((float) $priceInput * 100);
            $unitPrice = kioskCounterCentsToDecimal($unitPriceCents);
            $lineTotal = kioskCounterCentsToDecimal($unitPriceCents * (int) $customItem['kci-Quantity']);
            $priceUpdate = $conn->prepare(
                'UPDATE `m14.2-kioskcart_item`
                 SET `kci-UnitPrice` = ?, `kci-LineTotal` = ?
                 WHERE `kci-ItemId` = ? AND `kcm-OrderId` = ?'
            );
            $priceUpdate->bind_param('ssii', $unitPrice, $lineTotal, $itemId, $orderId);
            $priceUpdate->execute();
            $priceUpdate->close();

            $confirmStatement = $conn->prepare(
                'UPDATE `m14.4-kioskcart_customcake` SET `kcc-PriceConfirmed` = 1 WHERE `kcc-Id` = ?'
            );
            $customId = (int) $customItem['kcc-Id'];
            $confirmStatement->bind_param('i', $customId);
            $confirmStatement->execute();
            $confirmStatement->close();

            kioskCounterRecalculate($conn, $orderId);
            $conn->commit();
            $transactionStarted = false;
        } else {
            // ---------- Change the quantity of an item ----------
            $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($itemId === false || $itemId < 1
                || $quantity === false || $quantity < 1 || $quantity > 999999) {
                throw new InvalidArgumentException('Enter a valid quantity for the selected order.');
            }

            $conn->begin_transaction();
            $transactionStarted = true;
            kioskCounterLockPendingOrder($conn, $orderId);

            $itemStatement = $conn->prepare(
                'SELECT i.`kci-UnitPrice`, c.`kcc-Id`
                 FROM `m14.2-kioskcart_item` i
                 LEFT JOIN `m14.4-kioskcart_customcake` c ON c.`kci-ItemId` = i.`kci-ItemId`
                 WHERE i.`kci-ItemId` = ? AND i.`kcm-OrderId` = ?
                 FOR UPDATE'
            );
            $itemStatement->bind_param('ii', $itemId, $orderId);
            $itemStatement->execute();
            $item = $itemStatement->get_result()->fetch_assoc();
            $itemStatement->close();
            if (!$item) {
                throw new InvalidArgumentException('The selected item is not part of this order.');
            }
            if ($item['kcc-Id'] !== null && $quantity > CAKE_MAX_QUANTITY) {
                throw new InvalidArgumentException('A custom cake can be ordered up to ' . CAKE_MAX_QUANTITY . ' at a time.');
            }

            $unitPriceCents = (int) round((float) $item['kci-UnitPrice'] * 100);
            if ($unitPriceCents > 0 && $quantity > intdiv(9999999999, $unitPriceCents)) {
                throw new InvalidArgumentException('The item exceeds the supported order amount.');
            }
            $lineTotal = kioskCounterCentsToDecimal($unitPriceCents * $quantity);
            $itemUpdate = $conn->prepare(
                'UPDATE `m14.2-kioskcart_item`
                 SET `kci-Quantity` = ?, `kci-LineTotal` = ?
                 WHERE `kci-ItemId` = ? AND `kcm-OrderId` = ?'
            );
            $itemUpdate->bind_param('isii', $quantity, $lineTotal, $itemId, $orderId);
            $itemUpdate->execute();
            $itemUpdate->close();

            kioskCounterRecalculate($conn, $orderId);
            $conn->commit();
            $transactionStarted = false;
        }
    } catch (InvalidArgumentException $exception) {
        $counterError = $exception->getMessage();
    } catch (RuntimeException $exception) {
        error_log('Kiosk counter error: ' . $exception->getMessage());
        $counterError = $exception instanceof mysqli_sql_exception
            ? 'The order could not be updated. Please try again.'
            : $exception->getMessage();
    }
    if ($transactionStarted) {
        $conn->rollback();
    }
    if ($lockName !== '') {
        $releaseStatement = $conn->prepare('SELECT RELEASE_LOCK(?)');
        $releaseStatement->bind_param('s', $lockName);
        $releaseStatement->execute();
        $releaseStatement->close();
    }

    $redirectOrderId = isset($orderId) && is_int($orderId) && $orderId > 0 ? $orderId : 0;
    if ($counterError !== '') {
        $redirectOrderId = (int) ($_POST['order_id'] ?? 0);
        $_SESSION['kiosk_counter_message'] = $counterError;
    }
    header('Location: kcounter.php' . ($redirectOrderId > 0 ? '?orderId=' . $redirectOrderId : ''));
    exit;
}

if (!empty($_SESSION['kiosk_counter_message'])) {
    $counterError = (string) $_SESSION['kiosk_counter_message'];
    unset($_SESSION['kiosk_counter_message']);
}
$counterSuccess = (string) ($_SESSION['kiosk_counter_success'] ?? '');
unset($_SESSION['kiosk_counter_success']);

$pendingOrders = [];
$selectedOrder = null;
$counterItems = [];
$loadError = '';
$selectedOrderId = filter_var($_GET['orderId'] ?? null, FILTER_VALIDATE_INT);
if ($selectedOrderId === false || $selectedOrderId < 1) {
    $selectedOrderId = null;
}

try {
    $pendingResult = $conn->query(
        "SELECT m.`kcm-OrderId`, m.`kcm-OrderTicketNo`, m.`kcm-OrderDate`,
                m.`kcm-OrderAmountDue`, m.`kcm-OrderStatus`,
                COALESCE(SUM(i.`kci-Quantity`), 0) AS `item_count`,
                COALESCE(SUM(c.`kcc-Id` IS NOT NULL AND c.`kcc-PriceConfirmed` = 0), 0) AS `unpriced_count`
         FROM `m14-kioskcart_master` m
         LEFT JOIN `m14.2-kioskcart_item` i ON i.`kcm-OrderId` = m.`kcm-OrderId`
         LEFT JOIN `m14.4-kioskcart_customcake` c ON c.`kci-ItemId` = i.`kci-ItemId`
         WHERE m.`kcm-OrderStatus` = 'Payment Pending'
         GROUP BY m.`kcm-OrderId`, m.`kcm-OrderTicketNo`, m.`kcm-OrderDate`,
                  m.`kcm-OrderAmountDue`, m.`kcm-OrderStatus`
         ORDER BY m.`kcm-OrderDate` ASC, m.`kcm-OrderTicketNo` ASC"
    );
    while ($row = $pendingResult->fetch_assoc()) {
        $pendingOrders[] = $row;
    }

    if ($selectedOrderId !== null) {
        $orderStatement = $conn->prepare(
            "SELECT `kcm-OrderId`, `kcm-OrderTicketNo`, `kcm-OrderDate`,
                    `kcm-OrderAmountDue`, `kcm-OrderStatus`
             FROM `m14-kioskcart_master`
             WHERE `kcm-OrderId` = ? AND `kcm-OrderStatus` = 'Payment Pending'
             LIMIT 1"
        );
        $orderStatement->bind_param('i', $selectedOrderId);
        $orderStatement->execute();
        $selectedOrder = $orderStatement->get_result()->fetch_assoc();
        $orderStatement->close();

        if ($selectedOrder) {
            $itemStatement = $conn->prepare(
                'SELECT i.`kci-ItemId`, i.`kci-ProductName`, i.`kci-Quantity`,
                        i.`kci-UnitPrice`, i.`kci-LineTotal`,
                        c.`kcc-Id`, c.`kcc-BaseColor`, c.`kcc-AccentColor`, c.`kcc-Toppings`, c.`kcc-Message`,
                        c.`kcc-CustomerName`, c.`kcc-PickupDate`, c.`kcc-Notes`, c.`kcc-PriceConfirmed`
                 FROM `m14.2-kioskcart_item` i
                 LEFT JOIN `m14.4-kioskcart_customcake` c ON c.`kci-ItemId` = i.`kci-ItemId`
                 WHERE i.`kcm-OrderId` = ?
                 ORDER BY i.`kci-ItemId`'
            );
            $itemStatement->bind_param('i', $selectedOrderId);
            $itemStatement->execute();
            $itemResult = $itemStatement->get_result();
            while ($row = $itemResult->fetch_assoc()) {
                $counterItems[] = $row;
            }
            $itemStatement->close();
        }
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Kiosk counter load error: ' . $exception->getMessage());
    $loadError = 'Pending orders could not be loaded.';
}

$csrfToken = (string) $_SESSION['kiosk_counter_csrf'];
$counterTotalCents = 0;
$counterUnpriced = 0;
foreach ($counterItems as $item) {
    if ($item['kcc-Id'] !== null && (int) $item['kcc-PriceConfirmed'] !== 1) {
        $counterUnpriced++;
    }
    $counterTotalCents += (int) round((float) $item['kci-UnitPrice'] * 100) * (int) $item['kci-Quantity'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | Kiosk Counter</title>
    <link rel="stylesheet" href="../assets/kiosk.css?v=5">
    <?php require_once __DIR__ . '/../../assets/brand_head.php'; clBrandHead('kiosk'); ?>
    <style>
        .kiosk-counter-page { width: min(100%, 90rem); margin: 0 auto; padding: 1.5rem; }
        .kiosk-counter-page h1 { margin: 0 0 1rem; }
        .kiosk-counter-layout { display: grid; grid-template-columns: minmax(17rem, .8fr) minmax(0, 1.2fr); gap: 1rem; }
        .kiosk-counter-panel { min-width: 0; padding: 1.25rem; border-radius: 1rem; background: #fff; color: #29211e; }
        .kiosk-counter-panel h2 { margin: 0 0 1rem; }
        .kiosk-pending-list, .kiosk-counter-items { display: grid; gap: .75rem; }
        .kiosk-pending-order { display: grid; gap: .35rem; padding: 1rem; border: 2px solid #eee5e1; border-radius: .75rem; color: #29211e; text-decoration: none; }
        .kiosk-pending-order.is-selected { border-color: #d92323; background: #fff1ec; }
        .kiosk-pending-order strong { color: #d92323; }
        .kiosk-pending-order span { display: flex; justify-content: space-between; gap: .5rem; }
        .kiosk-counter-item { padding: 1rem; border: 1px solid #eee5e1; border-radius: .75rem; }
        .kiosk-counter-item__top, .kiosk-counter-item__prices, .kiosk-counter-total, .kiosk-counter-actions { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
        .kiosk-counter-item__top { font-weight: 700; }
        .kiosk-counter-item__prices { margin-top: .75rem; padding-top: .65rem; border-top: 1px solid #eee5e1; }
        .kiosk-counter-item__prices p, .kiosk-counter-total { margin: 0; }
        .kiosk-counter-item__prices p:last-child { font-weight: 700; }
        .kiosk-counter-quantity { display: flex; align-items: center; gap: .4rem; }
        .kiosk-counter-quantity form { margin: 0; }
        .kiosk-counter-quantity button { width: 2rem; height: 2rem; border: 1px solid #ded4cf; border-radius: 50%; background: #fff; color: #d92323; font-size: 1.1rem; cursor: pointer; }
        .kiosk-counter-quantity button:disabled { color: #9b918d; cursor: not-allowed; }
        .kiosk-counter-total { margin-top: 1rem; padding-top: 1rem; border-top: 2px solid #eee5e1; font-size: 1.15rem; font-weight: 800; }
        .kiosk-counter-actions { margin-top: 1rem; }
        .kiosk-counter-actions button, .kiosk-checkout-dialog button { min-height: 2.8rem; padding: .65rem 1rem; border: 0; border-radius: 999px; background: #d92323; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .kiosk-counter-actions button.secondary, .kiosk-checkout-dialog button.secondary { background: #eee5e1; color: #5b4b45; }
        .kiosk-counter-actions button:disabled, .kiosk-checkout-dialog button:disabled { background: #e9e2df; color: #9b918d; cursor: not-allowed; }
        .kiosk-counter-empty, .kiosk-counter-error { padding: .9rem; border-radius: .65rem; background: #fff1ec; color: #665a54; }
        .kiosk-counter-error { color: #9b3028; }
        .kiosk-checkout-dialog { width: min(38rem, calc(100% - 2rem)); border: 0; border-radius: 1rem; padding: 1.5rem; color: #29211e; }
        .kiosk-checkout-dialog::backdrop { background: rgb(26 37 47 / 55%); }
        .kiosk-payment-modes, .kiosk-dialog-actions { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: 1rem; }
        .kiosk-payment-modes button[aria-pressed="true"] { background: #a51d1d; }
        .kiosk-reference-field { display: grid; gap: .4rem; margin-top: 1rem; }
        .kiosk-reference-field[hidden] { display: none; }
        .kiosk-reference-field input, .kiosk-cash-entry input { min-height: 2.6rem; padding: .5rem .7rem; border: 1px solid #ded4cf; border-radius: .5rem; font: inherit; }
        .kiosk-cash-entry { display: grid; gap: .6rem; margin-top: 1rem; }
        .kiosk-cash-keypad { display: grid; grid-template-columns: repeat(3, 1fr); gap: .4rem; }
        .kiosk-cash-keypad button { background: #f4e8e4; color: #29211e; }
        .kiosk-change { margin: 0; font-weight: 700; }
        .kiosk-counter-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: 1rem; }
        .kiosk-counter-head h1 { margin: 0; }
        .kiosk-counter-head a { display: inline-flex; align-items: center; min-height: 2.6rem; padding: .5rem 1.1rem; border-radius: 999px; background: #fff; box-shadow: inset 0 0 0 2px #e2d8d2; color: #d92323; font-weight: 700; text-decoration: none; }
        .kiosk-counter-success { padding: .9rem; border-radius: .65rem; background: #e9f7ef; color: #1d5e3a; font-weight: 600; }
        .kiosk-counter-tag { display: inline-block; margin-left: .35rem; padding: .1rem .5rem; border-radius: 999px; background: #fde7d9; color: #a5411d; font-size: .75rem; font-weight: 700; vertical-align: middle; }
        .kiosk-pending-order .kiosk-counter-tag { margin: 0; }
        .kiosk-custom-details { margin: .6rem 0 0; padding: .65rem .8rem; border-radius: .6rem; background: #fbf6f3; display: grid; grid-template-columns: max-content 1fr; gap: .25rem .75rem; font-size: .88rem; }
        .kiosk-custom-details dt { color: #665a54; }
        .kiosk-custom-details dd { margin: 0; }
        .kiosk-color-dot { display: inline-block; width: .85rem; height: .85rem; margin-right: .25rem; border: 1px solid #0002; border-radius: 50%; vertical-align: -1px; }
        .kiosk-price-form { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .75rem; }
        .kiosk-price-form label { font-weight: 700; }
        .kiosk-price-form input { width: 9rem; min-height: 2.5rem; padding: .4rem .6rem; border: 1px solid #ded4cf; border-radius: .5rem; font: inherit; }
        .kiosk-price-form button { min-height: 2.5rem; padding: .4rem 1rem; border: 0; border-radius: 999px; background: #d92323; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .kiosk-counter-hint { margin: .75rem 0 0; color: #a5411d; font-size: .9rem; }
        @media (max-width: 760px) { .kiosk-counter-layout { grid-template-columns: 1fr; } }
        @media (max-width: 480px) { .kiosk-counter-page { padding: 1rem .75rem; } .kiosk-counter-panel { padding: 1rem; } .kiosk-counter-item__prices { align-items: flex-start; flex-direction: column; } }
    </style>
</head>
<body>
    <main class="kiosk-counter-page">
        <div class="kiosk-counter-head">
            <h1>Kiosk Counter</h1>
            <a href="/cl-test/postest/counter.php">&larr; Back to POS</a>
        </div>
        <?php if ($counterSuccess !== ''): ?>
            <p class="kiosk-counter-success" role="status"><?= kioskCounterEscape($counterSuccess) ?></p>
        <?php endif; ?>
        <?php if ($counterError !== ''): ?>
            <p class="kiosk-counter-error" role="alert"><?= kioskCounterEscape($counterError) ?></p>
        <?php endif; ?>
        <?php if ($loadError !== ''): ?>
            <p class="kiosk-counter-error" role="alert"><?= kioskCounterEscape($loadError) ?></p>
        <?php endif; ?>

        <div class="kiosk-counter-layout">
            <section class="kiosk-counter-panel" aria-labelledby="pending-orders-heading">
                <h2 id="pending-orders-heading">Pending Cart Orders</h2>
                <div class="kiosk-pending-list">
                    <?php if ($pendingOrders === []): ?>
                        <p class="kiosk-counter-empty">No payment-pending orders.</p>
                    <?php else: ?>
                        <?php foreach ($pendingOrders as $pendingOrder): ?>
                            <?php $pendingId = (int) $pendingOrder['kcm-OrderId']; ?>
                            <a class="kiosk-pending-order<?= $pendingId === $selectedOrderId ? ' is-selected' : '' ?>"
                               href="kcounter.php?orderId=<?= $pendingId ?>">
                                <strong>Order #<?= (int) $pendingOrder['kcm-OrderTicketNo'] ?></strong>
                                <span><span>Date:</span><span><?= kioskCounterEscape(date('Y-m-d h:i A', strtotime((string) $pendingOrder['kcm-OrderDate']))) ?></span></span>
                                <span><span>Total:</span><span>₱<?= kioskCounterEscape(number_format((float) $pendingOrder['kcm-OrderAmountDue'], 2)) ?></span></span>
                                <span><span>Items:</span><span><?= (int) $pendingOrder['item_count'] ?></span></span>
                                <?php if ((int) $pendingOrder['unpriced_count'] > 0): ?>
                                    <span><span class="kiosk-counter-tag">Custom cake needs a price</span></span>
                                <?php endif; ?>
                                <span><span>Status:</span><span><?= kioskCounterEscape((string) $pendingOrder['kcm-OrderStatus']) ?></span></span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="kiosk-counter-panel" aria-labelledby="counter-cart-heading">
                <h2 id="counter-cart-heading">Counter Cart<?= $selectedOrder ? ' - Order #' . (int) $selectedOrder['kcm-OrderTicketNo'] : '' ?></h2>
                <div class="kiosk-counter-items" id="counter-items">
                    <?php if (!$selectedOrder): ?>
                        <p class="kiosk-counter-empty">Select a pending order to review it.</p>
                    <?php elseif ($counterItems === []): ?>
                        <p class="kiosk-counter-empty">This order has no items.</p>
                    <?php else: ?>
                        <?php foreach ($counterItems as $item): ?>
                            <?php
                            $itemQuantity = (int) $item['kci-Quantity'];
                            $unitPriceCents = (int) round((float) $item['kci-UnitPrice'] * 100);
                            $lineTotalCents = $unitPriceCents * $itemQuantity;
                            ?>
                            <article class="kiosk-counter-item">
                                <div class="kiosk-counter-item__top">
                                    <?php $isCustom = $item['kcc-Id'] !== null; $isPriced = !$isCustom || (int) $item['kcc-PriceConfirmed'] === 1; ?>
                                    <span><?= kioskCounterEscape((string) $item['kci-ProductName']) ?><?php if ($isCustom && !$isPriced): ?> <span class="kiosk-counter-tag">Needs price</span><?php endif; ?></span>
                                    <div class="kiosk-counter-quantity" aria-label="Quantity">
                                        <form method="post" action="kcounter.php">
                                            <input type="hidden" name="csrf_token" value="<?= kioskCounterEscape($csrfToken) ?>">
                                            <input type="hidden" name="order_id" value="<?= (int) $selectedOrder['kcm-OrderId'] ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item['kci-ItemId'] ?>">
                                            <input type="hidden" name="quantity" value="<?= $itemQuantity - 1 ?>">
                                            <button type="submit" aria-label="Decrease quantity" <?= $itemQuantity <= 1 ? 'disabled' : '' ?>>−</button>
                                        </form>
                                        <output><?= $itemQuantity ?></output>
                                        <form method="post" action="kcounter.php">
                                            <input type="hidden" name="csrf_token" value="<?= kioskCounterEscape($csrfToken) ?>">
                                            <input type="hidden" name="order_id" value="<?= (int) $selectedOrder['kcm-OrderId'] ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item['kci-ItemId'] ?>">
                                            <input type="hidden" name="quantity" value="<?= $itemQuantity + 1 ?>">
                                            <button type="submit" aria-label="Increase quantity" <?= $itemQuantity >= ($isCustom ? CAKE_MAX_QUANTITY : 999999) ? 'disabled' : '' ?>>+</button>
                                        </form>
                                    </div>
                                </div>
                                <?php if ($isCustom): ?>
                                    <?php
                                    $customToppings = array_map(
                                        static fn($topping) => is_array($topping) ? (string) $topping[0] : (string) $topping,
                                        array_values(cakeToppingLabels((string) $item['kcc-Toppings']))
                                    );
                                    ?>
                                    <dl class="kiosk-custom-details">
                                        <dt>Colors</dt>
                                        <dd>
                                            <span class="kiosk-color-dot" style="background: <?= kioskCounterEscape((string) $item['kcc-BaseColor']) ?>"></span><?= kioskCounterEscape(cakeColorName((string) $item['kcc-BaseColor'])) ?>,
                                            <span class="kiosk-color-dot" style="background: <?= kioskCounterEscape((string) $item['kcc-AccentColor']) ?>"></span><?= kioskCounterEscape(cakeColorName((string) $item['kcc-AccentColor'], true)) ?>
                                        </dd>
                                        <dt>Toppings</dt><dd><?= $customToppings !== [] ? kioskCounterEscape(implode(', ', $customToppings)) : 'None' ?></dd>
                                        <dt>Message</dt><dd><?= (string) $item['kcc-Message'] !== '' ? '"' . kioskCounterEscape((string) $item['kcc-Message']) . '"' : 'None' ?></dd>
                                        <?php if ($item['kcc-CustomerName'] !== null): ?><dt>Name</dt><dd><?= kioskCounterEscape((string) $item['kcc-CustomerName']) ?></dd><?php endif; ?>
                                        <?php if ($item['kcc-PickupDate'] !== null): ?><dt>Pickup</dt><dd><?= kioskCounterEscape(date('M j, Y', strtotime((string) $item['kcc-PickupDate']))) ?></dd><?php endif; ?>
                                        <?php if ($item['kcc-Notes'] !== null): ?><dt>Notes</dt><dd><?= nl2br(kioskCounterEscape((string) $item['kcc-Notes'])) ?></dd><?php endif; ?>
                                    </dl>
                                    <form class="kiosk-price-form" method="post" action="kcounter.php">
                                        <input type="hidden" name="csrf_token" value="<?= kioskCounterEscape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="set_price">
                                        <input type="hidden" name="order_id" value="<?= (int) $selectedOrder['kcm-OrderId'] ?>">
                                        <input type="hidden" name="item_id" value="<?= (int) $item['kci-ItemId'] ?>">
                                        <label for="price-<?= (int) $item['kci-ItemId'] ?>">Price per cake ₱</label>
                                        <input id="price-<?= (int) $item['kci-ItemId'] ?>" name="unit_price" type="text" inputmode="decimal" autocomplete="off"
                                               pattern="\d{1,8}(\.\d{1,2})?" required placeholder="0.00"
                                               value="<?= $isPriced ? kioskCounterEscape(number_format($unitPriceCents / 100, 2, '.', '')) : '' ?>">
                                        <button type="submit"><?= $isPriced ? 'Update price' : 'Set price' ?></button>
                                    </form>
                                <?php endif; ?>
                                <div class="kiosk-counter-item__prices">
                                    <p>Base Price: <?= $isPriced ? '₱' . number_format($unitPriceCents / 100, 2) : 'Not set yet' ?></p>
                                    <p>Line Total: <?= $isPriced ? '₱' . number_format($lineTotalCents / 100, 2) : '-' ?></p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <p class="kiosk-counter-total"><span>Total Amount Due:</span><span>₱<?= number_format($counterTotalCents / 100, 2) ?></span></p>
                <div class="kiosk-counter-actions">
                    <button class="secondary" id="cancel-counter-cart" type="button" <?= !$selectedOrder ? 'disabled' : '' ?>>Cancel</button>
                    <button id="open-counter-checkout" type="button" <?= !$selectedOrder || $counterItems === [] || $counterUnpriced > 0 || $counterTotalCents <= 0 ? 'disabled' : '' ?>>Checkout</button>
                </div>
                <?php if ($selectedOrder && $counterUnpriced > 0): ?>
                    <p class="kiosk-counter-hint">Set the price of each custom cake to enable checkout.</p>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <dialog class="kiosk-checkout-dialog" id="counter-checkout-dialog" aria-labelledby="counter-checkout-heading">
        <form method="post" action="kcounter.php" id="counter-checkout-form">
        <input type="hidden" name="csrf_token" value="<?= kioskCounterEscape($csrfToken) ?>">
        <input type="hidden" name="action" value="pay">
        <input type="hidden" name="order_id" value="<?= $selectedOrder ? (int) $selectedOrder['kcm-OrderId'] : 0 ?>">
        <input type="hidden" name="payment_mode" id="payment-mode" value="Cash">
        <h2 id="counter-checkout-heading">Checkout<?= $selectedOrder ? ' - Order #' . (int) $selectedOrder['kcm-OrderTicketNo'] : '' ?></h2>
        <p><strong>Total Amount Due:</strong> ₱<?= number_format($counterTotalCents / 100, 2) ?></p>
        <div class="kiosk-payment-modes" role="group" aria-label="Payment mode">
            <button type="button" data-payment-mode="Cash" aria-pressed="true">Cash</button>
            <button class="secondary" type="button" data-payment-mode="E-Wallet" aria-pressed="false">E-Wallet</button>
            <button class="secondary" type="button" data-payment-mode="Bank" aria-pressed="false">Bank</button>
        </div>
        <div class="kiosk-cash-entry" id="cash-entry">
            <label for="amount-tendered">Amount Tendered</label>
            <input id="amount-tendered" name="amount_tendered" type="text" inputmode="decimal" autocomplete="off" placeholder="0.00">
            <p class="kiosk-change">Change: <span id="counter-change">₱0.00</span></p>
            <div class="kiosk-cash-keypad" id="cash-keypad" aria-label="Amount keypad">
                <?php for ($digit = 1; $digit <= 9; $digit++): ?>
                    <button type="button" data-cash-key="<?= $digit ?>"><?= $digit ?></button>
                <?php endfor; ?>
                <button type="button" data-cash-key=".">.</button>
                <button type="button" data-cash-key="0">0</button>
                <button type="button" data-cash-backspace aria-label="Backspace">⌫</button>
            </div>
        </div>
        <div class="kiosk-reference-field" id="reference-field" hidden>
            <label for="payment-reference">Reference No.</label>
            <input id="payment-reference" name="reference_no" type="text" maxlength="50" autocomplete="off">
        </div>
        <div class="kiosk-dialog-actions">
            <button class="secondary" type="button" id="close-counter-checkout">Close</button>
            <button type="submit" id="complete-counter-checkout" disabled>Complete Transaction</button>
        </div>
        </form>
    </dialog>

    <script>
        const checkoutDialog = document.getElementById('counter-checkout-dialog');
        const checkoutButton = document.getElementById('open-counter-checkout');
        const amountInput = document.getElementById('amount-tendered');
        const amountDueCents = <?= $counterTotalCents ?>;

        checkoutButton.addEventListener('click', () => checkoutDialog.showModal());
        document.getElementById('close-counter-checkout').addEventListener('click', () => checkoutDialog.close());

        document.querySelectorAll('[data-payment-mode]').forEach((button) => {
            button.addEventListener('click', () => {
                const isCash = button.dataset.paymentMode === 'Cash';
                document.querySelectorAll('[data-payment-mode]').forEach((modeButton) => {
                    const selected = modeButton === button;
                    modeButton.setAttribute('aria-pressed', selected ? 'true' : 'false');
                    modeButton.classList.toggle('secondary', !selected);
                });
                document.getElementById('cash-entry').hidden = !isCash;
                document.getElementById('reference-field').hidden = isCash;
                document.getElementById('payment-mode').value = button.dataset.paymentMode;
                updateCompleteButton();
            });
        });

        const referenceInput = document.getElementById('payment-reference');
        const completeButton = document.getElementById('complete-counter-checkout');
        function updateCompleteButton() {
            const mode = document.getElementById('payment-mode').value;
            if (mode === 'Cash') {
                const tenderedCents = parseCents(amountInput.value.trim());
                completeButton.disabled = amountDueCents <= 0 || tenderedCents === null || tenderedCents < amountDueCents;
            } else {
                completeButton.disabled = amountDueCents <= 0 || referenceInput.value.trim().length < 3;
            }
        }
        referenceInput.addEventListener('input', updateCompleteButton);
        document.getElementById('counter-checkout-form').addEventListener('submit', () => {
            completeButton.disabled = true;
            completeButton.textContent = 'Saving...';
        });

        function parseCents(value) {
            if (!/^\d+(?:\.\d{1,2})?$/.test(value)) return null;
            const parts = value.split('.');
            return Number(parts[0]) * 100 + Number((parts[1] || '').padEnd(2, '0'));
        }

        function updateChange() {
            const tenderedCents = parseCents(amountInput.value.trim());
            const change = tenderedCents === null ? 0 : Math.max(0, tenderedCents - amountDueCents);
            document.getElementById('counter-change').textContent =
                '₱' + (change / 100).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }

        amountInput.addEventListener('input', () => { updateChange(); updateCompleteButton(); });
        document.getElementById('cash-keypad').addEventListener('click', (event) => {
            const button = event.target.closest('button');
            if (!button) return;
            if (button.hasAttribute('data-cash-backspace')) {
                amountInput.value = amountInput.value.slice(0, -1);
            } else {
                const key = button.dataset.cashKey;
                if (key === '.' && amountInput.value.includes('.')) return;
                if (amountInput.value.includes('.') && amountInput.value.split('.')[1].length >= 2) return;
                amountInput.value += key;
            }
            amountInput.dispatchEvent(new Event('input'));
        });

        document.getElementById('cancel-counter-cart').addEventListener('click', () => {
            document.getElementById('counter-items').replaceChildren(
                Object.assign(document.createElement('p'), {
                    className: 'kiosk-counter-empty',
                    textContent: 'Counter cart cleared. Select the order again to reload it.'
                })
            );
            document.querySelector('.kiosk-counter-total span:last-child').textContent = '₱0.00';
            document.getElementById('open-counter-checkout').disabled = true;
            document.getElementById('cancel-counter-cart').disabled = true;
        });
    </script>
</body>
</html>