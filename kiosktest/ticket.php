<?php
require_once __DIR__ . '/../invtest/db.php';
require_once __DIR__ . '/custom/coptions.php';

function kioskTicketEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$orderId = filter_var($_GET['orderId'] ?? null, FILTER_VALIDATE_INT);
if ($orderId === false || $orderId < 1) {
    http_response_code(400);
    exit('A valid order is required.');
}

try {
    $statement = $conn->prepare(
        'SELECT `kcm-OrderTicketNo`, `kcm-OrderDate`, `kcm-OrderAmountDue`, `kcm-ClientName`
         FROM `m14-kioskcart_master`
         WHERE `kcm-OrderId` = ?
         LIMIT 1'
    );
    $statement->bind_param('i', $orderId);
    $statement->execute();
    $order = $statement->get_result()->fetch_assoc();
    $statement->close();

    // What was ordered, so the customer and the counter staff can check it.
    $ticketItems = [];
    $itemStatement = $conn->prepare(
        'SELECT i.`kci-ProductName`, i.`kci-Quantity`, i.`kci-LineTotal`
         FROM `m14.2-kioskcart_item` i
         WHERE i.`kcm-OrderId` = ?
         ORDER BY i.`kci-ItemId`'
    );
    $itemStatement->bind_param('i', $orderId);
    $itemStatement->execute();
    $itemResult = $itemStatement->get_result();
    while ($row = $itemResult->fetch_assoc()) {
        $ticketItems[] = [
            'name' => (string) $row['kci-ProductName'],
            'quantity' => (int) $row['kci-Quantity'],
            'line_total' => (float) $row['kci-LineTotal'],
            'details' => '',
        ];
    }
    $itemStatement->close();

    // Custom cakes (Design Your Own): the cart line is in m14.6, its design in m13.7.
    $customStatement = $conn->prepare(
        'SELECT a.`cca-ProductName`, a.`cca-Color`, a.`cca-side`, a.`cca-Toppings`, a.`cca-Message`,
                a.`cca-Design`, c.`kcc-Qty`, c.`kcc-LineTotal`
         FROM `m14.6-kcustom_cart_item` c
         INNER JOIN `m13.7-custom_cake_addition` a ON a.`cca-Id` = c.`cca-Id`
         WHERE c.`kcm-OrderId` = ?
         ORDER BY c.`kcc-Id`'
    );
    $customStatement->bind_param('i', $orderId);
    $customStatement->execute();
    $customResult = $customStatement->get_result();
    while ($row = $customResult->fetch_assoc()) {
        $details = [];
        foreach (['cca-Color' => 'Color', 'cca-side' => 'Side', 'cca-Toppings' => 'Toppings', 'cca-Message' => 'Message'] as $column => $label) {
            $value = trim((string) $row[$column]);
            if ($value !== '') {
                $details[] = $label . ': ' . $value;
            }
        }
        // From the Cake Builder: lettering, extra colors, allergens to avoid, pickup date, notes.
        if ($row['cca-Design'] !== null) {
            [, $finish] = kioskCustomSplitVariant(kioskCustomVariantOfName((string) $row['cca-ProductName']));
            $extras = kioskCustomExtraDetails(cakeDecodeDesign((string) $row['cca-Design']), $finish, (string) $row['cca-Message']);
            foreach ($extras as $label => $value) {
                $details[] = $label . ': ' . $value;
            }
        }
        $ticketItems[] = [
            'name' => (string) $row['cca-ProductName'] . ' (custom)',
            'quantity' => (int) $row['kcc-Qty'],
            'line_total' => (float) $row['kcc-LineTotal'],
            'details' => implode(' · ', $details),
        ];
    }
    $customStatement->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Kiosk receipt load error: ' . $exception->getMessage());
    http_response_code(500);
    exit('The order ticket could not be loaded.');
}

