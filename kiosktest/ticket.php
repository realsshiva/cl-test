<?php
require_once __DIR__ . '/../invtest/db.php';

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
        'SELECT `kcm-OrderTicketNo`, `kcm-OrderDate`, `kcm-OrderAmountDue`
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
        'SELECT i.`kci-ProductName`, i.`kci-Quantity`, i.`kci-LineTotal`,
                (c.`kcc-Id` IS NOT NULL) AS `is_custom`
         FROM `m14.2-kioskcart_item` i
         LEFT JOIN `m14.4-kioskcart_customcake` c ON c.`kci-ItemId` = i.`kci-ItemId`
         WHERE i.`kcm-OrderId` = ?
         ORDER BY i.`kci-ItemId`'
    );
    $itemStatement->bind_param('i', $orderId);
    $itemStatement->execute();
    $itemResult = $itemStatement->get_result();
    while ($row = $itemResult->fetch_assoc()) {
        $ticketItems[] = $row;
    }
    $itemStatement->close();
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
    <link rel="stylesheet" href="assets/kiosk.css?v=5">
    <?php require_once __DIR__ . '/../assets/brand_head.php'; clBrandHead('kiosk'); ?>
    <style>
        body {
            padding: 1.5rem 1rem;
        }
        .order-ticket {
            width: min(100%, 19rem);
            margin: 0 auto 0 0;
            padding: 1.25rem;
            background: #fff;
            color: #171717;
            text-align: left;
        }
        .order-ticket h1 {
            margin: 0 0 1rem;
            font-size: 1.05rem;
        }
        .order-ticket__number {
            margin: 0 0 1rem;
            font-size: clamp(2.5rem, 14vw, 3.75rem);
            font-weight: 800;
            line-height: 1;
        }
        .order-ticket__details {
            display: grid;
            gap: 0.5rem;
            font-size: 0.82rem;
        }
        .order-ticket__details p { margin: 0; }
        .order-ticket__amount { font-weight: 700; }
        .order-ticket__items { margin: 1rem 0; padding: .75rem 0; border-block: 1px dashed #9b918d; list-style: none; display: grid; gap: .45rem; font-size: .82rem; }
        .order-ticket__items li { display: grid; grid-template-columns: 1fr auto; gap: .5rem; }
        .order-ticket__items small { grid-column: 1 / -1; color: #665a54; }
        .order-ticket__note { margin: .5rem 0 0; font-size: .78rem; color: #665a54; }
        .order-ticket__actions {
            width: min(100%, 19rem);
            display: grid;
            gap: 0.6rem;
            margin-top: 0.85rem;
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
            body { min-height: auto; padding: 0; }
            .order-ticket { width: 72mm; padding: 0; border: 0; box-shadow: none; }
            .order-ticket__actions { display: none; }
        }
    </style>
</head>
<body>
    <main class="order-ticket">
        <h1>CakeLab Order Ticket</h1>
        <p class="order-ticket__number"><?= (int) $order['kcm-OrderTicketNo'] ?></p>
        <div class="order-ticket__details">
            <p><?= kioskTicketEscape(date('Y-m-d h:i A', strtotime((string) $order['kcm-OrderDate']))) ?></p>
        </div>
        <?php $ticketHasCustom = false; ?>
        <?php if ($ticketItems !== []): ?>
            <ul class="order-ticket__items">
                <?php foreach ($ticketItems as $ticketItem): ?>
                    <?php $isCustom = (bool) $ticketItem['is_custom']; $ticketHasCustom = $ticketHasCustom || $isCustom; ?>
                    <li>
                        <span><?= (int) $ticketItem['kci-Quantity'] ?> × <?= kioskTicketEscape((string) $ticketItem['kci-ProductName']) ?></span>
                        <span><?= $isCustom ? 'TBC' : '₱' . kioskTicketEscape(number_format((float) $ticketItem['kci-LineTotal'], 2)) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="order-ticket__details">
            <p class="order-ticket__amount">Amount Due: ₱<?= kioskTicketEscape(number_format((float) $order['kcm-OrderAmountDue'], 2)) ?><?= $ticketHasCustom ? ' + custom cake' : '' ?></p>
            <?php if ($ticketHasCustom): ?>
                <p class="order-ticket__note">TBC: the custom cake price is confirmed at the counter.</p>
            <?php endif; ?>
            <p class="order-ticket__note">Please bring this ticket to the counter to pay.</p>
        </div>
    </main>
    <div class="order-ticket__actions">
        <button type="button" onclick="window.print()">Print Ticket</button>
        <a href="landing.php">Done</a>
    </div>
    <script>
        window.addEventListener('load', () => window.print());
    </script>
    <script src="assets/idle.js?v=1"></script>
</body>
</html>