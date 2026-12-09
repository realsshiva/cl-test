-- Kiosk build (2026-12-09): table changes the kiosk staff pages need.
-- Safe to run more than once. Only adds or retypes columns; nothing is dropped.
-- Run with:  mysql -uroot cl-inv_test < kiosktest/migrations/20261209_kiosk_build.sql

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- m13.4 standard cake stock: the expiry was a TIME column; it holds a date.
-- ---------------------------------------------------------------------------
ALTER TABLE `m13.4-cakefamily_stock`
    MODIFY `cfs-Expiry` date NOT NULL,
    ADD INDEX IF NOT EXISTS `idx_cfs_kdr` (`kdr-Id`);

-- ---------------------------------------------------------------------------
-- m10.3 custom cake stock: the ID did not auto-increment and there was no quantity.
-- ---------------------------------------------------------------------------
ALTER TABLE `m10.3-kproduct_stock`
    MODIFY `kps-Id` int(11) NOT NULL AUTO_INCREMENT,
    ADD COLUMN IF NOT EXISTS `kps-Qty` int(11) NOT NULL DEFAULT 0 AFTER `kdr-Id`;

-- ---------------------------------------------------------------------------
-- m13.6 custom cake variant: price per size/foundation (NULL = not sold on the kiosk yet).
-- ---------------------------------------------------------------------------
ALTER TABLE `m13.6-custom_cake_variant`
    ADD COLUMN IF NOT EXISTS `ccv-Price` decimal(10,2) DEFAULT NULL;

-- ---------------------------------------------------------------------------
-- m14 / m14.2 client details. The order itself keeps them, because an order with only
-- custom cakes has no m14.2 row. The contact was an INT, too small for a mobile number.
-- ---------------------------------------------------------------------------
ALTER TABLE `m14-kioskcart_master`
    ADD COLUMN IF NOT EXISTS `kcm-ClientName` varchar(100) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `kcm-ClientContact` varchar(20) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `kcm-ClientAddress` varchar(255) DEFAULT NULL;

ALTER TABLE `m14.2-kioskcart_item`
    MODIFY `kci-ClientContact` varchar(20) DEFAULT NULL;

