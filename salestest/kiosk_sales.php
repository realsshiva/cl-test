<?php
// kiosk_sales.php - how the Sales system reads PoS-Kiosk sales (kiosktest).
// A kiosk order is a sale from the moment it is paid at the kiosk Counter: its transaction is
// "Order Pending" until the cakes are handed over in Order Pending, then "Completed". Items
// voided after payment (Post-Checkout voids, m14.5-kioskvoid_master) are taken off the
// amount, and an order voided in full ("Voided Order") is not a sale.

// Paid kiosk transactions, with `ktm-AmountDue` net of post-checkout voids.
// Use in FROM:  ' . KIOSK_SALES_SQL . ' AS `kiosk`
const KIOSK_SALES_SQL =
	'(SELECT t.`ktm-TransactionId`, t.`kcm-OrderId`, t.`ktm-InvoiceNo`, t.`ktm-TransactionDate`,
	         t.`ktm-AmountDue` - COALESCE(v.`voided`, 0) AS `ktm-AmountDue`,
	         t.`ktm-PaymentMode`, t.`ktm-Status`
	  FROM `m14.3-kiosktransaction_master` t
	  LEFT JOIN (SELECT `ktm-TransactionId`, SUM(`kvm-LineTotal`) AS `voided`
	             FROM `m14.5-kioskvoid_master`
	             WHERE `kvm-VoidType` = \'Post-Checkout\'
	             GROUP BY `ktm-TransactionId`) v ON v.`ktm-TransactionId` = t.`ktm-TransactionId`
	  WHERE t.`ktm-Status` IN (\'Order Pending\', \'Completed\'))';

// Cakes on kiosk orders, standard (m14.2) and custom (m14.6 + m13.7) together, with
// `quantity` net of post-checkout voids. Columns: kcm-OrderId, productName, quantity.
// Use in FROM:  ' . KIOSK_SALE_ITEMS_SQL . ' AS `items`
const KIOSK_SALE_ITEMS_SQL =
	'(SELECT i.`kcm-OrderId`, i.`kci-ProductName` AS `productName`,
	         i.`kci-Quantity` - COALESCE(v.`voided`, 0) AS `quantity`
	  FROM `m14.2-kioskcart_item` i
	  LEFT JOIN (SELECT `kci-ItemId`, SUM(`kvm-Quantity`) AS `voided`
	             FROM `m14.5-kioskvoid_master`
	             WHERE `kvm-VoidType` = \'Post-Checkout\' AND `kci-ItemId` IS NOT NULL
	             GROUP BY `kci-ItemId`) v ON v.`kci-ItemId` = i.`kci-ItemId`
	  UNION ALL
	  SELECT c.`kcm-OrderId`, CONCAT(a.`cca-ProductName`, \' (Custom)\'),
	         c.`kcc-Qty` - COALESCE(v.`voided`, 0)
	  FROM `m14.6-kcustom_cart_item` c
	  JOIN `m13.7-custom_cake_addition` a ON a.`cca-Id` = c.`cca-Id`
	  LEFT JOIN (SELECT `kcc-Id`, SUM(`kvm-Quantity`) AS `voided`
	             FROM `m14.5-kioskvoid_master`
	             WHERE `kvm-VoidType` = \'Post-Checkout\' AND `kcc-Id` IS NOT NULL
	             GROUP BY `kcc-Id`) v ON v.`kcc-Id` = c.`kcc-Id`)';