if (!$order) {
    http_response_code(404);
    exit('Order ticket not found.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CakeLab | Order Ticket</title>
    <link rel="stylesheet" href="assets/kiosk.css?v=9">
    <?php require_once __DIR__ . '/../assets/brand_head.php'; clBrandHead('kiosk'); ?>
    <style>
        body {
            padding: 1.5rem 1rem;
        }
        /* The slip is laid out once at paper size (58 mm roll, 45 mm of print), so the
           screen shows exactly what prints. On screen the card is only zoomed up. */
        .order-ticket {
            width: fit-content;
            margin: 0;
            padding: 4mm;
            background: #fff;
            color: #171717;
            text-align: left;
            zoom: 1.8;
        }
        .order-ticket__paper {
            width: 45mm;
            font-size: 10px;
            line-height: 1.25;
        }
        .order-ticket h1 {
            margin: 0;
            font-size: 11px;
            line-height: 1.2;
        }
        .order-ticket__number {
            margin: 1px 0 2px;
            font-size: 34px;
            font-weight: 800;
            line-height: 1;
        }
        .order-ticket__details p { margin: 0; }
        .order-ticket__amount { font-size: 11px; font-weight: 700; }
        .order-ticket__items { margin: 3px 0; padding: 3px 0; border-block: 1px dashed #9b918d; list-style: none; display: grid; gap: 2px; }
        .order-ticket__items li { display: grid; grid-template-columns: minmax(0, 1fr) max-content; gap: 0 4px; overflow-wrap: anywhere; }
        .order-ticket__items small { grid-column: 1 / -1; font-size: 9px; color: #665a54; }
        .order-ticket__note { font-size: 9px; color: #665a54; }
        .order-ticket__actions {
            width: min(100%, 22.6rem);
            display: grid;
            gap: 0.6rem;
            margin-top: 0.85rem;
        }
        @media screen and (max-width: 420px) {
            .order-ticket { zoom: 1.35; }
        }
        .order-ticket__actions button,
        .order-ticket__actions a {
            min-height: 2.75rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.65rem 1rem;
            border: 0;
            border-radius: 0.4rem;
            background: #d92323;
            color: #fff;
            font: inherit;
            text-decoration: none;
            cursor: pointer;
        }
        .order-ticket__actions a { background: #665a54; }
        @media print {
            html, body { width: 58mm; min-height: 0; margin: 0; padding: 0; background: #fff; }
            body::before, .order-ticket__actions { display: none; }
            .order-ticket { padding: 1mm 0; border: 0; box-shadow: none; color: #000; zoom: 1; }
            .order-ticket__items small, .order-ticket__note { color: #000; }
        }
    </style>
    <!-- The page length is set to the ticket's own height by the script below; this is the fallback. -->
    <style id="ticket-page">@page { size: 58mm 200mm; margin: 0; }</style>
</head>
<body>
    <main class="order-ticket">
        <div class="order-ticket__paper">
            <h1>CakeLab Order Ticket</h1>
            <p class="order-ticket__number"><?= (int) $order['kcm-OrderTicketNo'] ?></p>
            <div class="order-ticket__details">
                <p><?= kioskTicketEscape(date('Y-m-d h:i A', strtotime((string) $order['kcm-OrderDate']))) ?></p>
                <?php if (trim((string) ($order['kcm-ClientName'] ?? '')) !== ''): ?>
                    <p>Name: <strong><?= kioskTicketEscape((string) $order['kcm-ClientName']) ?></strong></p>
                <?php endif; ?>
            </div>
            <?php if ($ticketItems !== []): ?>
                <ul class="order-ticket__items">
                    <?php foreach ($ticketItems as $ticketItem): ?>
                        <li>
                            <span><?= (int) $ticketItem['quantity'] ?> × <?= kioskTicketEscape($ticketItem['name']) ?></span>
                            <span>₱<?= kioskTicketEscape(number_format($ticketItem['line_total'], 2)) ?></span>
                            <?php if ($ticketItem['details'] !== ''): ?>
                                <small><?= kioskTicketEscape($ticketItem['details']) ?></small>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="order-ticket__details">
                <p class="order-ticket__amount">Amount Due: ₱<?= kioskTicketEscape(number_format((float) $order['kcm-OrderAmountDue'], 2)) ?></p>
                <p class="order-ticket__note">Pay at the counter with this ticket.</p>
            </div>
        </div>
    </main>
    <div class="order-ticket__actions">
        <button type="button" onclick="window.print()">Print Ticket</button>
        <a href="landing.php">Done</a>
    </div>
    <script>
        // Cut the paper where the ticket ends: the printed page is as long as the ticket, no longer.
        const ticketCard = document.querySelector('.order-ticket');
        const ticketPaper = document.querySelector('.order-ticket__paper');

        function fitTicketPage() {
            ticketCard.style.zoom = '1'; // measure at paper size, without the screen zoom
            const heightPx = ticketPaper.getBoundingClientRect().height;
            ticketCard.style.zoom = '';
            if (heightPx <= 0) {
                return; // already laid out for print; keep the length measured earlier
            }
            // 96 CSS px = 25.4 mm. Add the 1 mm top and bottom padding and 4 mm to spare.
            // Never shorter than 60 mm: a page shorter than its 58 mm width counts as landscape
            // and the printer would turn the ticket sideways.
            const heightMm = Math.max(60, Math.ceil(heightPx * 25.4 / 96) + 6);
            document.getElementById('ticket-page').textContent = '@page { size: 58mm ' + heightMm + 'mm; margin: 0; }';
        }

        window.addEventListener('beforeprint', fitTicketPage);
        window.addEventListener('load', () => {
            const fontsReady = document.fonts ? document.fonts.ready : Promise.resolve();
            fontsReady.then(() => {
                fitTicketPage();
                window.print();
            });
        });
    </script>
    <script src="assets/idle.js?v=1"></script>
</body>
</html>