-- ---------------------------------------------------------------------------
-- m17.2 cashier shift (the kiosk has no X-report: the shift row is its own Z record).
-- A shift opens before any transaction exists, so the transaction is optional (it is set to
-- the shift's last transaction when the shift closes). Adds the cashier and the status.
-- ---------------------------------------------------------------------------
ALTER TABLE `m17.2-shift_zmaster`
    MODIFY `ktm-TransactionId` int(11) DEFAULT NULL,
    MODIFY `szm-CashOpening` decimal(10,2) NOT NULL DEFAULT 0.00,
    MODIFY `szm-CashExpected` decimal(10,2) NOT NULL DEFAULT 0.00,
    MODIFY `szm-CashCounted` decimal(10,2) NOT NULL DEFAULT 0.00,
    MODIFY `szm-CashVariance` decimal(10,2) NOT NULL DEFAULT 0.00,
    MODIFY `szm-OpenedTime` timestamp NOT NULL DEFAULT current_timestamp(),
    MODIFY `szm-ClosedTime` timestamp NULL DEFAULT NULL,
    MODIFY `szm-PrevGrandTotal` decimal(12,2) NOT NULL DEFAULT 0.00,
    MODIFY `szm-DayNetSales` decimal(12,2) NOT NULL DEFAULT 0.00,
    MODIFY `szm-NewGrandTotal` decimal(12,2) NOT NULL DEFAULT 0.00,
    MODIFY `szm-GeneratedDate` timestamp NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `ua-userID` int(11) DEFAULT NULL AFTER `szm-zreportId`,
    ADD COLUMN IF NOT EXISTS `szm-Status` varchar(15) NOT NULL DEFAULT 'Open',
    ADD INDEX IF NOT EXISTS `idx_szm_business_date` (`szm-BusinessDate`),
    ADD INDEX IF NOT EXISTS `idx_szm_user` (`ua-userID`);

ALTER TABLE `m17.2-shift_zmaster`
    ADD CONSTRAINT `fk_szm_user` FOREIGN KEY IF NOT EXISTS (`ua-userID`)
        REFERENCES `m15-user_account` (`ua-userID`);

-- ---------------------------------------------------------------------------
-- m14.3 kiosk transaction: which shift and cashier took the payment.
-- ---------------------------------------------------------------------------
ALTER TABLE `m14.3-kiosktransaction_master`
    ADD COLUMN IF NOT EXISTS `szm-zreportId` int(11) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `ua-userID` int(11) DEFAULT NULL,
    ADD INDEX IF NOT EXISTS `idx_ktm_shift` (`szm-zreportId`),
    ADD INDEX IF NOT EXISTS `idx_ktm_user` (`ua-userID`);

ALTER TABLE `m14.3-kiosktransaction_master`
    ADD CONSTRAINT `fk_ktm_shift` FOREIGN KEY IF NOT EXISTS (`szm-zreportId`)
        REFERENCES `m17.2-shift_zmaster` (`szm-zreportId`),
    ADD CONSTRAINT `fk_ktm_user` FOREIGN KEY IF NOT EXISTS (`ua-userID`)
        REFERENCES `m15-user_account` (`ua-userID`);

-- ---------------------------------------------------------------------------
-- m14.4 kiosk order (Order Pending -> Completed): when and by whom it was finished.
-- ---------------------------------------------------------------------------
ALTER TABLE `m14.4-kioskorder_master`
    ADD COLUMN IF NOT EXISTS `kom-CompletedAt` datetime DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `ua-userID` int(11) DEFAULT NULL;

-- ---------------------------------------------------------------------------
-- m14.5 kiosk void: a pre-checkout void has no transaction yet, so the transaction is
-- optional and the order is recorded. The date keeps its time. kci-ItemId / kcc-Id say
-- which order line was voided (no foreign key: a pre-checkout void removes the line).
-- ---------------------------------------------------------------------------
ALTER TABLE `m14.5-kioskvoid_master`
    MODIFY `ktm-TransactionId` int(11) DEFAULT NULL,
    MODIFY `kvm-Transactiondate` datetime NOT NULL DEFAULT current_timestamp(),
    ADD COLUMN IF NOT EXISTS `kcm-OrderId` int(11) DEFAULT NULL AFTER `ktm-TransactionId`,
    ADD COLUMN IF NOT EXISTS `kci-ItemId` int(11) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `kcc-Id` int(11) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `ua-userID` int(11) DEFAULT NULL,
    ADD INDEX IF NOT EXISTS `idx_kvm_order` (`kcm-OrderId`),
    ADD INDEX IF NOT EXISTS `idx_kvm_date` (`kvm-Transactiondate`);

ALTER TABLE `m14.5-kioskvoid_master`
    ADD CONSTRAINT `fk_kvm_order` FOREIGN KEY IF NOT EXISTS (`kcm-OrderId`)
        REFERENCES `m14-kioskcart_master` (`kcm-OrderId`);

-- ---------------------------------------------------------------------------
-- m19 kiosk dispatch record: the timestamp was an INT; adds who received it.
-- ---------------------------------------------------------------------------
ALTER TABLE `m19-kdispatch_record`
    MODIFY `kdr-Timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
    ADD COLUMN IF NOT EXISTS `ua-userID` int(11) DEFAULT NULL;

-- ---------------------------------------------------------------------------
-- Custom cake families and variants, taken from the Custom Cake recipes (CAT-CCK).
-- Prices are left empty: the owner sets them in Custom Cake Setup, and a variant without
-- a price is not shown on the kiosk.
-- ---------------------------------------------------------------------------
INSERT INTO `m13.5-custom_cake_family` (`ccf-Name`, `rec-Id`)
SELECT r.`rec-Name`, r.`rec-Id`
FROM `m22-recipe_master` r
WHERE r.`reccat-Id` = 'CAT-CCK'
  AND NOT EXISTS (SELECT 1 FROM `m13.5-custom_cake_family` f WHERE f.`rec-Id` = r.`rec-Id`)
ORDER BY r.`rec-Id`;

INSERT INTO `m13.6-custom_cake_variant` (`ccf-Id`, `recvar-Id`, `ccv-variant`)
SELECT f.`ccf-Id`, v.`recvar-Id`, COALESCE(v.`recvar-Type`, v.`recvar-Id`)
FROM `m222-recipe_variant3` v
JOIN `m13.5-custom_cake_family` f ON f.`rec-Id` = v.`rec-Id`
WHERE NOT EXISTS (SELECT 1 FROM `m13.6-custom_cake_variant` c WHERE c.`recvar-Id` = v.`recvar-Id`)
ORDER BY f.`ccf-Id`, v.`recvar-Id`;
