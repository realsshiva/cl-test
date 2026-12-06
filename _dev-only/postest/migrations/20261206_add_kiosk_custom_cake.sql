-- =====================================================================
-- Kiosk custom cakes (Cake Builder opened from the kiosk's "Design Your Own").
--
-- Adds ONE new table and changes nothing else. A custom cake ordered at the kiosk
-- is a normal line in m14.2-kioskcart_item (price 0.00 until staff confirm it) plus
-- one row here with the design. When the order is paid at the Kiosk Counter, the
-- design is copied into m3-production_batch / m3.1-custom_cake_design (exactly as the
-- staff Cake Builder saves it) and the new batch id is stored in `prodbatch-Id`.
--
-- Run: mysql -u root cl-inv_test < 20261206_add_kiosk_custom_cake.sql
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE `m14.4-kioskcart_customcake` (
  `kcc-Id` int(11) NOT NULL AUTO_INCREMENT,
  `kci-ItemId` int(11) NOT NULL,
  `recvar-Id` varchar(15) NOT NULL,
  `kcc-BatchName` varchar(60) NOT NULL,
  `kcc-BaseColor` varchar(7) NOT NULL,
  `kcc-AccentColor` varchar(7) NOT NULL,
  `kcc-Toppings` varchar(255) NOT NULL DEFAULT '',
  `kcc-Message` varchar(40) NOT NULL DEFAULT '',
  `kcc-CustomerName` varchar(60) DEFAULT NULL,
  `kcc-PickupDate` date DEFAULT NULL,
  `kcc-Notes` text DEFAULT NULL,
  `kcc-Design` text DEFAULT NULL,
  `kcc-PriceConfirmed` tinyint(1) NOT NULL DEFAULT 0,
  `prodbatch-Id` int(11) DEFAULT NULL,
  PRIMARY KEY (`kcc-Id`),
  UNIQUE KEY `uq_kcc_kci-ItemId` (`kci-ItemId`),
  KEY `fkk_recvar-Id` (`recvar-Id`),
  KEY `fkk_prodbatch-Id` (`prodbatch-Id`),
  CONSTRAINT `fkk_kci-ItemId` FOREIGN KEY (`kci-ItemId`) REFERENCES `m14.2-kioskcart_item` (`kci-ItemId`),
  CONSTRAINT `fkk_recvar-Id` FOREIGN KEY (`recvar-Id`) REFERENCES `m222-recipe_variant3` (`recvar-Id`),
  CONSTRAINT `fkk_prodbatch-Id` FOREIGN KEY (`prodbatch-Id`) REFERENCES `m3-production_batch` (`prodbatch-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
