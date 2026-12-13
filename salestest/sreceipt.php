<?php
// Receipt of a POS-Retail invoice for the Sales system (Transaction History > PoS-Retail > Print receipt).
// Same receipt as the POS (postest/receipt_body.php), opened with the Sales sign-in.
require_once __DIR__ . '/../invtest/auth.php';
invtestRequireStaff();
require_once __DIR__ . '/../invtest/db.php';
define('CL_RECEIPT_ACCESS', true);
$receiptBackUrl = 'tretail.php';
$receiptBackLabel = 'Back to Transactions';
require __DIR__ . '/../postest/receipt_body.php';
