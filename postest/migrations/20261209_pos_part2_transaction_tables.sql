-- POS Part 2: move POS sales to `m11.1-transaction_master2` / `m11.2-order_items2`.
--
-- 1. Creates the two tables from the Part 2 package
--    (m11_1-transaction_master2.sql, m11_2-order_items2.sql), with one fix:
--    `tm-DiscountType` and `oi-DiscountType` allow NULL. The checkout saves NULL on sales
--    without a discount, which a NOT NULL column rejects.
-- 2. Copies the existing sales from the old tables with their IDs unchanged:
--    - ScCount becomes DCount.
--    - SC credentials {"SCId","SCName"} become {"DId","DName"}.
--    - Discounted rows get discount type 'SC'.
--    The old tables stay untouched as an archive.
-- 3. Points void records (`m12-void_master`.`tm-ItemId`) at the new order items table.
--
-- Safe to run again: the tables are created only if missing, and rows are copied only
-- where the ID is not there yet.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `m11.1-transaction_master2` (
  `tm-TransactionId` int(11) NOT NULL AUTO_INCREMENT,
  `sxm-shiftId` int(11) DEFAULT NULL,
  `tm-InvoiceNo` varchar(50) NOT NULL,
  `tm-TransactionDate` timestamp NOT NULL DEFAULT current_timestamp(),
  `tm-GrossPrice` decimal(10,2) NOT NULL,
  `tm-ScDiscount` decimal(10,2) NOT NULL,
  `tm-AmountDue` decimal(10,2) NOT NULL,
  `tm-AmountTendered` decimal(10,2) NOT NULL,
  `tm-Change` decimal(10,2) DEFAULT NULL,
  `tm-DiscountMode` text NOT NULL,
  `tm-DiscountType` varchar(20) DEFAULT NULL,
  `tm-TotalPax` int(11) NOT NULL,
  `tm-DCount` int(11) NOT NULL,
  `tm-DIdArray` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `tm-PaymentMode` text NOT NULL,
  `tm-ReferenceNo` varchar(50) DEFAULT NULL,
  `tm-Status` text NOT NULL,
  PRIMARY KEY (`tm-TransactionId`),
  KEY `fk_txn_shift` (`sxm-shiftId`),
  CONSTRAINT `fk_sxm-shiftId2` FOREIGN KEY (`sxm-shiftId`) REFERENCES `m16_shift_xmaster` (`sxm-shiftId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `m11.2-order_items2` (
  `oi-OrderId` int(11) NOT NULL AUTO_INCREMENT,
  `tm-TransactionId` int(11) NOT NULL,
  `oi-ProductId` int(11) NOT NULL,
  `oi-ProductName` varchar(50) NOT NULL,
  `oi-Quantity` int(11) NOT NULL,
  `oi-UnitPrice` decimal(10,2) NOT NULL,
  `oi-isDiscounted` tinyint(1) NOT NULL,
  `oi-AssignedDId` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `oi-DiscountType` varchar(20) DEFAULT NULL,
  `oi-LineTotal` decimal(10,2) NOT NULL,
  `oi-StockAllocations` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (`oi-StockAllocations` is null or json_valid(`oi-StockAllocations`)),
  PRIMARY KEY (`oi-OrderId`),
  KEY `fk_tm-TransactionId` (`tm-TransactionId`),
  CONSTRAINT `fk_tm-TransactionId2` FOREIGN KEY (`tm-TransactionId`) REFERENCES `m11.1-transaction_master2` (`tm-TransactionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

START TRANSACTION;

INSERT INTO `m11.1-transaction_master2`
  (`tm-TransactionId`, `sxm-shiftId`, `tm-InvoiceNo`, `tm-TransactionDate`, `tm-GrossPrice`,
   `tm-ScDiscount`, `tm-AmountDue`, `tm-AmountTendered`, `tm-Change`, `tm-DiscountMode`,
   `tm-DiscountType`, `tm-TotalPax`, `tm-DCount`, `tm-DIdArray`, `tm-PaymentMode`,
   `tm-ReferenceNo`, `tm-Status`)
SELECT t.`tm-TransactionId`, t.`sxm-shiftId`, t.`tm-InvoiceNo`, t.`tm-TransactionDate`, t.`tm-GrossPrice`,
       t.`tm-ScDiscount`, t.`tm-AmountDue`, t.`tm-AmountTendered`, t.`tm-Change`, t.`tm-DiscountMode`,
       CASE WHEN t.`tm-DiscountMode` = 'None' THEN NULL ELSE 'SC' END,
       t.`tm-TotalPax`, t.`tm-ScCount`,
       REPLACE(REPLACE(t.`tm-ScIdArray`, '"SCId"', '"DId"'), '"SCName"', '"DName"'),
       t.`tm-PaymentMode`, t.`tm-ReferenceNo`, t.`tm-Status`
FROM `m11.1-transaction_master` t
WHERE NOT EXISTS (
  SELECT 1 FROM `m11.1-transaction_master2` n WHERE n.`tm-TransactionId` = t.`tm-TransactionId`
)
ORDER BY t.`tm-TransactionId`;

INSERT INTO `m11.2-order_items2`
  (`oi-OrderId`, `tm-TransactionId`, `oi-ProductId`, `oi-ProductName`, `oi-Quantity`,
   `oi-UnitPrice`, `oi-isDiscounted`, `oi-AssignedDId`, `oi-DiscountType`, `oi-LineTotal`,
   `oi-StockAllocations`)
SELECT o.`oi-OrderId`, o.`tm-TransactionId`, o.`oi-ProductId`, o.`oi-ProductName`, o.`oi-Quantity`,
       o.`oi-UnitPrice`, o.`oi-isDiscounted`,
       REPLACE(REPLACE(o.`oi-AssignedScId`, '"SCId"', '"DId"'), '"SCName"', '"DName"'),
       CASE WHEN o.`oi-isDiscounted` = 1 THEN 'SC' ELSE NULL END,
       o.`oi-LineTotal`, o.`oi-StockAllocations`
FROM `m11.2-order_items` o
WHERE NOT EXISTS (
  SELECT 1 FROM `m11.2-order_items2` n WHERE n.`oi-OrderId` = o.`oi-OrderId`
)
ORDER BY o.`oi-OrderId`;

COMMIT;

-- Continue numbering after the copied rows. MariaDB raises a value that is too low to MAX(id)+1.
ALTER TABLE `m11.1-transaction_master2` AUTO_INCREMENT = 23;
ALTER TABLE `m11.2-order_items2` AUTO_INCREMENT = 26;

-- Voids now belong to the new order items (same IDs, so existing links stay valid).
SET @fk_exists := (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'm12-void_master'
    AND CONSTRAINT_NAME = 'fk_void_tm-ItemId'
);
SET @drop_fk := IF(@fk_exists > 0,
  'ALTER TABLE `m12-void_master` DROP FOREIGN KEY `fk_void_tm-ItemId`',
  'DO 0');
PREPARE drop_fk FROM @drop_fk;
EXECUTE drop_fk;
DEALLOCATE PREPARE drop_fk;

SET @fk2_exists := (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'm12-void_master'
    AND CONSTRAINT_NAME = 'fk_void_tm-ItemId2'
);
SET @add_fk := IF(@fk2_exists = 0,
  'ALTER TABLE `m12-void_master` ADD CONSTRAINT `fk_void_tm-ItemId2` FOREIGN KEY (`tm-ItemId`) REFERENCES `m11.2-order_items2` (`oi-OrderId`)',
  'DO 0');
PREPARE add_fk FROM @add_fk;
EXECUTE add_fk;
DEALLOCATE PREPARE add_fk;
