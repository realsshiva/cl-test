<?php
$orderId = filter_var($_GET['orderId'] ?? null, FILTER_VALIDATE_INT);
if ($orderId === false || $orderId < 1) {
    http_response_code(400);
    exit('A valid order is required.');
}

header('Location: ../ticket.php?orderId=' . $orderId);
exit;