-- CakeLab database `cl-inv_test` — finalized dump (live DB after the Kiosk build, Cake Builder and round cakes), 2026-12-09
-- Import into an empty database named cl-inv_test.
-- Includes every migration so far: postest/migrations/20261209_pos_part2_transaction_tables.sql,
-- kiosktest/migrations/20261209_kiosk_build.sql, kiosktest/migrations/20261209_kiosk_cake_builder.sql
-- and kiosktest/migrations/20261209_kiosk_round_cakes.sql.
-- POS sales live in `m11.1-transaction_master2` / `m11.2-order_items2`; the old
-- `m11.1-transaction_master` / `m11.2-order_items` tables are kept as a read-only archive.
-- Custom cake prices (`m13.6-custom_cake_variant`.`ccv-Price`) are placeholder amounts to be reviewed.

-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: cl-inv_test
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `m1-ingredient_category`
--

DROP TABLE IF EXISTS `m1-ingredient_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m1-ingredient_category` (
  `ingcat-Id` varchar(10) NOT NULL,
  `ingcat-Name` text NOT NULL,
  PRIMARY KEY (`ingcat-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m1-ingredient_category`
--

LOCK TABLES `m1-ingredient_category` WRITE;
/*!40000 ALTER TABLE `m1-ingredient_category` DISABLE KEYS */;
INSERT INTO `m1-ingredient_category` VALUES ('ICAT-1','Dry'),('ICAT-2','Dairy'),('ICAT-3','Liquid'),('ICAT-4','Fruit'),('ICAT-5','Topping');
/*!40000 ALTER TABLE `m1-ingredient_category` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m10-product_category`
--

DROP TABLE IF EXISTS `m10-product_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m10-product_category` (
  `ptc-Id` int(11) NOT NULL AUTO_INCREMENT,
  `reccat-Id` varchar(15) DEFAULT NULL,
  `ptc-Category` varchar(30) NOT NULL,
  PRIMARY KEY (`ptc-Id`),
  KEY `fkp_reccat-Id` (`reccat-Id`),
  CONSTRAINT `fkp_reccat-Id` FOREIGN KEY (`reccat-Id`) REFERENCES `m2-recipe_category` (`reccat-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m10-product_category`
--

LOCK TABLES `m10-product_category` WRITE;
/*!40000 ALTER TABLE `m10-product_category` DISABLE KEYS */;
INSERT INTO `m10-product_category` VALUES (3,'CAT-VIE','Viennoiserie'),(4,NULL,'Ice Cream');
/*!40000 ALTER TABLE `m10-product_category` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m10.1-product_information`
--

DROP TABLE IF EXISTS `m10.1-product_information`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m10.1-product_information` (
  `pti-Id` int(11) NOT NULL AUTO_INCREMENT,
  `ptc-Id` int(11) DEFAULT NULL,
  `pti-Photo` varchar(255) DEFAULT NULL,
  `pti-Name` varchar(50) NOT NULL,
  `pti-Variant` varchar(50) DEFAULT NULL,
  `pti-Price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`pti-Id`),
  KEY `fk_ptc-Id` (`ptc-Id`),
  CONSTRAINT `fk_ptc-Id` FOREIGN KEY (`ptc-Id`) REFERENCES `m10-product_category` (`ptc-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m10.1-product_information`
--

LOCK TABLES `m10.1-product_information` WRITE;
/*!40000 ALTER TABLE `m10.1-product_information` DISABLE KEYS */;
INSERT INTO `m10.1-product_information` VALUES (3,3,NULL,'Leche Flan Danish','Standard',250.00),(4,3,NULL,'Double Baked Almond Croissant','Standard',250.00),(5,3,NULL,'Double Pain Au Chocolat Croissant','Standard',250.00),(6,3,NULL,'Ham and Cheese Croissant','Standard',250.00),(7,3,NULL,'Plain Butter Croissant','Standard',250.00),(8,4,NULL,'Cornetto','Rocky Road',20.00),(9,4,NULL,'Cornetto','Strawberry',25.00),(10,4,NULL,'Cornetto','Vanilla',25.00),(11,4,NULL,'Cornetto','Matcha',25.00);
/*!40000 ALTER TABLE `m10.1-product_information` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m10.2-product_stock`
--

DROP TABLE IF EXISTS `m10.2-product_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m10.2-product_stock` (
  `pts-Id` int(11) NOT NULL AUTO_INCREMENT,
  `pti-Id` int(11) NOT NULL,
  `sxm-shiftId` int(11) DEFAULT NULL,
  `ua-managerUserId` int(11) DEFAULT NULL,
  `pts-Quantity` int(11) DEFAULT NULL,
  `pts-Expiry` date DEFAULT NULL,
  PRIMARY KEY (`pts-Id`),
  KEY `fk_pti-Id` (`pti-Id`),
  KEY `idx_product_stock_shift` (`sxm-shiftId`),
  KEY `idx_product_stock_manager` (`ua-managerUserId`),
  CONSTRAINT `fk_product_stock_manager` FOREIGN KEY (`ua-managerUserId`) REFERENCES `m15-user_account` (`ua-userID`),
  CONSTRAINT `fk_product_stock_shift` FOREIGN KEY (`sxm-shiftId`) REFERENCES `m16_shift_xmaster` (`sxm-shiftId`),
  CONSTRAINT `fk_pti-Id` FOREIGN KEY (`pti-Id`) REFERENCES `m10.1-product_information` (`pti-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m10.2-product_stock`
--

LOCK TABLES `m10.2-product_stock` WRITE;
/*!40000 ALTER TABLE `m10.2-product_stock` DISABLE KEYS */;
INSERT INTO `m10.2-product_stock` VALUES (3,4,NULL,NULL,0,'2026-11-30'),(4,4,NULL,NULL,0,'2026-11-30'),(5,9,NULL,NULL,0,'2026-11-30'),(6,9,NULL,NULL,0,'2026-11-05'),(7,10,NULL,NULL,0,'2026-11-30'),(8,11,NULL,NULL,0,'2026-11-30'),(9,8,NULL,NULL,0,'2026-11-30'),(10,11,NULL,NULL,0,'2026-11-30'),(17,10,NULL,NULL,0,NULL),(18,8,NULL,NULL,0,'2026-12-30'),(19,4,NULL,5,0,'2026-11-30'),(20,11,NULL,5,1,'2026-12-27');
/*!40000 ALTER TABLE `m10.2-product_stock` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m10.3-kproduct_stock`
--

DROP TABLE IF EXISTS `m10.3-kproduct_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m10.3-kproduct_stock` (
  `kps-Id` int(11) NOT NULL AUTO_INCREMENT,
  `ccv-Id` int(11) NOT NULL,
  `kdr-Id` int(11) NOT NULL,
  `kps-Qty` int(11) NOT NULL DEFAULT 0,
  `ptc-Expiry` date NOT NULL,
  PRIMARY KEY (`kps-Id`),
  KEY `fkccv` (`ccv-Id`),
  KEY `fkkdr` (`kdr-Id`),
  CONSTRAINT `fkccv` FOREIGN KEY (`ccv-Id`) REFERENCES `m13.6-custom_cake_variant` (`ccv-Id`),
  CONSTRAINT `fkkdr` FOREIGN KEY (`kdr-Id`) REFERENCES `m19-kdispatch_record` (`kdr-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m10.3-kproduct_stock`
--

LOCK TABLES `m10.3-kproduct_stock` WRITE;
/*!40000 ALTER TABLE `m10.3-kproduct_stock` DISABLE KEYS */;
/*!40000 ALTER TABLE `m10.3-kproduct_stock` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m10.3-product_waste`
--

DROP TABLE IF EXISTS `m10.3-product_waste`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m10.3-product_waste` (
  `ptw-Id` int(11) NOT NULL AUTO_INCREMENT,
  `pts-Id` int(11) NOT NULL,
  `vm-Id` int(11) DEFAULT NULL,
  `ptw-WastedQty` int(11) NOT NULL,
  `ptw-WasteType` text NOT NULL,
  `ptw-Timestamp` datetime NOT NULL DEFAULT current_timestamp(),
  `ptw-TotalCost` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`ptw-Id`),
  KEY `fk_pts-Id` (`pts-Id`),
  KEY `fk_vm-Id` (`vm-Id`),
  CONSTRAINT `fk_pts-Id` FOREIGN KEY (`pts-Id`) REFERENCES `m10.2-product_stock` (`pts-Id`),
  CONSTRAINT `fk_vm-Id` FOREIGN KEY (`vm-Id`) REFERENCES `m12-void_master` (`vm-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m10.3-product_waste`
--

LOCK TABLES `m10.3-product_waste` WRITE;
/*!40000 ALTER TABLE `m10.3-product_waste` DISABLE KEYS */;
INSERT INTO `m10.3-product_waste` VALUES (2,6,NULL,1,'Expired','2026-11-05 00:00:00',25.00),(6,17,11,1,'Voided Waste','2026-11-13 03:43:22',25.00),(7,10,NULL,7,'Expired','2026-11-30 23:46:34',175.00),(8,19,NULL,1,'Expired','2026-12-09 00:12:41',250.00);
/*!40000 ALTER TABLE `m10.3-product_waste` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m11-ingredient_master`
--

DROP TABLE IF EXISTS `m11-ingredient_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m11-ingredient_master` (
  `ingmaster-Id` varchar(30) NOT NULL,
  `ingcat-Id` varchar(10) NOT NULL,
  `ingmaster-Name` varchar(50) NOT NULL,
  `ingmaster-UnitType` tinytext NOT NULL,
  `ingmaster-Threshold` decimal(10,2) NOT NULL,
  PRIMARY KEY (`ingmaster-Id`),
  KEY `fk_ingcat-Id` (`ingcat-Id`),
  CONSTRAINT `fk_ingcat-Id` FOREIGN KEY (`ingcat-Id`) REFERENCES `m1-ingredient_category` (`ingcat-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m11-ingredient_master`
--

LOCK TABLES `m11-ingredient_master` WRITE;
/*!40000 ALTER TABLE `m11-ingredient_master` DISABLE KEYS */;
INSERT INTO `m11-ingredient_master` VALUES ('MAS-DAI-BTR','ICAT-2','Butter','kg',10.00),('MAS-DAI-FM','ICAT-2','Fresh Milk','mL',100.00),('MAS-DAI-LBS','ICAT-2','Laminating Buttersheet','g',50.00),('MAS-DAI-PM','ICAT-2','Powdered Milk','kg',5.00),('MAS-DAI-WPC','ICAT-2','Whipping Cream','L',5.00),('MAS-DRY-APF','ICAT-1','All Purpose Flour','kg',50.00),('MAS-DRY-BF','ICAT-1','Bread Flour','kg',25.00),('MAS-DRY-SLT','ICAT-1','Salt','kg',5.00),('MAS-DRY-WSR','ICAT-1','White Sugar','kg',25.00),('MAS-DRY-YST','ICAT-1','Yeast','kg',1.00),('MAS-FRT-STR','ICAT-4','Strawberry Toppings','g',100.00),('MAS-TOP-CHC','ICAT-5','White Chocolate','g',100.00);
/*!40000 ALTER TABLE `m11-ingredient_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m11.1-transaction_master`
--

DROP TABLE IF EXISTS `m11.1-transaction_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m11.1-transaction_master` (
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
  `tm-TotalPax` int(11) NOT NULL,
  `tm-ScCount` int(11) NOT NULL,
  `tm-ScIdArray` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`tm-ScIdArray`)),
  `tm-PaymentMode` text NOT NULL,
  `tm-ReferenceNo` varchar(50) DEFAULT NULL,
  `tm-Status` text NOT NULL,
  PRIMARY KEY (`tm-TransactionId`),
  KEY `fk_txn_shift` (`sxm-shiftId`),
  CONSTRAINT `fk_txn_shift` FOREIGN KEY (`sxm-shiftId`) REFERENCES `m16_shift_xmaster` (`sxm-shiftId`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m11.1-transaction_master`
--

LOCK TABLES `m11.1-transaction_master` WRITE;
/*!40000 ALTER TABLE `m11.1-transaction_master` DISABLE KEYS */;
INSERT INTO `m11.1-transaction_master` VALUES (1,NULL,'OR-20261109-001','2026-11-12 17:40:05',25.00,0.00,25.00,100.00,75.00,'None',0,0,'[]','Cash',NULL,'Completed'),(2,NULL,'OR-20261109-002','2026-11-12 17:40:46',85.00,12.85,72.15,100.00,27.85,'Itemized',4,2,'[{\"SCId\":\"02345\",\"SCName\":\"Juana Sample\"},{\"SCId\":\"sc-02341\",\"SCName\":\"Juan Sample\"}]','Cash',NULL,'Completed'),(3,NULL,'OR-20261109-003','2026-11-12 17:41:09',100.00,7.14,92.86,100.00,7.14,'Shared Bill',4,1,'[{\"SCId\":\"sc-02346\",\"SCName\":\"Juano Sample\"}]','Cash',NULL,'Completed'),(4,NULL,'OR-20261109-004','2026-11-12 17:41:35',25.00,0.00,25.00,50.00,25.00,'None',0,0,'[]','Cash',NULL,'Completed'),(5,NULL,'OR-20261109-005','2026-11-12 17:44:20',25.00,0.00,25.00,50.00,25.00,'None',0,0,'[]','Cash',NULL,'Completed'),(6,NULL,'OR-20261109-006','2026-11-12 17:44:20',20.00,0.00,20.00,50.00,30.00,'None',0,0,'[]','Cash',NULL,'Completed'),(7,NULL,'OR-20261109-007','2026-11-12 17:44:20',25.00,0.00,25.00,100.00,75.00,'None',0,0,'[]','Cash',NULL,'Completed'),(8,NULL,'OR-20261109-008','2026-11-12 17:44:20',500.00,71.43,428.57,500.00,71.43,'Shared Bill',2,1,'[{\"SCId\":\"sc-2341\",\"SCName\":\"Juan Sample\"}]','Cash',NULL,'Completed'),(9,NULL,'OR-20261109-009','2026-11-12 17:44:20',25.00,7.14,17.86,50.00,32.14,'Itemized',1,1,'[{\"SCId\":\"sc-02341\",\"SCName\":\"Juan Sample\"}]','Cash',NULL,'Completed'),(10,NULL,'OR-20261109-010','2026-11-12 17:44:20',20.00,5.71,14.29,20.00,5.71,'Itemized',1,1,'[{\"SCId\":\"sc-02341\",\"SCName\":\"Juan Sample\"}]','Cash',NULL,'Completed'),(11,NULL,'OR-20261109-011','2026-11-12 17:44:20',25.00,7.14,17.86,120.00,102.14,'Shared Bill',1,1,'[{\"SCId\":\"SC123\",\"SCName\":\"JUAN\"}]','Cash',NULL,'Completed'),(12,NULL,'OR-20261109-012','2026-11-12 17:44:20',25.00,0.00,25.00,25.00,0.00,'None',0,0,'[]','Cash',NULL,'Completed'),(13,NULL,'OR-20261109-013','2026-11-12 17:44:20',25.00,7.14,17.86,20.00,2.14,'Itemized',1,1,'[{\"SCId\":\"sc-02341\",\"SCName\":\"Juan Sample\"}]','Cash',NULL,'Voided Order'),(18,NULL,'OR-20261113-001','2026-11-12 19:44:40',50.00,0.00,50.00,50.00,NULL,'None',0,0,'[]','E-Wallet','021324553','Completed'),(19,NULL,'OR-20261113-002','2026-11-12 19:44:59',25.00,0.00,25.00,25.00,NULL,'None',0,0,'[]','Bank','232534623','Completed'),(20,NULL,'OR-20261207-001','2026-12-06 16:10:56',100.00,0.00,100.00,22222222.00,22222122.00,'None',0,0,'[]','Cash',NULL,'Completed');
/*!40000 ALTER TABLE `m11.1-transaction_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m11.1-transaction_master2`
--

DROP TABLE IF EXISTS `m11.1-transaction_master2`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m11.1-transaction_master2` (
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
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m11.1-transaction_master2`
--

LOCK TABLES `m11.1-transaction_master2` WRITE;
/*!40000 ALTER TABLE `m11.1-transaction_master2` DISABLE KEYS */;
INSERT INTO `m11.1-transaction_master2` VALUES (1,NULL,'OR-20261109-001','2026-11-12 17:40:05',25.00,0.00,25.00,100.00,75.00,'None',NULL,0,0,'[]','Cash',NULL,'Completed'),(2,NULL,'OR-20261109-002','2026-11-12 17:40:46',85.00,12.85,72.15,100.00,27.85,'Itemized','SC',4,2,'[{\"DId\":\"02345\",\"DName\":\"Juana Sample\"},{\"DId\":\"sc-02341\",\"DName\":\"Juan Sample\"}]','Cash',NULL,'Completed'),(3,NULL,'OR-20261109-003','2026-11-12 17:41:09',100.00,7.14,92.86,100.00,7.14,'Shared Bill','SC',4,1,'[{\"DId\":\"sc-02346\",\"DName\":\"Juano Sample\"}]','Cash',NULL,'Completed'),(4,NULL,'OR-20261109-004','2026-11-12 17:41:35',25.00,0.00,25.00,50.00,25.00,'None',NULL,0,0,'[]','Cash',NULL,'Completed'),(5,NULL,'OR-20261109-005','2026-11-12 17:44:20',25.00,0.00,25.00,50.00,25.00,'None',NULL,0,0,'[]','Cash',NULL,'Completed'),(6,NULL,'OR-20261109-006','2026-11-12 17:44:20',20.00,0.00,20.00,50.00,30.00,'None',NULL,0,0,'[]','Cash',NULL,'Completed'),(7,NULL,'OR-20261109-007','2026-11-12 17:44:20',25.00,0.00,25.00,100.00,75.00,'None',NULL,0,0,'[]','Cash',NULL,'Completed'),(8,NULL,'OR-20261109-008','2026-11-12 17:44:20',500.00,71.43,428.57,500.00,71.43,'Shared Bill','SC',2,1,'[{\"DId\":\"sc-2341\",\"DName\":\"Juan Sample\"}]','Cash',NULL,'Completed'),(9,NULL,'OR-20261109-009','2026-11-12 17:44:20',25.00,7.14,17.86,50.00,32.14,'Itemized','SC',1,1,'[{\"DId\":\"sc-02341\",\"DName\":\"Juan Sample\"}]','Cash',NULL,'Completed'),(10,NULL,'OR-20261109-010','2026-11-12 17:44:20',20.00,5.71,14.29,20.00,5.71,'Itemized','SC',1,1,'[{\"DId\":\"sc-02341\",\"DName\":\"Juan Sample\"}]','Cash',NULL,'Completed'),(11,NULL,'OR-20261109-011','2026-11-12 17:44:20',25.00,7.14,17.86,120.00,102.14,'Shared Bill','SC',1,1,'[{\"DId\":\"SC123\",\"DName\":\"JUAN\"}]','Cash',NULL,'Completed'),(12,NULL,'OR-20261109-012','2026-11-12 17:44:20',25.00,0.00,25.00,25.00,0.00,'None',NULL,0,0,'[]','Cash',NULL,'Completed'),(13,NULL,'OR-20261109-013','2026-11-12 17:44:20',25.00,7.14,17.86,20.00,2.14,'Itemized','SC',1,1,'[{\"DId\":\"sc-02341\",\"DName\":\"Juan Sample\"}]','Cash',NULL,'Voided Order'),(18,NULL,'OR-20261113-001','2026-11-12 19:44:40',50.00,0.00,50.00,50.00,NULL,'None',NULL,0,0,'[]','E-Wallet','021324553','Completed'),(19,NULL,'OR-20261113-002','2026-11-12 19:44:59',25.00,0.00,25.00,25.00,NULL,'None',NULL,0,0,'[]','Bank','232534623','Completed'),(20,NULL,'OR-20261207-001','2026-12-06 16:10:56',100.00,0.00,100.00,22222222.00,22222122.00,'None',NULL,0,0,'[]','Cash',NULL,'Completed');
/*!40000 ALTER TABLE `m11.1-transaction_master2` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m11.2-order_items`
--

DROP TABLE IF EXISTS `m11.2-order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m11.2-order_items` (
  `oi-OrderId` int(11) NOT NULL AUTO_INCREMENT,
  `tm-TransactionId` int(11) NOT NULL,
  `oi-ProductId` int(11) NOT NULL,
  `oi-ProductName` varchar(50) NOT NULL,
  `oi-Quantity` int(11) NOT NULL,
  `oi-UnitPrice` decimal(10,2) NOT NULL,
  `oi-isDiscounted` tinyint(1) NOT NULL,
  `oi-AssignedScId` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `oi-LineTotal` decimal(10,2) NOT NULL,
  `oi-StockAllocations` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (`oi-StockAllocations` is null or json_valid(`oi-StockAllocations`)),
  PRIMARY KEY (`oi-OrderId`),
  KEY `fk_tm-TransactionId` (`tm-TransactionId`),
  CONSTRAINT `fk_tm-TransactionId` FOREIGN KEY (`tm-TransactionId`) REFERENCES `m11.1-transaction_master` (`tm-TransactionId`)
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m11.2-order_items`
--

LOCK TABLES `m11.2-order_items` WRITE;
/*!40000 ALTER TABLE `m11.2-order_items` DISABLE KEYS */;
INSERT INTO `m11.2-order_items` VALUES (1,1,9,'Cornetto - Strawberry',1,25.00,0,'[]',25.00,NULL),(2,2,8,'Cornetto - Rocky Road',1,20.00,1,'[{\"SCId\":\"sc-02341\",\"SCName\":\"Juan Sample\"}]',20.00,NULL),(3,2,8,'Cornetto - Rocky Road',2,20.00,0,'[]',40.00,NULL),(4,2,9,'Cornetto - Strawberry',1,25.00,1,'[{\"SCId\":\"02345\",\"SCName\":\"Juana Sample\"}]',25.00,NULL),(5,3,10,'Cornetto - Vanilla',2,25.00,1,'[{\"SCId\":\"sc-02346\",\"SCName\":\"Juano Sample\"}]',50.00,NULL),(6,3,11,'Cornetto - Matcha',2,25.00,1,'[{\"SCId\":\"sc-02346\",\"SCName\":\"Juano Sample\"}]',50.00,NULL),(7,4,11,'Cornetto - Matcha',1,25.00,0,'[]',25.00,NULL),(8,5,11,'Cornetto - Matcha',1,25.00,0,'[]',25.00,NULL),(9,6,8,'Cornetto - Rocky Road',1,20.00,0,'[]',20.00,NULL),(10,7,10,'Cornetto - Vanilla',1,25.00,0,'[]',25.00,NULL),(11,8,4,'Double Baked Almond Croissant - Standard',2,250.00,1,'[{\"SCId\":\"sc-2341\",\"SCName\":\"Juan Sample\"}]',500.00,NULL),(12,9,10,'Cornetto - Vanilla',1,25.00,1,'[{\"SCId\":\"sc-02341\",\"SCName\":\"Juan Sample\"}]',25.00,NULL),(13,10,8,'Cornetto - Rocky Road',1,20.00,1,'[{\"SCId\":\"sc-02341\",\"SCName\":\"Juan Sample\"}]',20.00,NULL),(14,11,9,'Cornetto - Strawberry',1,25.00,1,'[{\"SCId\":\"SC123\",\"SCName\":\"JUAN\"}]',25.00,NULL),(15,12,11,'Cornetto - Matcha',1,25.00,0,'[]',25.00,NULL),(16,13,10,'Cornetto - Vanilla',1,25.00,1,'[{\"SCId\":\"sc-02341\",\"SCName\":\"Juan Sample\"}]',25.00,NULL),(21,18,11,'Cornetto - Matcha',2,25.00,0,'[]',50.00,'[{\"stockId\":10,\"quantity\":2}]'),(22,19,11,'Cornetto - Matcha',1,25.00,0,'[]',25.00,'[{\"stockId\":10,\"quantity\":1}]'),(23,20,8,'Cornetto - Rocky Road',5,20.00,0,'[]',100.00,'[{\"stockId\":18,\"quantity\":5}]');
/*!40000 ALTER TABLE `m11.2-order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m11.2-order_items2`
--

DROP TABLE IF EXISTS `m11.2-order_items2`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m11.2-order_items2` (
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
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m11.2-order_items2`
--

LOCK TABLES `m11.2-order_items2` WRITE;
/*!40000 ALTER TABLE `m11.2-order_items2` DISABLE KEYS */;
INSERT INTO `m11.2-order_items2` VALUES (1,1,9,'Cornetto - Strawberry',1,25.00,0,'[]',NULL,25.00,NULL),(2,2,8,'Cornetto - Rocky Road',1,20.00,1,'[{\"DId\":\"sc-02341\",\"DName\":\"Juan Sample\"}]','SC',20.00,NULL),(3,2,8,'Cornetto - Rocky Road',2,20.00,0,'[]',NULL,40.00,NULL),(4,2,9,'Cornetto - Strawberry',1,25.00,1,'[{\"DId\":\"02345\",\"DName\":\"Juana Sample\"}]','SC',25.00,NULL),(5,3,10,'Cornetto - Vanilla',2,25.00,1,'[{\"DId\":\"sc-02346\",\"DName\":\"Juano Sample\"}]','SC',50.00,NULL),(6,3,11,'Cornetto - Matcha',2,25.00,1,'[{\"DId\":\"sc-02346\",\"DName\":\"Juano Sample\"}]','SC',50.00,NULL),(7,4,11,'Cornetto - Matcha',1,25.00,0,'[]',NULL,25.00,NULL),(8,5,11,'Cornetto - Matcha',1,25.00,0,'[]',NULL,25.00,NULL),(9,6,8,'Cornetto - Rocky Road',1,20.00,0,'[]',NULL,20.00,NULL),(10,7,10,'Cornetto - Vanilla',1,25.00,0,'[]',NULL,25.00,NULL),(11,8,4,'Double Baked Almond Croissant - Standard',2,250.00,1,'[{\"DId\":\"sc-2341\",\"DName\":\"Juan Sample\"}]','SC',500.00,NULL),(12,9,10,'Cornetto - Vanilla',1,25.00,1,'[{\"DId\":\"sc-02341\",\"DName\":\"Juan Sample\"}]','SC',25.00,NULL),(13,10,8,'Cornetto - Rocky Road',1,20.00,1,'[{\"DId\":\"sc-02341\",\"DName\":\"Juan Sample\"}]','SC',20.00,NULL),(14,11,9,'Cornetto - Strawberry',1,25.00,1,'[{\"DId\":\"SC123\",\"DName\":\"JUAN\"}]','SC',25.00,NULL),(15,12,11,'Cornetto - Matcha',1,25.00,0,'[]',NULL,25.00,NULL),(16,13,10,'Cornetto - Vanilla',1,25.00,1,'[{\"DId\":\"sc-02341\",\"DName\":\"Juan Sample\"}]','SC',25.00,NULL),(21,18,11,'Cornetto - Matcha',2,25.00,0,'[]',NULL,50.00,'[{\"stockId\":10,\"quantity\":2}]'),(22,19,11,'Cornetto - Matcha',1,25.00,0,'[]',NULL,25.00,'[{\"stockId\":10,\"quantity\":1}]'),(23,20,8,'Cornetto - Rocky Road',5,20.00,0,'[]',NULL,100.00,'[{\"stockId\":18,\"quantity\":5}]');
/*!40000 ALTER TABLE `m11.2-order_items2` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m111-ingredient_item`
--

DROP TABLE IF EXISTS `m111-ingredient_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m111-ingredient_item` (
  `ing-Id` int(11) NOT NULL AUTO_INCREMENT,
  `ingmaster-Id` varchar(30) NOT NULL,
  `ing-BatchCode` varchar(250) DEFAULT NULL,
  `ing-Brand` varchar(50) NOT NULL,
  `ing-UnitType` tinytext NOT NULL,
  `ing-OriginalQty` decimal(10,2) NOT NULL,
  `ing-StockQty` decimal(10,2) NOT NULL,
  `ing-Price` decimal(10,2) NOT NULL,
  `Ing-ExpiryDate` date NOT NULL,
  PRIMARY KEY (`ing-Id`),
  KEY `ingmaster-Id` (`ingmaster-Id`),
  KEY `ingmaster-Id_2` (`ingmaster-Id`),
  CONSTRAINT `fk_ingmaster-Id` FOREIGN KEY (`ingmaster-Id`) REFERENCES `m11-ingredient_master` (`ingmaster-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=41 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m111-ingredient_item`
--

LOCK TABLES `m111-ingredient_item` WRITE;
/*!40000 ALTER TABLE `m111-ingredient_item` DISABLE KEYS */;
INSERT INTO `m111-ingredient_item` VALUES (1,'MAS-DRY-APF','BATCH-1','Maya All-Purpose Flour','g',400.00,200.00,46.00,'2027-05-15'),(2,'MAS-DRY-APF','BATCH-2','White King All-Purpose Flour','kg',50.00,0.99,92.50,'2026-07-16'),(3,'MAS-DRY-APF','BATCH-3','White King All-Purpose Flour','g',400.00,400.00,40.00,'2026-07-15'),(4,'MAS-DRY-APF','BATCH-2','White King All-Purpose Flour','kg',50.00,0.00,92.50,'2027-06-20'),(5,'MAS-DRY-APF','BATCH-2','White King All-Purpose Flour','kg',50.00,0.00,92.50,'2027-06-20'),(6,'MAS-DRY-APF','BATCH-3','Wooden Spoon All-Purpose Flour','kg',30.00,19.98,1150.00,'2026-11-10'),(7,'MAS-DRY-APF','BATCH-3','Wooden Spoon All-Purpose Flour','kg',30.00,25.00,1150.00,'2026-11-10'),(8,'MAS-DRY-APF','BATCH-3','White King All-Purpose Flour','kg',50.00,15.00,2000.00,'2026-11-15'),(9,'MAS-DRY-APF','BATCH-4','White King All-Purpose Flour','g',400.00,400.00,350.00,'2026-08-22'),(10,'MAS-DRY-APF','BATCH-1','sean1','g',30.00,30.00,65.00,'2026-08-29'),(11,'MAS-DRY-APF','BATCH-4','sean2','g',60.00,60.00,65.00,'2026-08-27'),(12,'MAS-DRY-BF','BATCH-1','SampleBrand Bread Flour','g',200.00,200.00,300.00,'2026-09-25'),(13,'MAS-DRY-SLT','BATCH-1','SampleBrand Salt','g',2.00,2.00,1.00,'2026-09-19'),(14,'MAS-DRY-SLT','BATCH-1','SampleBrand Salt 2','g',2.00,2.00,2.00,'2026-09-24'),(15,'MAS-DRY-WSR','BATCH-1','SampleBrand Sugar','g',20.00,20.00,30.00,'2026-10-01'),(16,'MAS-DRY-YST','BATCH-1','SampleBrand Yeast','g',5.00,5.00,20.00,'2026-09-23'),(17,'MAS-FRT-STR','BATCH-1','SampleBrand Strawberry','g',60.00,60.00,90.00,'2026-09-30'),(18,'MAS-TOP-CHC','BATCH-1','SampleBrand WhiteChocolate','g',100.00,100.00,80.00,'2026-09-29'),(19,'MAS-DAI-LBS','BATCH-1','SampleBrand Laminating Buttersheets','g',40.00,40.00,700.00,'2026-09-30'),(20,'MAS-DAI-FM','BATCH-1','SampleBrand Fresh Milk','mL',50.00,50.00,300.00,'2026-10-01'),(21,'MAS-DAI-BTR','BATCH-1','SampleBrand Butter','g',30.00,30.00,100.00,'2026-09-29'),(22,'MAS-DAI-PM','BATCH-1','SampleBrand Powdered MIlk','g',20.00,20.00,15.00,'2026-09-30'),(23,'MAS-DRY-SLT','BATCH-1','White King All-Purpose Flour','g',40.00,0.00,50.00,'2026-09-19'),(24,'MAS-DRY-SLT','BATCH-1','SampleBrand Salt 3','g',40.00,40.00,50.00,'2026-09-18'),(25,'MAS-DRY-WSR','BATCH-1','SugarWhite','g',1000.00,0.00,300.00,'2026-10-31'),(26,'MAS-DRY-SLT','BATCH-1','SaltBae','g',500.00,450.00,200.00,'2026-10-31'),(27,'MAS-DRY-BF','BATCH-3','SampleBrand Bread Flour','g',50.00,0.00,30.00,'2026-10-31'),(28,'MAS-DRY-WSR','BATCH-1','SugarWhiteMax','kg',30.00,0.00,500.00,'2026-10-31'),(29,'MAS-DRY-BF','BATCH-1','SampleBrand Bread Flour','g',10.00,0.00,20.00,'2026-10-31'),(30,'MAS-DRY-BF','BATCH-3','SampleBrand Bread Flour','g',200.00,170.00,400.00,'2026-10-31'),(31,'MAS-DRY-WSR','BATCH-3','SampleBrand Sugar','g',200.00,170.00,300.00,'2026-10-31'),(32,'MAS-DRY-BF','BATCH-1','oldbrand','g',400.00,400.00,300.00,'2025-06-21'),(33,'MAS-DAI-BTR','BATCH-1','ButterCoco','g',200.00,200.00,400.00,'2026-10-31'),(34,'MAS-DRY-APF','BATCH-1','expbrand','g',100.00,100.00,50.00,'2026-10-28'),(35,'MAS-DRY-SLT','BATCH-1','SaltNovember','g',500.00,485.00,20.00,'2026-11-05'),(36,'MAS-DRY-WSR','BATCH-1','SugarNovember','g',500.00,490.00,100.00,'2026-11-30'),(37,'MAS-DAI-BTR','BATCH-1','ButterNovember','g',500.00,490.00,100.00,'2026-11-30'),(38,'MAS-DRY-BF','BATCH-1','BFlourNovember','g',500.00,440.00,100.00,'2026-11-30'),(39,'MAS-DRY-SLT','BATCH-1','SampleBrand Salt','g',100.00,100.00,50.00,'2026-11-30'),(40,'MAS-DRY-BF',NULL,'White King All-Purpose Flour','g',100.00,50.00,100.00,'2026-12-31');
/*!40000 ALTER TABLE `m111-ingredient_item` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m12-void_master`
--

DROP TABLE IF EXISTS `m12-void_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m12-void_master` (
  `vm-Id` int(11) NOT NULL AUTO_INCREMENT,
  `tm-ItemId` int(11) DEFAULT NULL,
  `sxm-shiftId` int(11) DEFAULT NULL,
  `ua-managerUserId` int(11) DEFAULT NULL,
  `vm-TransactionDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `vm-UnitPrice` double(10,2) NOT NULL,
  `vm-LineTotal` double(10,2) NOT NULL,
  `vm-Quantity` int(11) NOT NULL,
  `vm-ProductId` int(11) NOT NULL,
  `vm-ProductName` varchar(50) NOT NULL,
  `vm-VoidType` text NOT NULL,
  `vm-Reason` varchar(100) NOT NULL,
  PRIMARY KEY (`vm-Id`),
  KEY `fk_tm-ItemId` (`tm-ItemId`),
  KEY `idx_vm-TransactionDate` (`vm-TransactionDate`),
  KEY `idx_void_shift` (`sxm-shiftId`),
  KEY `idx_void_manager` (`ua-managerUserId`),
  CONSTRAINT `fk_void_manager` FOREIGN KEY (`ua-managerUserId`) REFERENCES `m15-user_account` (`ua-userID`),
  CONSTRAINT `fk_void_shift` FOREIGN KEY (`sxm-shiftId`) REFERENCES `m16_shift_xmaster` (`sxm-shiftId`),
  CONSTRAINT `fk_void_tm-ItemId2` FOREIGN KEY (`tm-ItemId`) REFERENCES `m11.2-order_items2` (`oi-OrderId`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m12-void_master`
--

LOCK TABLES `m12-void_master` WRITE;
/*!40000 ALTER TABLE `m12-void_master` DISABLE KEYS */;
INSERT INTO `m12-void_master` VALUES (11,16,NULL,NULL,'2026-11-12 19:43:22',25.00,25.00,1,10,'Cornetto - Vanilla','Post-Checkout','Cancelled'),(12,NULL,NULL,NULL,'2026-11-12 19:43:44',25.00,25.00,1,11,'Cornetto - Matcha','Pre-Checkout','Item removed from cart'),(13,NULL,NULL,NULL,'2026-11-12 19:43:53',25.00,50.00,2,11,'Cornetto - Matcha','Pre-Checkout','Cart cleared before checkout');
/*!40000 ALTER TABLE `m12-void_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m13-cakefamily_category`
--

DROP TABLE IF EXISTS `m13-cakefamily_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m13-cakefamily_category` (
  `cfc-Id` varchar(15) NOT NULL,
  `cfc-Name` varchar(200) NOT NULL,
  PRIMARY KEY (`cfc-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m13-cakefamily_category`
--

LOCK TABLES `m13-cakefamily_category` WRITE;
/*!40000 ALTER TABLE `m13-cakefamily_category` DISABLE KEYS */;
INSERT INTO `m13-cakefamily_category` VALUES ('Chicago','Chicago-Style Cheesecake'),('Classic','Classic Celebration Cake'),('Premium','Premium Celebration Cake');
/*!40000 ALTER TABLE `m13-cakefamily_category` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m13.2-cakefamily_item`
--

DROP TABLE IF EXISTS `m13.2-cakefamily_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m13.2-cakefamily_item` (
  `cfi-Id` int(11) NOT NULL AUTO_INCREMENT,
  `cfc-Id` varchar(15) NOT NULL,
  `rec-Id` varchar(15) NOT NULL,
  `cfi-Description` text NOT NULL,
  `cfi-Photopath` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`cfi-Id`),
  KEY `fkcf_rec-Id` (`rec-Id`),
  KEY `fkcf_cfc-Id` (`cfc-Id`),
  CONSTRAINT `fkcf_cfc-Id` FOREIGN KEY (`cfc-Id`) REFERENCES `m13-cakefamily_category` (`cfc-Id`),
  CONSTRAINT `fkcf_rec-Id` FOREIGN KEY (`rec-Id`) REFERENCES `m22-recipe_master` (`rec-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m13.2-cakefamily_item`
--

LOCK TABLES `m13.2-cakefamily_item` WRITE;
/*!40000 ALTER TABLE `m13.2-cakefamily_item` DISABLE KEYS */;
INSERT INTO `m13.2-cakefamily_item` VALUES (1,'Premium','PRE-RED-VEL','Savor moist, crimson-hued velvet layers paired with a rich and tangy cream cheese filling. Finished with smooth white frosting swirls and dark chocolate shards, this timeless favorite delivers an elegant balance of subtle cocoa and velvety sweetness.',NULL),(2,'Premium','PRE-CAR-CIN','Enjoy warmly spiced carrot and cinnamon cake layers generously filled with smooth, luscious cream cheese. Topped with piped frosting rosettes and charming mini carrot accents, every slice offers comforting homestyle flavor with a festive finish.',NULL),(3,'Premium','PRE-UBE-MAC','Delight in soft, aromatic purple yam cake crowned with a generous mound of sweet, tender macapuno coconut strings. Framed by delicate whipped cream rosettes, this Filipino classic blends earthy ube richness with creamy tropical sweetness.',NULL),(4,'Premium','PRE-DRU-MOI','Indulge in an intensely decadent chocolate cake infused with bold notes of brandy and whiskey for a sophisticated grown-up treat. Dusted with rich cocoa powder and boasting a fudgy, melt-in-your-mouth center, it is crafted for true dark chocolate enthusiasts.',NULL),(5,'Premium','PRE-TIR-CRE','Experience delicate, coffee-kissed cake layers enveloped in airy mascarpone-style cream and finished with a rich dusting of cocoa. Every forkful balances bold espresso aroma with velvety sweetness, making it an effortless crowd-pleaser for coffee lovers.',NULL),(6,'Premium','PRE-CHC-RUM','Treat yourself to rich chocolate cake layers elevated by warm hints of dark rum and luscious caramel. Coated in glossy dark chocolate ganache and topped with decadent truffle rosettes, this cake brings deep, celebratory indulgence to any occasion.',NULL),(7,'Classic','CLA-CHL-BLU','Indulge in a velvety, no-bake cream cheese filling layered over a buttery graham cracker crust and generously topped with sweet-tart blueberry compote. Served chilled in a convenient 6x2.5\" tin can, this refreshing classic offers the perfect balance of rich creaminess and fruity brightness in every spoonful.',NULL),(8,'Classic','CLA-CHL-MAN','Enjoy a tropical twist on a beloved classic featuring a smooth, creamy cheesecake base paired with a crisp graham crust and luscious ripe mango topping. Perfectly chilled in a 6x2.5\" tin can, every bite delivers a refreshing burst of sweet, sunny mango flavor that melts in your mouth.',NULL),(9,'Classic','CLA-CHL-STR','Treat yourself to a rich and silky chilled cheesecake set on a golden graham crust and crowned with a vibrant, ruby-red strawberry glaze. Packaged in a ready-to-enjoy 6x2.5\" tin can, this dessert combines tangy-sweet berry goodness with cool, creamy indulgence.',NULL),(10,'Classic','CLA-BBL-CHE','Enjoy a dense, oven-baked cream cheese cake bordered by snowy whipped cream and generously filled with glossy blueberry compote. Its rich, velvety texture pairs seamlessly with the bright, fruity tang of real blueberries in every bite.',NULL),(11,'Classic','CLA-BST-CHE','Savor a classic baked cheesecake crowned with a vibrant, ruby-red strawberry topping and framed by fluffy whipped cream. Combining creamy richness with sweet-tart berry freshness, this centerpiece dessert is both visually striking and deeply satisfying.',NULL),(12,'Classic','CLA-MAN-CAR','Delight in light, airy chiffon cake layered with silky caramel cream and topped with juicy, golden mango cubes. Finished with delicate cream rosettes, this refreshing creation delivers a harmonious blend of tropical sweetness and velvety caramel.',NULL),(13,'Classic','CLA-UBE-CAR','Experience fluffy purple yam chiffon cake coated in vibrant ube glaze and accented with whipped cream rosettes and caramel drops. Light yet deeply flavorful, it pairs classic Filipino ube richness with hints of sweet, buttery caramel.',NULL),(14,'Classic','CLA-YEM-CAR','Indulge in soft, cloud-like chiffon blanketed in smooth, golden yema custard frosting and garnished with caramel-topped cream swirls. Sweet, nostalgic, and melt-in-your-mouth tender, this beloved classic is made for joyful celebrations.',NULL),(15,'Chicago','CHI-BLU-CHE','Enjoy a creamy, golden-edged cheesecake set on a crisp graham crust and lavishly topped with dark, juicy blueberry compote. Each slice offers a satisfying contrast between luscious cream cheese richness and sweet-tart berry flavor.',NULL),(16,'Chicago','CHI-SMO-CHE','Dive into a decadent chocolate-swirled cheesecake crowned with toasted, gooey marshmallows, chocolate drizzle, and crunchy graham crumbs. Capturing all the nostalgic warmth of a campfire classic, this indulgent treat satisfies every sweet craving.',NULL),(17,'Chicago','CHI-MWC-CHE','Savor the refined harmony of earthy, premium green tea and creamy white chocolate swirled into a rich baked cheesecake. Topped with a smooth matcha glaze and delicate garnish, it offers a balanced, not-too-sweet finish for tea lovers.',NULL),(18,'Chicago','CHI-ALC-CHE','Treat yourself to a velvety white chocolate cheesecake generously blanketed in toasted, crunchy sliced almonds. Inspired by the iconic pastry flavor, every bite delivers a delightful contrast of nutty crunch and creamy sweetness.',NULL),(19,'Chicago','CHI-BCC-CHE','Enjoy the comforting flavors of ripe, sweet banana baked into a rich cream cheese base studded with melty chocolate chips. Finished with chocolate drizzles and banana accents, this hearty cheesecake turns a timeless pairing into pure decadence.',NULL),(20,'Chicago','CHI-UBE-CHE','Delight in a rich, creamy purple yam cheesecake crowned with sweet macapuno coconut strings and bordered by fluffy cream puffs. Combining velvety cheesecake texture with iconic Filipino flavors, this showstopper is both indulgent and comforting.',NULL),(21,'Chicago','CHI-ORO-CHE','Indulge in a rich cookies-and-cream cheesecake loaded with crushed chocolate sandwich cookies and topped with whole Oreo halves and dark ganache. Every creamy, chocolatey bite delivers the irresistible crunch and sweetness of everyone\'s favorite cookie.',NULL);
/*!40000 ALTER TABLE `m13.2-cakefamily_item` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m13.3-cakefamily_variant`
--

DROP TABLE IF EXISTS `m13.3-cakefamily_variant`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m13.3-cakefamily_variant` (
  `cfv-Id` int(11) NOT NULL AUTO_INCREMENT,
  `cfi-Id` int(11) NOT NULL,
  `recvar-Id` varchar(15) NOT NULL,
  `cfv-Height` varchar(15) NOT NULL,
  `cfv-Width` varchar(15) NOT NULL,
  `cfv-Price` decimal(10,2) NOT NULL,
  `cfv-Pax` varchar(20) NOT NULL,
  PRIMARY KEY (`cfv-Id`),
  KEY `fkcf_cfi-Id` (`cfi-Id`),
  KEY `fkcf_recvar-Id` (`recvar-Id`),
  CONSTRAINT `fkcf_cfi-Id` FOREIGN KEY (`cfi-Id`) REFERENCES `m13.2-cakefamily_item` (`cfi-Id`),
  CONSTRAINT `fkcf_recvar-Id` FOREIGN KEY (`recvar-Id`) REFERENCES `m222-recipe_variant3` (`recvar-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=58 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m13.3-cakefamily_variant`
--

LOCK TABLES `m13.3-cakefamily_variant` WRITE;
/*!40000 ALTER TABLE `m13.3-cakefamily_variant` DISABLE KEYS */;
INSERT INTO `m13.3-cakefamily_variant` VALUES (1,7,'CLA-B62-CHL','2.5 Inches','6 Inches',465.00,'4-6 Pax'),(2,8,'CLA-M62-CHL','2.5 Inches','6 Inches',465.00,'4-6 Pax'),(3,9,'CLA-S62-CHL','2.5 Inches','6 Inches',465.00,'4-6 Pax'),(4,10,'CLA-B62-BKD','2.5 Inches','6 Inches',650.00,'4-6 Pax'),(5,10,'CLA-B82-BKD','2.5 Inches','8 Inches',1200.00,'8-12 Pax'),(6,11,'CLA-S62-BKD','2.5 Inches','6 Inches',650.00,'4-6 Pax'),(7,11,'CLA-S82-BKD','2.5 Inches','8 Inches',1200.00,'8-12 Pax'),(8,12,'CLA-M62-CML','2 Inches','6 Inches',599.00,'4-6 Pax'),(9,12,'CLA-M63-CML','3 Inches','6 Inches',799.00,'6-8 Pax'),(10,12,'CLA-M64-CML','4 Inches','6 Inches',995.00,'8-10 Pax'),(11,12,'CLA-M82-CML','2 Inches','8 Inches',1150.00,'10-12 Pax'),(12,13,'CLA-U62-CML','2 Inches','6 Inches',599.00,'4-6 Pax'),(13,13,'CLA-U63-CML','3 Inches','6 Inches',799.00,'6-8 Pax'),(14,13,'CLA-U64-CML','4 Inches','6 Inches',995.00,'8-10 Pax'),(15,13,'CLA-U82-CML','2 Inches','8 Inches',1150.00,'10-12 Pax'),(16,14,'CLA-Y62-CML','2 Inches','6 Inches',599.00,'4-6 Pax'),(17,14,'CLA-Y63-CML','3 Inches','6 Inches',799.00,'6-8 Pax'),(18,14,'CLA-Y64-CML','4 Inches','6 Inches',995.00,'8-10 Pax'),(19,14,'CLA-Y82-CML','2 Inches','8 Inches',1150.00,'10-12 Pax'),(20,1,'PRE-R62-VEL','2 Inches','6 Inches',650.00,'4-6 Pax'),(21,1,'PRE-R63-VEL','3 Inches','6 Inches',850.00,'6-8 Pax'),(22,1,'PRE-R64-VEL','4 Inches','6 Inches',1045.00,'8-10 Pax'),(23,1,'PRE-R82-VEL','2 Inches','8 Inches',1200.00,'10-12 Pax'),(24,2,'PRE-C62-CIN','2 Inches','6 Inches',650.00,'4-6 Pax'),(25,2,'PRE-C63-CIN','3 Inches','6 Inches',850.00,'6-8 Pax'),(26,2,'PRE-C64-CIN','4 Inches','6 Inches',1045.00,'8-10 Pax'),(27,2,'PRE-C82-CIN','2 Inches','8 Inches',1200.00,'10-12 Pax'),(28,3,'PRE-U62-MCP','2 Inches','6 Inches',695.00,'4-6 Pax'),(29,3,'PRE-U63-MCP','3 Inches','6 Inches',895.00,'6-8 Pax'),(30,3,'PRE-U64-MCP','4 Inches','6 Inches',1099.00,'8-10 Pax'),(31,3,'PRE-U82-MCP','2 Inches','8 Inches',1250.00,'10-12 Pax'),(32,4,'PRE-D62-MCH','2 Inches','6 Inches',795.00,'4-6 Pax'),(33,4,'PRE-D63-MCH','3 Inches','6 Inches',1085.00,'6-8 Pax'),(34,4,'PRE-D64-MCH','4 Inches','6 Inches',1295.00,'8-10 Pax'),(35,4,'PRE-D82-MCH','2 Inches','8 Inches',1445.00,'10-12 Pax'),(36,5,'PRE-T62-CCC','2 Inches','6 Inches',795.00,'4-6 Pax'),(37,5,'PRE-T63-CCC','3 Inches','6 Inches',1085.00,'6-8 Pax'),(38,5,'PRE-T64-CCC','4 Inches','6 Inches',1295.00,'8-10 Pax'),(39,5,'PRE-T82-CCC','2 Inches','8 Inches',1445.00,'10-12 Pax'),(40,6,'PRE-R62-RMC','2 Inches','6 Inches',795.00,'4-6 Pax'),(41,6,'PRE-R63-RMC','3 Inches','6 Inches',1085.00,'6-8 Pax'),(42,6,'PRE-R64-RMC','4 Inches','6 Inches',1295.00,'8-10 Pax'),(43,6,'PRE-R82-RMC','2 Inches','8 Inches',1445.00,'10-12 Pax'),(44,21,'CHI-8IN-ORO','8 Inches','8 Inches',1200.00,'8-12 Pax'),(45,21,'CHI-6IN-ORO','6 Inches','6 Inches',650.00,'4-6 Pax'),(46,15,'CHI-8IN-BLU','8 Inches','8 Inches',1200.00,'8-12 Pax'),(47,15,'CHI-6IN-BLU','6 Inches','6 Inches',650.00,'4-6 Pax'),(48,16,'CHI-8IN-SMO','8 Inches','8 Inches',1200.00,'8-12 Pax'),(49,16,'CHI-6IN-SMO','6 Inches','6 Inches',650.00,'4-6 Pax'),(50,18,'CHI-8IN-ALC','8 Inches','8 Inches',1350.00,'8-12 Pax'),(51,18,'CHI-6IN-ALC','6 Inches','6 Inches',700.00,'4-6 Pax'),(52,17,'CHI-8IN-MWC','8 Inches','8 Inches',1250.00,'8-12 Pax'),(53,17,'CHI-6IN-MWC','6 Inches','6 Inches',675.00,'4-6 Pax'),(54,19,'CHI-8IN-BCC','8 Inches','8 Inches',1200.00,'8-12 Pax'),(55,19,'CHI-6IN-BCC','6 Inches','6 Inches',650.00,'4-6 Pax'),(56,20,'CHI-8IN-UBE','8 Inches','8 Inches',1300.00,'8-12 Pax'),(57,20,'CHI-6IN-UBE','6 Inches','6 Inches',675.00,'4-6 Pax');
/*!40000 ALTER TABLE `m13.3-cakefamily_variant` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m13.4-cakefamily_stock`
--

DROP TABLE IF EXISTS `m13.4-cakefamily_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m13.4-cakefamily_stock` (
  `cfs-Id` int(11) NOT NULL AUTO_INCREMENT,
  `cfv-Id` int(11) NOT NULL,
  `kdr-Id` int(11) NOT NULL,
  `cfs-Expiry` date NOT NULL,
  `cfs-Qty` int(11) NOT NULL,
  PRIMARY KEY (`cfs-Id`),
  KEY `fk_cfv` (`cfv-Id`),
  KEY `idx_cfs_kdr` (`kdr-Id`),
  CONSTRAINT `fk_cfv` FOREIGN KEY (`cfv-Id`) REFERENCES `m13.3-cakefamily_variant` (`cfv-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m13.4-cakefamily_stock`
--

LOCK TABLES `m13.4-cakefamily_stock` WRITE;
/*!40000 ALTER TABLE `m13.4-cakefamily_stock` DISABLE KEYS */;
/*!40000 ALTER TABLE `m13.4-cakefamily_stock` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m13.5-custom_cake_family`
--

DROP TABLE IF EXISTS `m13.5-custom_cake_family`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m13.5-custom_cake_family` (
  `ccf-Id` int(11) NOT NULL AUTO_INCREMENT,
  `ccf-Name` varchar(100) NOT NULL,
  `rec-Id` varchar(15) NOT NULL,
  `ccf-ShownIn` int(11) DEFAULT NULL,
  PRIMARY KEY (`ccf-Id`),
  KEY `fk_rec` (`rec-Id`),
  KEY `fk_ccf_shownin` (`ccf-ShownIn`),
  CONSTRAINT `fk_ccf_shownin` FOREIGN KEY (`ccf-ShownIn`) REFERENCES `m13.5-custom_cake_family` (`ccf-Id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rec` FOREIGN KEY (`rec-Id`) REFERENCES `m22-recipe_master` (`rec-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m13.5-custom_cake_family`
--

LOCK TABLES `m13.5-custom_cake_family` WRITE;
/*!40000 ALTER TABLE `m13.5-custom_cake_family` DISABLE KEYS */;
INSERT INTO `m13.5-custom_cake_family` VALUES (1,'1-Tier Base Mini Cake','CUS-1TR-MIN',NULL),(2,'1-Tier Base Round Cake','CUS-1TR-RD6',NULL),(3,'1-Tier Base 8d Round Cake','CUS-1TR-RD8',2),(4,'2-Tier Base Mini Cake','CUS-2TR-MIN',NULL),(5,'2-Tier Base Round Cake','CUS-2TR-RND',NULL),(6,'Chocolate Bento Cake','CUS-CHC-BNT',NULL),(7,'Red Velvet Bento Cake','CUS-RDV-BNT',NULL),(8,'Base Rectangle Cake','CUS-REC-CAK',NULL),(9,'Base Square Cake','CUS-SQR-CAK',NULL),(16,'2-Tier Base 6d Round Cake','CUS-2TR-RD6',5);
/*!40000 ALTER TABLE `m13.5-custom_cake_family` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m13.6-custom_cake_variant`
--

DROP TABLE IF EXISTS `m13.6-custom_cake_variant`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m13.6-custom_cake_variant` (
  `ccv-Id` int(11) NOT NULL AUTO_INCREMENT,
  `ccf-Id` int(11) NOT NULL,
  `recvar-Id` varchar(15) NOT NULL,
  `ccv-variant` varchar(50) NOT NULL,
  `ccv-Price` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`ccv-Id`),
  KEY `fkccf` (`ccf-Id`),
  KEY `fkrecvar` (`recvar-Id`),
  CONSTRAINT `fkccf` FOREIGN KEY (`ccf-Id`) REFERENCES `m13.5-custom_cake_family` (`ccf-Id`),
  CONSTRAINT `fkrecvar` FOREIGN KEY (`recvar-Id`) REFERENCES `m222-recipe_variant3` (`recvar-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=143 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m13.6-custom_cake_variant`
--

LOCK TABLES `m13.6-custom_cake_variant` WRITE;
/*!40000 ALTER TABLE `m13.6-custom_cake_variant` DISABLE KEYS */;
INSERT INTO `m13.6-custom_cake_variant` VALUES (1,1,'MIN-3X3-BTR','3x3 Buttercream',250.00),(2,1,'MIN-3X3-FLF','3x3 Full Fondant',350.00),(3,1,'MIN-3X3-SMF','3x3 Semi Fondant',300.00),(4,1,'MIN-3X4-BTR','3x4 Buttercream',320.00),(5,1,'MIN-3X4-FLF','3x4 Full Fondant',450.00),(6,1,'MIN-3X4-SMF','3x4 Semi Fondant',380.00),(7,1,'MIN-4X3-BTR','4x3 Buttercream',350.00),(8,1,'MIN-4X3-FLF','4x3 Full Fondant',490.00),(9,1,'MIN-4X3-SMF','4x3 Semi Fondant',420.00),(10,1,'MIN-4X4-BTR','4x4 Buttercream',450.00),(11,1,'MIN-4X4-FLF','4x4 Full Fondant',630.00),(12,1,'MIN-4X4-SMF','4x4 Semi Fondant',540.00),(13,1,'MIN-4X5-BTR','4x5 Buttercream',550.00),(14,1,'MIN-4X5-FLF','4x5 Full Fondant',770.00),(15,1,'MIN-4X5-SMF','4x5 Semi Fondant',660.00),(16,2,'RD6-6X2-BTR','6x2 Buttercream',650.00),(17,2,'RD6-6X2-FLF','6x2 Full Fondant',910.00),(18,2,'RD6-6X2-SMF','6x2 Semi Fondant',780.00),(19,2,'RD6-6X3-BTR','6x3 Buttercream',850.00),(20,2,'RD6-6X3-FLF','6x3 Full Fondant',1190.00),(21,2,'RD6-6X3-SMF','6x3 Semi Fondant',1020.00),(22,2,'RD6-6X4-BTR','6x4 Buttercream',1050.00),(23,2,'RD6-6X4-FLF','6x4 Full Fondant',1470.00),(24,2,'RD6-6X4-SMF','6x4 Semi Fondant',1260.00),(25,2,'RD6-6X5-BTR','6x5 Buttercream',1250.00),(26,2,'RD6-6X5-FLF','6x5 Full Fondant',1750.00),(27,2,'RD6-6X5-SMF','6x5 Semi Fondant',1500.00),(28,2,'RD6-6X6-BTR','6x6 Buttercream',1450.00),(29,2,'RD6-6X6-FLF','6x6 Full Fondant',2030.00),(30,2,'RD6-6X6-SMF','6x6 Semi Fondant',1740.00),(31,2,'RD6-6X7-BTR','6x7 Buttercream',1650.00),(32,2,'RD6-6X7-FLF','6x7 Full Fondant',2310.00),(33,3,'RD6-6X7-SMF','6x7 Semi Fondant',1980.00),(34,3,'RD8-8X2-BTR','8x2 Buttercream',1200.00),(35,3,'RD8-8X2-FLF','8x2 Full Fondant',1680.00),(36,3,'RD8-8X2-SMF','8x2 Semi Fondant',1440.00),(37,3,'RD8-8X3-BTR','8x3 Buttercream',1550.00),(38,3,'RD8-8X3-FLF','8x3 Full Fondant',2170.00),(39,3,'RD8-8X3-SMF','8x3 Semi Fondant',1860.00),(40,3,'RD8-8X4-BTR','8x4 Buttercream',1900.00),(41,3,'RD8-8X4-FLF','8x4 Full Fondant',2660.00),(42,3,'RD8-8X4-SMF','8x4 Semi Fondant',2280.00),(43,3,'RD8-8X5-BTR','8x5 Buttercream',2250.00),(44,3,'RD8-8X5-FLF','8x5 Full Fondant',3150.00),(45,3,'RD8-8X5-SMF','8x5 Semi Fondant',2700.00),(46,3,'RD8-8X6-BTR','8x6 Buttercream',2600.00),(47,3,'RD8-8X6-FLF','8x6 Full Fondant',3640.00),(48,3,'RD8-8X6-SMF','8x6 Semi Fondant',3120.00),(49,3,'RD8-8X7-BTR','8x7 Buttercream',2950.00),(50,3,'RD8-8X7-FLF','8x7 Full Fondant',4130.00),(51,3,'RD8-8X7-SMF','8x7 Semi Fondant',3540.00),(52,4,'MIN-B33-ALL','3x3/4x3 All Fondant',840.00),(53,4,'MIN-B33-SMF','3x3/4x3 Semi Fondant',720.00),(54,4,'MIN-B44-ALL','3x4/4x4 All Fondant',1080.00),(55,4,'MIN-B44-SMF','3x4/4x4 Semi Fondant',920.00),(56,5,'R2T-644-ALL','6x4/8x4 All Fondant',4130.00),(57,5,'R2T-644-BTR','6x4/8x4 Buttercream',2950.00),(58,5,'R2T-646-ALL','6x4/8x5 All Fondant',4620.00),(59,5,'R2T-646-BTR','6x4/8x5 Buttercream',3300.00),(60,5,'R2T-654-ALL','6x5/8x4 All Fondant',4410.00),(61,5,'R2T-654-BTR','6x5/8x4 Buttercream',3150.00),(62,5,'R2T-655-ALL','6x5/8x5 All Fondant',4900.00),(63,5,'R2T-655-BTR','6x5/8x5 Buttercream',3500.00),(64,5,'R2T-665-ALL','6x6/8x5 All Fondant',5180.00),(65,5,'R2T-665-BTR','6x6/8x5 Buttercream',3700.00),(66,5,'R2T-666-ALL','6x6/8x6 All Fondant',5670.00),(67,5,'R2T-666-BTR','6x6/8x6 Buttercream',4050.00),(68,5,'R2T-676-ALL','6x7/8x6 All Fondant',5950.00),(69,5,'R2T-676-BTR','6x7/8x6 Buttercream',4250.00),(70,5,'R2T-677-ALL','6x7/8x7 All Fondant',6440.00),(71,5,'R2T-677-BTR','6x7/8x7 Buttercream',4600.00),(72,6,'BNT-C42-ALL','4x2 All Fondant',390.00),(73,6,'BNT-C42-I2D','4x2 Icing with 2D',280.00),(74,7,'BNT-R42-ALL','4x2 All Fondant',420.00),(75,7,'BNT-R42-I2D','4x2 Icing with 2D',300.00),(76,8,'REC-192-BTR','12x9x2.5 Buttercream',2800.00),(77,8,'REC-192-FLF','12x9x2.5 Full Fondant',3920.00),(78,8,'REC-192-SMF','12x9x2.5 Semi Fondant',3360.00),(79,8,'REC-962-BTR','9x6x2.5 Buttercream',1400.00),(80,8,'REC-962-FLF','9x6x2.5 Full Fondant',1960.00),(81,8,'REC-962-SMF','9x6x2.5 Semi Fondant',1680.00),(82,9,'SQR-662-BTR','6x6x2.5 Buttercream',950.00),(83,9,'SQR-662-FLF','6x6x2.5 Full Fondant',1330.00),(84,9,'SQR-662-SMF','6x6x2.5 Semi Fondant',1140.00),(85,9,'SQR-882-BTR','8x8x2.5 Buttercream',1750.00),(86,9,'SQR-882-FLF','8x8x2.5 Full Fondant',2450.00),(87,9,'SQR-882-SMF','8x8x2.5 Semi Fondant',2100.00),(128,16,'R26-433-ALL','4x3/6x3 All Fondant',1680.00),(129,16,'R26-433-BTR','4x3/6x3 Buttercream',1200.00),(130,16,'R26-434-ALL','4x3/6x4 All Fondant',1960.00),(131,16,'R26-434-BTR','4x3/6x4 Buttercream',1400.00),(132,16,'R26-444-ALL','4x4/6x4 All Fondant',2100.00),(133,16,'R26-444-BTR','4x4/6x4 Buttercream',1500.00),(134,16,'R26-445-ALL','4x4/6x5 All Fondant',2380.00),(135,16,'R26-445-BTR','4x4/6x5 Buttercream',1700.00),(136,16,'R26-455-ALL','4x5/6x5 All Fondant',2520.00),(137,16,'R26-455-BTR','4x5/6x5 Buttercream',1800.00),(138,16,'R26-456-ALL','4x5/6x6 All Fondant',2800.00),(139,16,'R26-456-BTR','4x5/6x6 Buttercream',2000.00);
/*!40000 ALTER TABLE `m13.6-custom_cake_variant` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m13.7-custom_cake_addition`
--

DROP TABLE IF EXISTS `m13.7-custom_cake_addition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m13.7-custom_cake_addition` (
  `cca-Id` int(11) NOT NULL AUTO_INCREMENT,
  `cca-Product-Id` varchar(100) NOT NULL,
  `cca-ProductName` varchar(100) NOT NULL,
  `cca-side` varchar(100) NOT NULL,
  `cca-Color` varchar(100) NOT NULL,
  `cca-Toppings` varchar(100) NOT NULL,
  `cca-Message` varchar(255) NOT NULL,
  `cca-Design` text DEFAULT NULL,
  PRIMARY KEY (`cca-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m13.7-custom_cake_addition`
--

LOCK TABLES `m13.7-custom_cake_addition` WRITE;
/*!40000 ALTER TABLE `m13.7-custom_cake_addition` DISABLE KEYS */;
/*!40000 ALTER TABLE `m13.7-custom_cake_addition` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m14-kioskcart_master`
--

DROP TABLE IF EXISTS `m14-kioskcart_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m14-kioskcart_master` (
  `kcm-OrderId` int(11) NOT NULL AUTO_INCREMENT,
  `kcm-OrderTicketNo` int(50) NOT NULL,
  `kcm-OrderDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `kcm-OrderAmountDue` double(10,2) NOT NULL,
  `kcm-OrderStatus` text NOT NULL,
  `kcm-ClientName` varchar(100) DEFAULT NULL,
  `kcm-ClientContact` varchar(20) DEFAULT NULL,
  `kcm-ClientAddress` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`kcm-OrderId`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m14-kioskcart_master`
--

LOCK TABLES `m14-kioskcart_master` WRITE;
/*!40000 ALTER TABLE `m14-kioskcart_master` DISABLE KEYS */;
INSERT INTO `m14-kioskcart_master` VALUES (1,1,'2026-11-24 03:49:55',930.00,'Paid',NULL,NULL,NULL),(2,2,'2026-11-24 03:56:10',1300.00,'Payment Pending',NULL,NULL,NULL),(3,3,'2026-11-24 04:01:15',930.00,'Payment Pending',NULL,NULL,NULL),(4,4,'2026-11-24 04:04:53',465.00,'Payment Pending',NULL,NULL,NULL),(5,5,'2026-11-24 06:01:51',930.00,'Payment Pending',NULL,NULL,NULL),(6,6,'2026-11-24 06:15:02',1395.00,'Payment Pending',NULL,NULL,NULL),(7,1,'2026-12-05 08:25:28',465.00,'Payment Pending',NULL,NULL,NULL);
/*!40000 ALTER TABLE `m14-kioskcart_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m14.2-kioskcart_item`
--

DROP TABLE IF EXISTS `m14.2-kioskcart_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m14.2-kioskcart_item` (
  `kci-ItemId` int(11) NOT NULL AUTO_INCREMENT,
  `kcm-OrderId` int(11) NOT NULL,
  `kci-ProductId` varchar(255) NOT NULL,
  `kci-ProductName` varchar(255) NOT NULL,
  `kci-Quantity` int(50) NOT NULL,
  `kci-UnitPrice` double(10,2) NOT NULL,
  `kci-LineTotal` double(10,2) NOT NULL,
  `kci-ClientName` varchar(100) DEFAULT NULL,
  `kci-ClientContact` varchar(20) DEFAULT NULL,
  `kci-ClientAddress` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`kci-ItemId`),
  KEY `fkc_kcm-OrderId` (`kcm-OrderId`),
  CONSTRAINT `fkc_kcm-OrderId` FOREIGN KEY (`kcm-OrderId`) REFERENCES `m14-kioskcart_master` (`kcm-OrderId`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m14.2-kioskcart_item`
--

LOCK TABLES `m14.2-kioskcart_item` WRITE;
/*!40000 ALTER TABLE `m14.2-kioskcart_item` DISABLE KEYS */;
INSERT INTO `m14.2-kioskcart_item` VALUES (1,1,'CLA-B62-CHL','Chilled Blueberry Cheesecake - 6x2.5',1,465.00,465.00,'Mateo Gabriel Santos','912121212','Barangay Poblacion, Makati City,'),(2,1,'CLA-B62-CHL','Chilled Blueberry Cheesecake - 6x2.5',1,465.00,465.00,'Mateo Gabriel Santos','912121212','Barangay Poblacion, Makati City,'),(3,2,'PRE-R62-VEL','Red Velvet Cake - 6x2',1,650.00,650.00,'Clarissa Mae Reyes','912121212','Sampaguita Avenue, Barangay Lahug'),(4,2,'PRE-R62-VEL','Red Velvet Cake - 6x2',1,650.00,650.00,'Clarissa Mae Reyes','912121212','Sampaguita Avenue, Barangay Lahug'),(5,3,'CLA-B62-CHL','Chilled Blueberry Cheesecake - 6x2.5',2,465.00,930.00,'Rafael Antonio Villanueva','912121212','Barangay Bucana, Davao City,');
/*!40000 ALTER TABLE `m14.2-kioskcart_item` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m14.3-kiosktransaction_master`
--

DROP TABLE IF EXISTS `m14.3-kiosktransaction_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m14.3-kiosktransaction_master` (
  `ktm-TransactionId` int(11) NOT NULL AUTO_INCREMENT,
  `kcm-OrderId` int(11) NOT NULL,
  `ktm-InvoiceNo` varchar(250) NOT NULL,
  `ktm-TransactionDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `ktm-AmountDue` double(10,2) NOT NULL,
  `ktm-AmountTendered` double(10,2) NOT NULL,
  `ktm-Change` double(10,2) NOT NULL,
  `ktm-PaymentMode` text NOT NULL,
  `ktm-ReferenceNo` varchar(250) NOT NULL,
  `ktm-Status` text NOT NULL,
  `szm-zreportId` int(11) DEFAULT NULL,
  `ua-userID` int(11) DEFAULT NULL,
  PRIMARY KEY (`ktm-TransactionId`),
  KEY `fkt_kcm-OrderId` (`kcm-OrderId`),
  KEY `idx_ktm_shift` (`szm-zreportId`),
  KEY `idx_ktm_user` (`ua-userID`),
  CONSTRAINT `fk_ktm_shift` FOREIGN KEY (`szm-zreportId`) REFERENCES `m17.2-shift_zmaster` (`szm-zreportId`),
  CONSTRAINT `fk_ktm_user` FOREIGN KEY (`ua-userID`) REFERENCES `m15-user_account` (`ua-userID`),
  CONSTRAINT `fkt_kcm-OrderId` FOREIGN KEY (`kcm-OrderId`) REFERENCES `m14-kioskcart_master` (`kcm-OrderId`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m14.3-kiosktransaction_master`
--

LOCK TABLES `m14.3-kiosktransaction_master` WRITE;
/*!40000 ALTER TABLE `m14.3-kiosktransaction_master` DISABLE KEYS */;
INSERT INTO `m14.3-kiosktransaction_master` VALUES (1,1,'KS-20261208-001','2026-12-08 15:53:02',930.00,930.00,0.00,'Cash','','Completed',NULL,NULL);
/*!40000 ALTER TABLE `m14.3-kiosktransaction_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m14.4-kioskorder_master`
--

DROP TABLE IF EXISTS `m14.4-kioskorder_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m14.4-kioskorder_master` (
  `kom-OrderId` int(11) NOT NULL AUTO_INCREMENT,
  `ktm-TransactionId` int(11) NOT NULL,
  `kom-Status` text NOT NULL,
  `kom-CompletedAt` datetime DEFAULT NULL,
  `ua-userID` int(11) DEFAULT NULL,
  PRIMARY KEY (`kom-OrderId`),
  KEY `fk_trId` (`ktm-TransactionId`),
  CONSTRAINT `fk_trId` FOREIGN KEY (`ktm-TransactionId`) REFERENCES `m14.3-kiosktransaction_master` (`ktm-TransactionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m14.4-kioskorder_master`
--

LOCK TABLES `m14.4-kioskorder_master` WRITE;
/*!40000 ALTER TABLE `m14.4-kioskorder_master` DISABLE KEYS */;
/*!40000 ALTER TABLE `m14.4-kioskorder_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m14.5-kioskvoid_master`
--

DROP TABLE IF EXISTS `m14.5-kioskvoid_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m14.5-kioskvoid_master` (
  `kvm-Id` int(11) NOT NULL AUTO_INCREMENT,
  `ktm-TransactionId` int(11) DEFAULT NULL,
  `kcm-OrderId` int(11) DEFAULT NULL,
  `kvm-Transactiondate` datetime NOT NULL DEFAULT current_timestamp(),
  `kvm-UnitPrice` decimal(10,2) NOT NULL,
  `kvm-LineTotal` decimal(10,2) NOT NULL,
  `kvm-Quantity` int(10) NOT NULL,
  `kvm-ProductId` varchar(100) NOT NULL,
  `kvm-ProductName` varchar(100) NOT NULL,
  `kvm-VoidType` text NOT NULL,
  `kvm-Reason` varchar(255) NOT NULL,
  `kci-ItemId` int(11) DEFAULT NULL,
  `kcc-Id` int(11) DEFAULT NULL,
  `ua-userID` int(11) DEFAULT NULL,
  PRIMARY KEY (`kvm-Id`),
  KEY `fkktm` (`ktm-TransactionId`),
  KEY `idx_kvm_order` (`kcm-OrderId`),
  KEY `idx_kvm_date` (`kvm-Transactiondate`),
  CONSTRAINT `fk_kvm_order` FOREIGN KEY (`kcm-OrderId`) REFERENCES `m14-kioskcart_master` (`kcm-OrderId`),
  CONSTRAINT `fkktm` FOREIGN KEY (`ktm-TransactionId`) REFERENCES `m14.3-kiosktransaction_master` (`ktm-TransactionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m14.5-kioskvoid_master`
--

LOCK TABLES `m14.5-kioskvoid_master` WRITE;
/*!40000 ALTER TABLE `m14.5-kioskvoid_master` DISABLE KEYS */;
/*!40000 ALTER TABLE `m14.5-kioskvoid_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m14.6-kcustom_cart_item`
--

DROP TABLE IF EXISTS `m14.6-kcustom_cart_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m14.6-kcustom_cart_item` (
  `kcc-Id` int(11) NOT NULL AUTO_INCREMENT,
  `kcm-OrderId` int(11) NOT NULL,
  `cca-Id` int(11) NOT NULL,
  `kcc-Qty` int(10) NOT NULL,
  `kcc-UnitPrice` decimal(10,2) NOT NULL,
  `kcc-LineTotal` decimal(10,2) NOT NULL,
  PRIMARY KEY (`kcc-Id`),
  KEY `fkkcm` (`kcm-OrderId`),
  KEY `fkcca` (`cca-Id`),
  CONSTRAINT `fkcca` FOREIGN KEY (`cca-Id`) REFERENCES `m13.7-custom_cake_addition` (`cca-Id`),
  CONSTRAINT `fkkcm` FOREIGN KEY (`kcm-OrderId`) REFERENCES `m14-kioskcart_master` (`kcm-OrderId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m14.6-kcustom_cart_item`
--

LOCK TABLES `m14.6-kcustom_cart_item` WRITE;
/*!40000 ALTER TABLE `m14.6-kcustom_cart_item` DISABLE KEYS */;
/*!40000 ALTER TABLE `m14.6-kcustom_cart_item` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m15-user_account`
--

DROP TABLE IF EXISTS `m15-user_account`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m15-user_account` (
  `ua-userID` int(11) NOT NULL AUTO_INCREMENT,
  `bs-SystemId` int(10) DEFAULT NULL,
  `ua-fullName` varchar(100) NOT NULL,
  `ua-username` varchar(50) NOT NULL,
  `ua-passwordHash` varchar(255) NOT NULL,
  `ua-userRole` varchar(30) NOT NULL,
  `ua-is_active` tinyint(1) NOT NULL DEFAULT 1,
  `ua-createdAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `ua-updatedAt` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`ua-userID`),
  KEY `fk_bs-SystemId` (`bs-SystemId`),
  CONSTRAINT `fk_bs-SystemId` FOREIGN KEY (`bs-SystemId`) REFERENCES `m18.2-branch_system` (`bs-systemId`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m15-user_account`
--

LOCK TABLES `m15-user_account` WRITE;
/*!40000 ALTER TABLE `m15-user_account` DISABLE KEYS */;
INSERT INTO `m15-user_account` VALUES (1,NULL,'Grace Lourdes Arrojo','glArrojo1','$2y$10$5a2dIRM7bKabGh0wV5QiW.gHURlm3yq3Yq98cK6BzlUbNGmyOFFUW','owner',1,'2026-12-07 19:27:54','2026-12-07 19:27:54'),(2,NULL,'Patricia Mae Santos','pmsantos5','$2y$10$XxhHtR0faAW.KIgSrt1Fg.I3DpEZwbJ5lvdY3TR4Fqb6LbOE8owoy','admin',1,'2026-12-07 19:28:56','2026-12-07 19:28:56'),(3,NULL,'Jericho Bautista','jerichob','$2y$10$cpAw0Put9R0sEbPXNj2lAe4MQz.wQjSrYhpfEUEMEuEeyTJci2psK','admin',1,'2026-12-07 19:29:35','2026-12-07 20:15:34'),(4,NULL,'Clarrisa Mendoza','clarrisyM','$2y$10$Pn1QnprvaO/svVg9iBf1juaXBgjjnrnp/wcSKwXezLbo5g5A67OEO','Retail Manager',1,'2026-12-08 04:39:01','2026-12-08 04:39:01'),(5,NULL,'Bryan Carlo Reyes','bcr289','$2y$10$iT8kgCPp4RNt9laCeZcgT.G1YWa067jU2vvbLieUIUxnYXeFIH9Oy','Retail Manager',1,'2026-12-08 04:39:26','2026-12-08 04:39:26'),(6,NULL,'Angelica Rose Dela Cruz','ardelacruz','$2y$10$L9.o6SfkftxvMJO.MAd6Y.e0v.uXpQRjpNNsmcFV9WhTZvO6dKaBK','Retail Cashier',1,'2026-12-08 04:39:48','2026-12-08 04:39:48'),(7,NULL,'Kristine Joy Ramos','kjramos24','$2y$10$jmaBWlbskIOmNE2rGWTa1..AaymWUrJQwxOg3ReqDcdahjwKJqukq','Retail Cashier',1,'2026-12-08 04:40:28','2026-12-08 04:40:28'),(8,NULL,'Mark Navarro','navarromark','$2y$10$OTDn4COrxK2s7Ir2hFjPQ.84wFnpQ79XnzWhtuEH2.yfKtguUH6LO','Retail Cashier',1,'2026-12-08 04:41:43','2026-12-08 04:41:43');
/*!40000 ALTER TABLE `m15-user_account` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m16_shift_xmaster`
--

DROP TABLE IF EXISTS `m16_shift_xmaster`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m16_shift_xmaster` (
  `sxm-shiftId` int(11) NOT NULL AUTO_INCREMENT,
  `ua-userID` int(11) NOT NULL,
  `dzm-zReportID` int(11) DEFAULT NULL,
  `sxm-businessDate` date NOT NULL,
  `sxm-cashOpening` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sxm-cashExpected` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sxm-cashCounted` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sxm-cashVariance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sxm-openedTime` timestamp NOT NULL DEFAULT current_timestamp(),
  `sxm-closedTime` timestamp NULL DEFAULT NULL,
  `sxm-status` varchar(15) NOT NULL DEFAULT 'Open',
  PRIMARY KEY (`sxm-shiftId`),
  KEY `fk_ua-userID` (`ua-userID`),
  KEY `idx_sxm_businessDate` (`sxm-businessDate`),
  KEY `fk_shift_zreport` (`dzm-zReportID`),
  CONSTRAINT `fk_shift_zreport` FOREIGN KEY (`dzm-zReportID`) REFERENCES `m17-day_zmaster` (`dzm-zReportID`) ON UPDATE CASCADE,
  CONSTRAINT `fk_ua-userID` FOREIGN KEY (`ua-userID`) REFERENCES `m15-user_account` (`ua-userID`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m16_shift_xmaster`
--

LOCK TABLES `m16_shift_xmaster` WRITE;
/*!40000 ALTER TABLE `m16_shift_xmaster` DISABLE KEYS */;
/*!40000 ALTER TABLE `m16_shift_xmaster` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m17-day_zmaster`
--

DROP TABLE IF EXISTS `m17-day_zmaster`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m17-day_zmaster` (
  `dzm-zReportID` int(11) NOT NULL AUTO_INCREMENT,
  `dzm-BusinessDate` date NOT NULL,
  `dzm-PrevGrandTotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `dzm-DayNetSales` decimal(12,2) NOT NULL DEFAULT 0.00,
  `dzm-NewGrandTotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `dzm-GeneratedDate` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`dzm-zReportID`),
  UNIQUE KEY `uq_dzm_business_date` (`dzm-BusinessDate`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m17-day_zmaster`
--

LOCK TABLES `m17-day_zmaster` WRITE;
/*!40000 ALTER TABLE `m17-day_zmaster` DISABLE KEYS */;
/*!40000 ALTER TABLE `m17-day_zmaster` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m17.2-shift_zmaster`
--

DROP TABLE IF EXISTS `m17.2-shift_zmaster`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m17.2-shift_zmaster` (
  `szm-zreportId` int(11) NOT NULL AUTO_INCREMENT,
  `ua-userID` int(11) DEFAULT NULL,
  `ktm-TransactionId` int(11) DEFAULT NULL,
  `szm-BusinessDate` date NOT NULL,
  `szm-CashOpening` decimal(10,2) NOT NULL DEFAULT 0.00,
  `szm-CashExpected` decimal(10,2) NOT NULL DEFAULT 0.00,
  `szm-CashCounted` decimal(10,2) NOT NULL DEFAULT 0.00,
  `szm-CashVariance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `szm-OpenedTime` timestamp NOT NULL DEFAULT current_timestamp(),
  `szm-ClosedTime` timestamp NULL DEFAULT NULL,
  `szm-PrevGrandTotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `szm-DayNetSales` decimal(12,2) NOT NULL DEFAULT 0.00,
  `szm-NewGrandTotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `szm-GeneratedDate` timestamp NULL DEFAULT NULL,
  `szm-Status` varchar(15) NOT NULL DEFAULT 'Open',
  PRIMARY KEY (`szm-zreportId`),
  KEY `fkti` (`ktm-TransactionId`),
  KEY `idx_szm_business_date` (`szm-BusinessDate`),
  KEY `idx_szm_user` (`ua-userID`),
  CONSTRAINT `fk_szm_user` FOREIGN KEY (`ua-userID`) REFERENCES `m15-user_account` (`ua-userID`),
  CONSTRAINT `fkti` FOREIGN KEY (`ktm-TransactionId`) REFERENCES `m14.3-kiosktransaction_master` (`ktm-TransactionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m17.2-shift_zmaster`
--

LOCK TABLES `m17.2-shift_zmaster` WRITE;
/*!40000 ALTER TABLE `m17.2-shift_zmaster` DISABLE KEYS */;
/*!40000 ALTER TABLE `m17.2-shift_zmaster` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m18-branch_master`
--

DROP TABLE IF EXISTS `m18-branch_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m18-branch_master` (
  `bm-BranchId` varchar(10) NOT NULL,
  `bm-BranchName` varchar(35) NOT NULL,
  `bm-BranchAddress` varchar(100) NOT NULL,
  PRIMARY KEY (`bm-BranchId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m18-branch_master`
--

LOCK TABLES `m18-branch_master` WRITE;
/*!40000 ALTER TABLE `m18-branch_master` DISABLE KEYS */;
INSERT INTO `m18-branch_master` VALUES ('HG-ANNX','Bakeshop-Annex','Hidden Garden Annex, Bulala Centro, Vigan City'),('HG-MAIN','RetailStall-HiddenGarden','Hidden Garden Vigan, Bulala Centro, Vigan City');
/*!40000 ALTER TABLE `m18-branch_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m18.2-branch_system`
--

DROP TABLE IF EXISTS `m18.2-branch_system`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m18.2-branch_system` (
  `bs-systemId` int(10) NOT NULL,
  `bm-BranchId` varchar(10) DEFAULT NULL,
  `bs-SystemName` varchar(20) NOT NULL,
  PRIMARY KEY (`bs-systemId`),
  KEY `fk_bm-BranchId` (`bm-BranchId`),
  CONSTRAINT `fk_bm-BranchId` FOREIGN KEY (`bm-BranchId`) REFERENCES `m18-branch_master` (`bm-BranchId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m18.2-branch_system`
--

LOCK TABLES `m18.2-branch_system` WRITE;
/*!40000 ALTER TABLE `m18.2-branch_system` DISABLE KEYS */;
INSERT INTO `m18.2-branch_system` VALUES (1,'HG-ANNX','Inventory'),(2,NULL,'Sales'),(3,'HG-MAIN','PoS-Retail'),(4,NULL,'Kiosk'),(5,'HG-ANNX','PoS-Kiosk');
/*!40000 ALTER TABLE `m18.2-branch_system` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m19-kdispatch_record`
--

DROP TABLE IF EXISTS `m19-kdispatch_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m19-kdispatch_record` (
  `kdr-Id` int(11) NOT NULL AUTO_INCREMENT,
  `dl-Id` int(11) NOT NULL,
  `kdr-Timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `kdr-ReceivedQty` int(10) NOT NULL,
  `kdr-Expiry` date NOT NULL,
  `kdr-Status` varchar(20) NOT NULL,
  `ua-userID` int(11) DEFAULT NULL,
  PRIMARY KEY (`kdr-Id`),
  KEY `fk_dl` (`dl-Id`),
  CONSTRAINT `fk_dl` FOREIGN KEY (`dl-Id`) REFERENCES `m8-dispatch_log` (`dl-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='2';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m19-kdispatch_record`
--

LOCK TABLES `m19-kdispatch_record` WRITE;
/*!40000 ALTER TABLE `m19-kdispatch_record` DISABLE KEYS */;
/*!40000 ALTER TABLE `m19-kdispatch_record` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m2-recipe_category`
--

DROP TABLE IF EXISTS `m2-recipe_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m2-recipe_category` (
  `reccat-Id` varchar(15) NOT NULL,
  `reccat-Name` text NOT NULL,
  PRIMARY KEY (`reccat-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m2-recipe_category`
--

LOCK TABLES `m2-recipe_category` WRITE;
/*!40000 ALTER TABLE `m2-recipe_category` DISABLE KEYS */;
INSERT INTO `m2-recipe_category` VALUES ('CAT-CCK','Custom Cake'),('CAT-CON','Confection'),('CAT-CUP','Cupcake'),('CAT-DNT','Donut'),('CAT-MAC','Macaron'),('CAT-SCK','Standard Cake'),('CAT-VIE','Viennoiserie');
/*!40000 ALTER TABLE `m2-recipe_category` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m22-recipe_master`
--

DROP TABLE IF EXISTS `m22-recipe_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m22-recipe_master` (
  `rec-Id` varchar(15) NOT NULL,
  `reccat-Id` varchar(15) NOT NULL,
  `rec-Name` text NOT NULL,
  `rec-PhotoPath` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`rec-Id`),
  KEY `fk_reccat-Id` (`reccat-Id`),
  CONSTRAINT `fk_reccat-Id` FOREIGN KEY (`reccat-Id`) REFERENCES `m2-recipe_category` (`reccat-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m22-recipe_master`
--

LOCK TABLES `m22-recipe_master` WRITE;
/*!40000 ALTER TABLE `m22-recipe_master` DISABLE KEYS */;
INSERT INTO `m22-recipe_master` VALUES ('CHI-ALC-CHE','CAT-SCK','Alcapone Cheesecake',NULL),('CHI-BCC-CHE','CAT-SCK','Banana Choco Chip Cheesecake',NULL),('CHI-BLU-CHE','CAT-SCK','Blueberry Cheesecake',NULL),('CHI-MWC-CHE','CAT-SCK','Matcha White Choco Cheesecake',NULL),('CHI-ORO-CHE','CAT-SCK','Oreo Cheesecake',NULL),('CHI-SMO-CHE','CAT-SCK','S\'mores Cheesecake',NULL),('CHI-UBE-CHE','CAT-SCK','Ube Macapuno Cheesecake',NULL),('CLA-BBL-CHE','CAT-SCK','Baked Blueberry Cheesecake',NULL),('CLA-BST-CHE','CAT-SCK','Baked Strawberry Cheesecake',NULL),('CLA-CHL-BLU','CAT-SCK','Chilled Blueberry Cheesecake',NULL),('CLA-CHL-MAN','CAT-SCK','Chilled Mango Cheesecake',NULL),('CLA-CHL-STR','CAT-SCK','Chilled Strawberry Cheesecake',NULL),('CLA-MAN-CAR','CAT-SCK','Mango Caramel Chiffon Cake',NULL),('CLA-UBE-CAR','CAT-SCK','Ube Caramel Chiffon Cake',NULL),('CLA-YEM-CAR','CAT-SCK','Yema Caramel Chiffon Cake',NULL),('CON-CAK-POP','CAT-CON','Base Cake Pop',NULL),('CON-CAK-SCL','CAT-CON','Base Cakesicle',NULL),('CON-CPP-TWR','CAT-CON','Cake Pop Tower',NULL),('CON-CSC-TWR','CAT-CON','Cakesicle Tower',NULL),('CON-THE-DRC','CAT-CON','Base Theme Dessert Cup',NULL),('CUP-CAK-BOU','CAT-CUP','Cupcake Bouquet',NULL),('CUP-CAK-CUS','CAT-CUP','Base Cupcake',NULL),('CUS-1TR-MIN','CAT-CCK','1-Tier Base Mini Cake',NULL),('CUS-1TR-RD6','CAT-CCK','1-Tier Base 6d Round Cake',NULL),('CUS-1TR-RD8','CAT-CCK','1-Tier Base 8d Round Cake',NULL),('CUS-2TR-MIN','CAT-CCK','2-Tier Base Mini Cake',NULL),('CUS-2TR-RD6','CAT-CCK','2-Tier Base 6d Round Cake',NULL),('CUS-2TR-RND','CAT-CCK','2-Tier Base 8d Round Cake',NULL),('CUS-CHC-BNT','CAT-CCK','Chocolate Bento Cake',NULL),('CUS-RDV-BNT','CAT-CCK','Red Velvet Bento Cake',NULL),('CUS-REC-CAK','CAT-CCK','Base Rectangle Cake',NULL),('CUS-SQR-CAK','CAT-CCK','Base Square Cake',NULL),('DON-MIN-TWR','CAT-DNT','Base Donut Tower',NULL),('DON-PER-WFD','CAT-DNT','Personalized Base Donut',NULL),('MAC-DCH-PST','CAT-MAC','Dark Chocolate Pistachio',NULL),('MAC-LEM-WCH','CAT-MAC','Lemon White Chocolate',NULL),('MAC-MAN-GCH','CAT-MAC','Mango Ganache',NULL),('MAC-SLC-MOC','CAT-MAC','Salted Caramel Mocha',NULL),('MAC-STR-CRE','CAT-MAC','Strawberry Cream',NULL),('MAC-UBE-GCH','CAT-MAC','Ube Ganache',NULL),('MAC-WCH-PST','CAT-MAC','White Chocolate Pistachio',NULL),('PRE-CAR-CIN','CAT-SCK','Carrot Cinnamon Cake',NULL),('PRE-CHC-RUM','CAT-SCK','Chocolate Rum Cake',NULL),('PRE-DRU-MOI','CAT-SCK','Drunken Moist Chocolate Cake',NULL),('PRE-RED-VEL','CAT-SCK','Red Velvet Cake',NULL),('PRE-TIR-CRE','CAT-SCK','Tiramisu Cream Cake',NULL),('PRE-UBE-MAC','CAT-SCK','Ube Macapuno Cake',NULL),('VIE-DBL-ALM','CAT-VIE','Double Baked Almond Croissant',NULL),('VIE-DBL-PPC','CAT-VIE','Double Pain Au Chocolat Croissant',NULL),('VIE-HAC-CRO','CAT-VIE','Ham and Cheese Croissant',NULL),('VIE-LEC-DAN','CAT-VIE','Leche Flan Danish',NULL),('VIE-PBU-CRO','CAT-VIE','Plain Butter Croissant',NULL),('VIE-PPC-CRO','CAT-VIE','Plain Pain Au Chocolat Croissant',NULL),('VIE-STR-CRO','CAT-VIE','Strawberry Croissant',NULL);
/*!40000 ALTER TABLE `m22-recipe_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m222-recipe_variant`
--

DROP TABLE IF EXISTS `m222-recipe_variant`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m222-recipe_variant` (
  `recvar-Id` varchar(15) NOT NULL,
  `rec-Id` varchar(15) NOT NULL,
  `recvar-SvgPerBatch` int(5) NOT NULL,
  `recvar-SizeOrPcs` varchar(10) NOT NULL,
  `recvar-RecCost` decimal(10,4) DEFAULT NULL,
  `recvar-Foundation` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`recvar-Id`),
  KEY `fk_rec-Id` (`rec-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m222-recipe_variant`
--

LOCK TABLES `m222-recipe_variant` WRITE;
/*!40000 ALTER TABLE `m222-recipe_variant` DISABLE KEYS */;
INSERT INTO `m222-recipe_variant` VALUES ('OVR-VIE-STR','VIE-STR-CRO',1,'1',2651.4500,NULL),('SQR-662-BTR','CUS-SQR-CAK',1,'6x6x2.5',61.0000,'Buttercream'),('SQR-662-FLF','CUS-SQR-CAK',1,'6x6x2.5',40.7667,'Full Fondant'),('SQR-662-SMF','CUS-SQR-CAK',1,'6x6x2.5',50.0000,'Semi Fondant'),('SQR-882-BTR','CUS-SQR-CAK',1,'8x8x2.5',85.0000,'Buttercream'),('SQR-882-FLF','CUS-SQR-CAK',1,'8x8x2.5',146.1500,'Full Fondant'),('SQR-882-SMF','CUS-SQR-CAK',1,'8x8x2.5',70.0000,'Semi Fondant');
/*!40000 ALTER TABLE `m222-recipe_variant` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m222-recipe_variant2`
--

DROP TABLE IF EXISTS `m222-recipe_variant2`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m222-recipe_variant2` (
  `recvar-Id` varchar(15) NOT NULL,
  `rec-Id` varchar(15) NOT NULL,
  `recvar-SvgPerBatch` int(5) NOT NULL,
  `recvar-SizeOrPcs` varchar(10) NOT NULL,
  `recvar-RecCost` decimal(10,4) DEFAULT NULL,
  `recvar-Foundation` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`recvar-Id`),
  KEY `fk_rec-Id` (`rec-Id`),
  CONSTRAINT `fk_rec-Id` FOREIGN KEY (`rec-Id`) REFERENCES `m22-recipe_master` (`rec-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m222-recipe_variant2`
--

LOCK TABLES `m222-recipe_variant2` WRITE;
/*!40000 ALTER TABLE `m222-recipe_variant2` DISABLE KEYS */;
INSERT INTO `m222-recipe_variant2` VALUES ('3OZ-TWL-TDC','CON-THE-DRC',1,'12',NULL,NULL),('3OZ-TWN-TDC','CON-THE-DRC',1,'20',NULL,NULL),('BAL-CPP-TWR','CON-CPP-TWR',1,'25',NULL,NULL),('BNT-C42-ALL','CUS-CHC-BNT',1,'4x2',NULL,'All Fondant'),('BNT-C42-I2D','CUS-CHC-BNT',1,'4x2',NULL,'Icing with 2D'),('BNT-R42-ALL','CUS-RDV-BNT',1,'4x2',NULL,'All Fondant'),('BNT-R42-I2D','CUS-RDV-BNT',1,'4x2',NULL,'Icing with 2D'),('CHI-6IN-ALC','CHI-ALC-CHE',1,'6\"',NULL,NULL),('CHI-6IN-BCC','CHI-BCC-CHE',1,'6\"',NULL,NULL),('CHI-6IN-BLU','CHI-BLU-CHE',1,'6\"',NULL,NULL),('CHI-6IN-MWC','CHI-MWC-CHE',1,'6\"',NULL,NULL),('CHI-6IN-ORO','CHI-ORO-CHE',1,'6\"',NULL,NULL),('CHI-6IN-SMO','CHI-SMO-CHE',1,'6\"',NULL,NULL),('CHI-6IN-UBE','CHI-UBE-CHE',1,'6\"',NULL,NULL),('CHI-8IN-ALC','CHI-ALC-CHE',1,'8\"',NULL,NULL),('CHI-8IN-BCC','CHI-BCC-CHE',1,'8\"',NULL,NULL),('CHI-8IN-BLU','CHI-BLU-CHE',1,'8\"',NULL,NULL),('CHI-8IN-MWC','CHI-MWC-CHE',1,'8\"',NULL,NULL),('CHI-8IN-ORO','CHI-ORO-CHE',1,'8\"',NULL,NULL),('CHI-8IN-SMO','CHI-SMO-CHE',1,'8\"',NULL,NULL),('CHI-8IN-UBE','CHI-UBE-CHE',1,'8\"',NULL,NULL),('CLA-B62-BKD','CLA-BBL-CHE',1,'6x2.5',NULL,NULL),('CLA-B62-CHL','CLA-CHL-BLU',1,'6x2.5',NULL,NULL),('CLA-B82-BKD','CLA-BBL-CHE',1,'8x2.5',NULL,NULL),('CLA-M62-CHL','CLA-CHL-MAN',1,'6x2.5',NULL,NULL),('CLA-M62-CML','CLA-MAN-CAR',1,'6x2',NULL,NULL),('CLA-M63-CML','CLA-MAN-CAR',1,'6x3',NULL,NULL),('CLA-M64-CML','CLA-MAN-CAR',1,'6x4',NULL,NULL),('CLA-M82-CML','CLA-MAN-CAR',1,'8x2',NULL,NULL),('CLA-S62-BKD','CLA-BST-CHE',1,'6x2.5',NULL,NULL),('CLA-S62-CHL','CLA-CHL-STR',1,'6x2.5',NULL,NULL),('CLA-S82-BKD','CLA-BST-CHE',1,'8x2.5',NULL,NULL),('CLA-U62-CML','CLA-UBE-CAR',1,'6x2',NULL,NULL),('CLA-U63-CML','CLA-UBE-CAR',1,'6x3',NULL,NULL),('CLA-U64-CML','CLA-UBE-CAR',1,'6x4',NULL,NULL),('CLA-U82-CML','CLA-UBE-CAR',1,'8x2',NULL,NULL),('CLA-Y62-CML','CLA-YEM-CAR',1,'6x2',NULL,NULL),('CLA-Y63-CML','CLA-YEM-CAR',1,'6x3',NULL,NULL),('CLA-Y64-CML','CLA-YEM-CAR',1,'6x4',NULL,NULL),('CLA-Y82-CML','CLA-YEM-CAR',1,'8x2',NULL,NULL),('LAR-CPC-BOQ','CUP-CAK-BOU',1,'12',NULL,NULL),('LAR-CPP-TWR','CON-CPP-TWR',1,'50',NULL,NULL),('LAR-CSC-TWR','CON-CSC-TWR',1,'18',NULL,NULL),('LAR-DON-TWR','DON-MIN-TWR',1,'24',NULL,NULL),('MED-CPC-BOQ','CUP-CAK-BOU',1,'7',NULL,NULL),('MED-CPP-TWR','CON-CPP-TWR',1,'35',NULL,NULL),('MED-CSC-TWR','CON-CSC-TWR',1,'12',NULL,NULL),('MED-DON-TWR','DON-MIN-TWR',1,'18',NULL,NULL),('MIN-3X3-BTR','CUS-1TR-MIN',1,'3x3',NULL,'Buttercream'),('MIN-3X3-FLF','CUS-1TR-MIN',1,'3x3',NULL,'Full Fondant'),('MIN-3X3-SMF','CUS-1TR-MIN',1,'3x3',NULL,'Semi Fondant'),('MIN-3X4-BTR','CUS-1TR-MIN',1,'3x4',NULL,'Buttercream'),('MIN-3X4-FLF','CUS-1TR-MIN',1,'3x4',NULL,'Full Fondant'),('MIN-3X4-SMF','CUS-1TR-MIN',1,'3x4',NULL,'Semi Fondant'),('MIN-4X3-BTR','CUS-1TR-MIN',1,'4x3',NULL,'Buttercream'),('MIN-4X3-FLF','CUS-1TR-MIN',1,'4x3',NULL,'Full Fondant'),('MIN-4X3-SMF','CUS-1TR-MIN',1,'4x3',NULL,'Semi Fondant'),('MIN-4X4-BTR','CUS-1TR-MIN',1,'4x4',NULL,'Buttercream'),('MIN-4X4-FLF','CUS-1TR-MIN',1,'4x4',NULL,'Full Fondant'),('MIN-4X4-SMF','CUS-1TR-MIN',1,'4x4',NULL,'Semi Fondant'),('MIN-4X5-BTR','CUS-1TR-MIN',1,'4x5',NULL,'Buttercream'),('MIN-4X5-FLF','CUS-1TR-MIN',1,'4x5',NULL,'Full Fondant'),('MIN-4X5-SMF','CUS-1TR-MIN',1,'4x5',NULL,'Semi Fondant'),('MIN-B33-ALL','CUS-2TR-MIN',1,'3x3/4x3',NULL,'All Fondant'),('MIN-B33-SMF','CUS-2TR-MIN',1,'3x3/4x3',NULL,'Semi Fondant'),('MIN-B44-ALL','CUS-2TR-MIN',1,'3x4/4x4',NULL,'All Fondant'),('MIN-B44-SMF','CUS-2TR-MIN',1,'3x4/4x4',NULL,'Semi Fondant'),('MIN-CPP-TWR','CON-CPP-TWR',1,'20',NULL,NULL),('OVR-CON-CPP','CON-CAK-POP',1,'1',NULL,NULL),('OVR-CON-SCL','CON-CAK-SCL',1,'1',NULL,NULL),('OVR-CUP-CAK','CUP-CAK-CUS',1,'1',NULL,NULL),('OVR-DON-PBD','DON-PER-WFD',1,'1',NULL,NULL),('OVR-MAC-DCH','MAC-DCH-PST',1,'1',NULL,NULL),('OVR-MAC-LEM','MAC-LEM-WCH',1,'1',NULL,NULL),('OVR-MAC-MAN','MAC-MAN-GCH',1,'1',NULL,NULL),('OVR-MAC-SLC','MAC-SLC-MOC',1,'1',NULL,NULL),('OVR-MAC-STR','MAC-STR-CRE',1,'1',NULL,NULL),('OVR-MAC-UBE','MAC-UBE-GCH',1,'1',NULL,NULL),('OVR-MAC-WCH','MAC-WCH-PST',1,'1',NULL,NULL),('OVR-VIE-DAN','VIE-LEC-DAN',1,'1',NULL,NULL),('OVR-VIE-DLM','VIE-DBL-ALM',1,'1',NULL,NULL),('OVR-VIE-DPC','VIE-DBL-PPC',1,'1',NULL,NULL),('OVR-VIE-HAC','VIE-HAC-CRO',1,'1',NULL,NULL),('OVR-VIE-PBU','VIE-PBU-CRO',1,'1',NULL,NULL),('OVR-VIE-PPC','VIE-PPC-CRO',1,'1',NULL,NULL),('OVR-VIE-STR','VIE-STR-CRO',1,'1',NULL,NULL),('PRE-C62-CIN','PRE-CAR-CIN',1,'6x2',NULL,NULL),('PRE-C63-CIN','PRE-CAR-CIN',1,'6x3',NULL,NULL),('PRE-C64-CIN','PRE-CAR-CIN',1,'6x4',NULL,NULL),('PRE-C82-CIN','PRE-CAR-CIN',1,'8x2',NULL,NULL),('PRE-D62-MCH','PRE-DRU-MOI',1,'6x2',NULL,NULL),('PRE-D63-MCH','PRE-DRU-MOI',1,'6x3',NULL,NULL),('PRE-D64-MCH','PRE-DRU-MOI',1,'6x4',NULL,NULL),('PRE-D82-MCH','PRE-DRU-MOI',1,'8x2',NULL,NULL),('PRE-R62-RMC','PRE-CHC-RUM',1,'6x2',NULL,NULL),('PRE-R62-VEL','PRE-RED-VEL',1,'6x2',NULL,NULL),('PRE-R63-RMC','PRE-CHC-RUM',1,'6x3',NULL,NULL),('PRE-R63-VEL','PRE-RED-VEL',1,'6x3',NULL,NULL),('PRE-R64-RMC','PRE-CHC-RUM',1,'6x4',NULL,NULL),('PRE-R64-VEL','PRE-RED-VEL',1,'6x4',NULL,NULL),('PRE-R82-RMC','PRE-CHC-RUM',1,'8x2',NULL,NULL),('PRE-R82-VEL','PRE-RED-VEL',1,'8x2',NULL,NULL),('PRE-T62-CCC','PRE-TIR-CRE',1,'6x2',NULL,NULL),('PRE-T63-CCC','PRE-TIR-CRE',1,'6x3',NULL,NULL),('PRE-T64-CCC','PRE-TIR-CRE',1,'6x4',NULL,NULL),('PRE-T82-CCC','PRE-TIR-CRE',1,'8x2',NULL,NULL),('PRE-U62-MCP','PRE-UBE-MAC',1,'6x2',NULL,NULL),('PRE-U63-MCP','PRE-UBE-MAC',1,'6x3',NULL,NULL),('PRE-U64-MCP','PRE-UBE-MAC',1,'6x4',NULL,NULL),('PRE-U82-MCP','PRE-UBE-MAC',1,'8x2',NULL,NULL),('RD6-6X2-BTR','CUS-1TR-RD6',1,'6x2',NULL,'Buttercream'),('RD6-6X2-FLF','CUS-1TR-RD6',1,'6x2',NULL,'Full Fondant'),('RD6-6X2-SMF','CUS-1TR-RD6',1,'6x2',NULL,'Semi Fondant'),('RD6-6X3-BTR','CUS-1TR-RD6',1,'6x3',NULL,'Buttercream'),('RD6-6X3-FLF','CUS-1TR-RD6',1,'6x3',NULL,'Full Fondant'),('RD6-6X3-SMF','CUS-1TR-RD6',1,'6x3',NULL,'Semi Fondant'),('RD6-6X4-BTR','CUS-1TR-RD6',1,'6x4',NULL,'Buttercream'),('RD6-6X4-FLF','CUS-1TR-RD6',1,'6x4',NULL,'Full Fondant'),('RD6-6X4-SMF','CUS-1TR-RD6',1,'6x4',NULL,'Semi Fondant'),('RD6-6X5-BTR','CUS-1TR-RD6',1,'6x5',NULL,'Buttercream'),('RD6-6X5-FLF','CUS-1TR-RD6',1,'6x5',NULL,'Full Fondant'),('RD6-6X5-SMF','CUS-1TR-RD6',1,'6x5',NULL,'Semi Fondant'),('RD6-6X6-BTR','CUS-1TR-RD6',1,'6x6',NULL,'Buttercream'),('RD6-6X6-FLF','CUS-1TR-RD6',1,'6x6',NULL,'Full Fondant'),('RD6-6X6-SMF','CUS-1TR-RD6',1,'6x6',NULL,'Semi Fondant'),('RD6-6X7-BTR','CUS-1TR-RD6',1,'6x7',NULL,'Buttercream'),('RD6-6X7-FLF','CUS-1TR-RD6',1,'6x7',NULL,'Full Fondant'),('RD6-6X7-SMF','CUS-1TR-RD6',1,'6x7',NULL,'Semi Fondant'),('RD8-8X2-BTR','CUS-1TR-RD8',1,'8x2',NULL,'Buttercream'),('RD8-8X2-FLF','CUS-1TR-RD8',1,'8x2',NULL,'Full Fondant'),('RD8-8X2-SMF','CUS-1TR-RD8',1,'8x2',NULL,'Semi Fondant'),('RD8-8X3-BTR','CUS-1TR-RD8',1,'8x3',NULL,'Buttercream'),('RD8-8X3-FLF','CUS-1TR-RD8',1,'8x3',NULL,'Full Fondant'),('RD8-8X3-SMF','CUS-1TR-RD8',1,'8x3',NULL,'Semi Fondant'),('RD8-8X4-BTR','CUS-1TR-RD8',1,'8x4',NULL,'Buttercream'),('RD8-8X4-FLF','CUS-1TR-RD8',1,'8x4',NULL,'Full Fondant'),('RD8-8X4-SMF','CUS-1TR-RD8',1,'8x4',NULL,'Semi Fondant'),('RD8-8X5-BTR','CUS-1TR-RD8',1,'8x5',NULL,'Buttercream'),('RD8-8X5-FLF','CUS-1TR-RD8',1,'8x5',NULL,'Full Fondant'),('RD8-8X5-SMF','CUS-1TR-RD8',1,'8x5',NULL,'Semi Fondant'),('RD8-8X6-BTR','CUS-1TR-RD8',1,'8x6',NULL,'Buttercream'),('RD8-8X6-FLF','CUS-1TR-RD8',1,'8x6',NULL,'Full Fondant'),('RD8-8X6-SMF','CUS-1TR-RD8',1,'8x6',NULL,'Semi Fondant'),('RD8-8X7-BTR','CUS-1TR-RD8',1,'8x7',NULL,'Buttercream'),('RD8-8X7-FLF','CUS-1TR-RD8',1,'8x7',NULL,'Full Fondant'),('RD8-8X7-SMF','CUS-1TR-RD8',1,'8x7',NULL,'Semi Fondant'),('REC-192-BTR','CUS-REC-CAK',1,'12x9x2.5',NULL,'Buttercream'),('REC-192-FLF','CUS-REC-CAK',1,'12x9x2.5',NULL,'Full Fondant'),('REC-192-SMF','CUS-REC-CAK',1,'12x9x2.5',NULL,'Semi Fondant'),('REC-962-BTR','CUS-REC-CAK',1,'9x6x2.5',NULL,'Buttercream'),('REC-962-FLF','CUS-REC-CAK',1,'9x6x2.5',NULL,'Full Fondant'),('REC-962-SMF','CUS-REC-CAK',1,'9x6x2.5',NULL,'Semi Fondant'),('SMA-CSC-TWR','CON-CSC-TWR',1,'8',NULL,NULL),('SML-DON-TWR','DON-MIN-TWR',1,'12',NULL,NULL),('SQR-662-BTR','CUS-SQR-CAK',1,'6x6x2.5',NULL,'Buttercream'),('SQR-662-FLF','CUS-SQR-CAK',1,'6x6x2.5',NULL,'Full Fondant'),('SQR-662-SMF','CUS-SQR-CAK',1,'6x6x2.5',NULL,'Semi Fondant'),('SQR-882-BTR','CUS-SQR-CAK',1,'8x8x2.5',NULL,'Buttercream'),('SQR-882-FLF','CUS-SQR-CAK',1,'8x8x2.5',NULL,'Full Fondant'),('SQR-882-SMF','CUS-SQR-CAK',1,'8x8x2.5',NULL,'Semi Fondant'),('XLA-CPP-TWR','CON-CPP-TWR',1,'60',NULL,NULL);
/*!40000 ALTER TABLE `m222-recipe_variant2` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m222-recipe_variant3`
--

DROP TABLE IF EXISTS `m222-recipe_variant3`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m222-recipe_variant3` (
  `recvar-Id` varchar(15) NOT NULL,
  `rec-Id` varchar(15) NOT NULL,
  `recvar-Type` varchar(50) DEFAULT NULL,
  `recvar-SvgPerBatch` int(5) NOT NULL,
  `recvar-RecCost` decimal(10,4) DEFAULT NULL,
  PRIMARY KEY (`recvar-Id`),
  KEY `fkv_rec-Id` (`rec-Id`),
  CONSTRAINT `fkv_rec-Id` FOREIGN KEY (`rec-Id`) REFERENCES `m22-recipe_master` (`rec-Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m222-recipe_variant3`
--

LOCK TABLES `m222-recipe_variant3` WRITE;
/*!40000 ALTER TABLE `m222-recipe_variant3` DISABLE KEYS */;
INSERT INTO `m222-recipe_variant3` VALUES ('BNT-C42-ALL','CUS-CHC-BNT','4x2 All Fondant',1,NULL),('BNT-C42-I2D','CUS-CHC-BNT','4x2 Icing with 2D',1,NULL),('BNT-R42-ALL','CUS-RDV-BNT','4x2 All Fondant',1,0.0000),('BNT-R42-I2D','CUS-RDV-BNT','4x2 Icing with 2D',1,NULL),('CHI-6IN-ALC','CHI-ALC-CHE','6\" (Inches)',1,NULL),('CHI-6IN-BCC','CHI-BCC-CHE','6\" (Inches)',1,NULL),('CHI-6IN-BLU','CHI-BLU-CHE','6\" (Inches)',1,NULL),('CHI-6IN-MWC','CHI-MWC-CHE','6\" (Inches)',1,NULL),('CHI-6IN-ORO','CHI-ORO-CHE','6\" (Inches)',1,NULL),('CHI-6IN-SMO','CHI-SMO-CHE','6\" (Inches)',1,NULL),('CHI-6IN-UBE','CHI-UBE-CHE','6\" (Inches)',1,NULL),('CHI-8IN-ALC','CHI-ALC-CHE','8\" (Inches)',1,NULL),('CHI-8IN-BCC','CHI-BCC-CHE','8\" (Inches)',1,NULL),('CHI-8IN-BLU','CHI-BLU-CHE','8\" (Inches)',1,NULL),('CHI-8IN-MWC','CHI-MWC-CHE','8\" (Inches)',1,NULL),('CHI-8IN-ORO','CHI-ORO-CHE','8\" (Inches)',1,NULL),('CHI-8IN-SMO','CHI-SMO-CHE','8\" (Inches)',1,NULL),('CHI-8IN-UBE','CHI-UBE-CHE','8\" (Inches)',1,NULL),('CLA-B62-BKD','CLA-BBL-CHE','6x2.5',1,NULL),('CLA-B62-CHL','CLA-CHL-BLU','6x2.5',1,NULL),('CLA-B82-BKD','CLA-BBL-CHE','8x2.5',1,NULL),('CLA-M62-CHL','CLA-CHL-MAN','6x2.5',1,NULL),('CLA-M62-CML','CLA-MAN-CAR','6x2',1,NULL),('CLA-M63-CML','CLA-MAN-CAR','6x3',1,NULL),('CLA-M64-CML','CLA-MAN-CAR','6x4',1,NULL),('CLA-M82-CML','CLA-MAN-CAR','8x2',1,NULL),('CLA-S62-BKD','CLA-BST-CHE','6x2.5',1,NULL),('CLA-S62-CHL','CLA-CHL-STR','6x2.5',1,NULL),('CLA-S82-BKD','CLA-BST-CHE','8x2.5',1,NULL),('CLA-U62-CML','CLA-UBE-CAR','6x2',1,NULL),('CLA-U63-CML','CLA-UBE-CAR','6x3',1,NULL),('CLA-U64-CML','CLA-UBE-CAR','6x4',1,NULL),('CLA-U82-CML','CLA-UBE-CAR','8x2',1,NULL),('CLA-Y62-CML','CLA-YEM-CAR','6x2',1,0.0000),('CLA-Y63-CML','CLA-YEM-CAR','6x3',1,NULL),('CLA-Y64-CML','CLA-YEM-CAR','6x4',1,NULL),('CLA-Y82-CML','CLA-YEM-CAR','8x2',1,NULL),('MIN-3X3-BTR','CUS-1TR-MIN','3x3 Buttercream',1,NULL),('MIN-3X3-FLF','CUS-1TR-MIN','3x3 Full Fondant',1,NULL),('MIN-3X3-SMF','CUS-1TR-MIN','3x3 Semi Fondant',1,NULL),('MIN-3X4-BTR','CUS-1TR-MIN','3x4 Buttercream',1,NULL),('MIN-3X4-FLF','CUS-1TR-MIN','3x4 Full Fondant',1,NULL),('MIN-3X4-SMF','CUS-1TR-MIN','3x4 Semi Fondant',1,NULL),('MIN-4X3-BTR','CUS-1TR-MIN','4x3 Buttercream',1,NULL),('MIN-4X3-FLF','CUS-1TR-MIN','4x3 Full Fondant',1,NULL),('MIN-4X3-SMF','CUS-1TR-MIN','4x3 Semi Fondant',1,NULL),('MIN-4X4-BTR','CUS-1TR-MIN','4x4 Buttercream',1,NULL),('MIN-4X4-FLF','CUS-1TR-MIN','4x4 Full Fondant',1,NULL),('MIN-4X4-SMF','CUS-1TR-MIN','4x4 Semi Fondant',1,NULL),('MIN-4X5-BTR','CUS-1TR-MIN','4x5 Buttercream',1,NULL),('MIN-4X5-FLF','CUS-1TR-MIN','4x5 Full Fondant',1,NULL),('MIN-4X5-SMF','CUS-1TR-MIN','4x5 Semi Fondant',1,NULL),('MIN-B33-ALL','CUS-2TR-MIN','3x3/4x3 All Fondant',1,NULL),('MIN-B33-SMF','CUS-2TR-MIN','3x3/4x3 Semi Fondant',1,NULL),('MIN-B44-ALL','CUS-2TR-MIN','3x4/4x4 All Fondant',1,NULL),('MIN-B44-SMF','CUS-2TR-MIN','3x4/4x4 Semi Fondant',1,NULL),('OVR-VIE-DAN','VIE-LEC-DAN','Standard',1,NULL),('OVR-VIE-DLM','VIE-DBL-ALM','Standard',1,11.1500),('OVR-VIE-DPC','VIE-DBL-PPC','Standard',1,NULL),('OVR-VIE-HAC','VIE-HAC-CRO','Standard',1,NULL),('OVR-VIE-PBU','VIE-PBU-CRO','Standard',1,NULL),('OVR-VIE-PPC','VIE-PPC-CRO','Standard',1,NULL),('OVR-VIE-STR','VIE-STR-CRO','Standard',1,NULL),('PRE-C62-CIN','PRE-CAR-CIN','6x2',1,0.0000),('PRE-C63-CIN','PRE-CAR-CIN','6x3',1,NULL),('PRE-C64-CIN','PRE-CAR-CIN','6x4',1,NULL),('PRE-C82-CIN','PRE-CAR-CIN','8x2',1,NULL),('PRE-D62-MCH','PRE-DRU-MOI','6x2',1,NULL),('PRE-D63-MCH','PRE-DRU-MOI','6x3',1,NULL),('PRE-D64-MCH','PRE-DRU-MOI','6x4',1,NULL),('PRE-D82-MCH','PRE-DRU-MOI','8x2',1,NULL),('PRE-R62-RMC','PRE-CHC-RUM','6x2',1,NULL),('PRE-R62-VEL','PRE-RED-VEL','6x2',1,NULL),('PRE-R63-RMC','PRE-CHC-RUM','6x3',1,NULL),('PRE-R63-VEL','PRE-RED-VEL','6x3',1,NULL),('PRE-R64-RMC','PRE-CHC-RUM','6x4',1,NULL),('PRE-R64-VEL','PRE-RED-VEL','6x4',1,NULL),('PRE-R82-RMC','PRE-CHC-RUM','8x2',1,NULL),('PRE-R82-VEL','PRE-RED-VEL','8x2',1,NULL),('PRE-T62-CCC','PRE-TIR-CRE','6x2',1,NULL),('PRE-T63-CCC','PRE-TIR-CRE','6x3',1,NULL),('PRE-T64-CCC','PRE-TIR-CRE','6x4',1,NULL),('PRE-T82-CCC','PRE-TIR-CRE','8x2',1,NULL),('PRE-U62-MCP','PRE-UBE-MAC','6x2',1,NULL),('PRE-U63-MCP','PRE-UBE-MAC','6x3',1,NULL),('PRE-U64-MCP','PRE-UBE-MAC','6x4',1,NULL),('PRE-U82-MCP','PRE-UBE-MAC','8x2',1,NULL),('R26-433-ALL','CUS-2TR-RD6','4x3/6x3 All Fondant',1,NULL),('R26-433-BTR','CUS-2TR-RD6','4x3/6x3 Buttercream',1,NULL),('R26-434-ALL','CUS-2TR-RD6','4x3/6x4 All Fondant',1,NULL),('R26-434-BTR','CUS-2TR-RD6','4x3/6x4 Buttercream',1,NULL),('R26-444-ALL','CUS-2TR-RD6','4x4/6x4 All Fondant',1,NULL),('R26-444-BTR','CUS-2TR-RD6','4x4/6x4 Buttercream',1,NULL),('R26-445-ALL','CUS-2TR-RD6','4x4/6x5 All Fondant',1,NULL),('R26-445-BTR','CUS-2TR-RD6','4x4/6x5 Buttercream',1,NULL),('R26-455-ALL','CUS-2TR-RD6','4x5/6x5 All Fondant',1,NULL),('R26-455-BTR','CUS-2TR-RD6','4x5/6x5 Buttercream',1,NULL),('R26-456-ALL','CUS-2TR-RD6','4x5/6x6 All Fondant',1,NULL),('R26-456-BTR','CUS-2TR-RD6','4x5/6x6 Buttercream',1,NULL),('R2T-644-ALL','CUS-2TR-RND','6x4/8x4 All Fondant',1,NULL),('R2T-644-BTR','CUS-2TR-RND','6x4/8x4 Buttercream',1,NULL),('R2T-646-ALL','CUS-2TR-RND','6x4/8x5 All Fondant',1,NULL),('R2T-646-BTR','CUS-2TR-RND','6x4/8x5 Buttercream',1,NULL),('R2T-654-ALL','CUS-2TR-RND','6x5/8x4 All Fondant',1,NULL),('R2T-654-BTR','CUS-2TR-RND','6x5/8x4 Buttercream',1,NULL),('R2T-655-ALL','CUS-2TR-RND','6x5/8x5 All Fondant',1,NULL),('R2T-655-BTR','CUS-2TR-RND','6x5/8x5 Buttercream',1,NULL),('R2T-665-ALL','CUS-2TR-RND','6x6/8x5 All Fondant',1,NULL),('R2T-665-BTR','CUS-2TR-RND','6x6/8x5 Buttercream',1,NULL),('R2T-666-ALL','CUS-2TR-RND','6x6/8x6 All Fondant',1,NULL),('R2T-666-BTR','CUS-2TR-RND','6x6/8x6 Buttercream',1,NULL),('R2T-676-ALL','CUS-2TR-RND','6x7/8x6 All Fondant',1,NULL),('R2T-676-BTR','CUS-2TR-RND','6x7/8x6 Buttercream',1,NULL),('R2T-677-ALL','CUS-2TR-RND','6x7/8x7 All Fondant',1,NULL),('R2T-677-BTR','CUS-2TR-RND','6x7/8x7 Buttercream',1,NULL),('RD6-6X2-BTR','CUS-1TR-RD6','6x2 Buttercream',1,NULL),('RD6-6X2-FLF','CUS-1TR-RD6','6x2 Full Fondant',1,NULL),('RD6-6X2-SMF','CUS-1TR-RD6','6x2 Semi Fondant',1,NULL),('RD6-6X3-BTR','CUS-1TR-RD6','6x3 Buttercream',1,NULL),('RD6-6X3-FLF','CUS-1TR-RD6','6x3 Full Fondant',1,NULL),('RD6-6X3-SMF','CUS-1TR-RD6','6x3 Semi Fondant',1,NULL),('RD6-6X4-BTR','CUS-1TR-RD6','6x4 Buttercream',1,NULL),('RD6-6X4-FLF','CUS-1TR-RD6','6x4 Full Fondant',1,NULL),('RD6-6X4-SMF','CUS-1TR-RD6','6x4 Semi Fondant',1,NULL),('RD6-6X5-BTR','CUS-1TR-RD6','6x5 Buttercream',1,NULL),('RD6-6X5-FLF','CUS-1TR-RD6','6x5 Full Fondant',1,NULL),('RD6-6X5-SMF','CUS-1TR-RD6','6x5 Semi Fondant',1,NULL),('RD6-6X6-BTR','CUS-1TR-RD6','6x6 Buttercream',1,0.0000),('RD6-6X6-FLF','CUS-1TR-RD6','6x6 Full Fondant',1,NULL),('RD6-6X6-SMF','CUS-1TR-RD6','6x6 Semi Fondant',1,NULL),('RD6-6X7-BTR','CUS-1TR-RD6','6x7 Buttercream',1,NULL),('RD6-6X7-FLF','CUS-1TR-RD6','6x7 Full Fondant',1,0.0000),('RD6-6X7-SMF','CUS-1TR-RD8','6x7 Semi Fondant',1,NULL),('RD8-8X2-BTR','CUS-1TR-RD8','8x2 Buttercream',1,NULL),('RD8-8X2-FLF','CUS-1TR-RD8','8x2 Full Fondant',1,NULL),('RD8-8X2-SMF','CUS-1TR-RD8','8x2 Semi Fondant',1,NULL),('RD8-8X3-BTR','CUS-1TR-RD8','8x3 Buttercream',1,NULL),('RD8-8X3-FLF','CUS-1TR-RD8','8x3 Full Fondant',1,NULL),('RD8-8X3-SMF','CUS-1TR-RD8','8x3 Semi Fondant',1,NULL),('RD8-8X4-BTR','CUS-1TR-RD8','8x4 Buttercream',1,NULL),('RD8-8X4-FLF','CUS-1TR-RD8','8x4 Full Fondant',1,NULL),('RD8-8X4-SMF','CUS-1TR-RD8','8x4 Semi Fondant',1,NULL),('RD8-8X5-BTR','CUS-1TR-RD8','8x5 Buttercream',1,NULL),('RD8-8X5-FLF','CUS-1TR-RD8','8x5 Full Fondant',1,NULL),('RD8-8X5-SMF','CUS-1TR-RD8','8x5 Semi Fondant',1,NULL),('RD8-8X6-BTR','CUS-1TR-RD8','8x6 Buttercream',1,NULL),('RD8-8X6-FLF','CUS-1TR-RD8','8x6 Full Fondant',1,NULL),('RD8-8X6-SMF','CUS-1TR-RD8','8x6 Semi Fondant',1,NULL),('RD8-8X7-BTR','CUS-1TR-RD8','8x7 Buttercream',1,NULL),('RD8-8X7-FLF','CUS-1TR-RD8','8x7 Full Fondant',1,NULL),('RD8-8X7-SMF','CUS-1TR-RD8','8x7 Semi Fondant',1,NULL),('REC-192-BTR','CUS-REC-CAK','12x9x2.5 Buttercream',1,NULL),('REC-192-FLF','CUS-REC-CAK','12x9x2.5 Full Fondant',1,NULL),('REC-192-SMF','CUS-REC-CAK','12x9x2.5 Semi Fondant',1,NULL),('REC-962-BTR','CUS-REC-CAK','9x6x2.5 Buttercream',1,NULL),('REC-962-FLF','CUS-REC-CAK','9x6x2.5 Full Fondant',1,NULL),('REC-962-SMF','CUS-REC-CAK','9x6x2.5 Semi Fondant',1,NULL),('SQR-662-BTR','CUS-SQR-CAK','6x6x2.5 Buttercream',1,NULL),('SQR-662-FLF','CUS-SQR-CAK','6x6x2.5 Full Fondant',1,NULL),('SQR-662-SMF','CUS-SQR-CAK','6x6x2.5 Semi Fondant',1,NULL),('SQR-882-BTR','CUS-SQR-CAK','8x8x2.5 Buttercream',1,NULL),('SQR-882-FLF','CUS-SQR-CAK','8x8x2.5 Full Fondant',1,NULL),('SQR-882-SMF','CUS-SQR-CAK','8x8x2.5 Semi Fondant',1,NULL);
/*!40000 ALTER TABLE `m222-recipe_variant3` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m2222-recipe_ingredient`
--

DROP TABLE IF EXISTS `m2222-recipe_ingredient`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m2222-recipe_ingredient` (
  `recing-Id` int(11) NOT NULL AUTO_INCREMENT,
  `recvar-Id` varchar(15) NOT NULL,
  `ingmaster-Id` varchar(30) NOT NULL,
  `recing-UnitType` text DEFAULT NULL,
  `recing-QtyNeed` decimal(10,2) NOT NULL,
  PRIMARY KEY (`recing-Id`),
  KEY `fk_recvar-Id` (`recvar-Id`),
  KEY `fkv_ingmaster-Id` (`ingmaster-Id`),
  CONSTRAINT `fk_recvar-Id` FOREIGN KEY (`recvar-Id`) REFERENCES `m222-recipe_variant2` (`recvar-Id`),
  CONSTRAINT `fkv_ingmaster-Id` FOREIGN KEY (`ingmaster-Id`) REFERENCES `m11-ingredient_master` (`ingmaster-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m2222-recipe_ingredient`
--

LOCK TABLES `m2222-recipe_ingredient` WRITE;
/*!40000 ALTER TABLE `m2222-recipe_ingredient` DISABLE KEYS */;
INSERT INTO `m2222-recipe_ingredient` VALUES (1,'OVR-VIE-STR','MAS-DRY-BF','g',113.55),(2,'OVR-VIE-STR','MAS-DRY-APF','g',37.80),(3,'OVR-VIE-STR','MAS-DRY-SLT','g',3.00),(4,'OVR-VIE-STR','MAS-DRY-WSR','g',18.15),(5,'OVR-VIE-STR','MAS-DAI-PM','g',3.90),(6,'OVR-VIE-STR','MAS-DRY-YST','g',3.30),(7,'OVR-VIE-STR','MAS-DAI-BTR','g',4.80),(8,'OVR-VIE-STR','MAS-DAI-FM','g',40.05),(9,'OVR-VIE-STR','MAS-DAI-LBS','g',34.97),(12,'SQR-662-BTR','MAS-DRY-SLT','g',15.00),(13,'SQR-662-BTR','MAS-DRY-BF','g',10.00),(14,'SQR-662-BTR','MAS-DRY-WSR','g',10.00),(15,'SQR-662-SMF','MAS-DRY-SLT','g',10.00),(16,'SQR-662-SMF','MAS-DRY-BF','g',10.00),(17,'SQR-662-SMF','MAS-DRY-WSR','g',20.00),(18,'SQR-882-SMF','MAS-DRY-SLT','g',20.00),(19,'SQR-882-SMF','MAS-DRY-BF','g',20.00),(20,'SQR-882-SMF','MAS-DRY-WSR','g',20.00),(21,'SQR-882-BTR','MAS-DRY-SLT','g',20.00),(22,'SQR-882-BTR','MAS-DRY-BF','g',20.00),(23,'SQR-882-BTR','MAS-DRY-WSR','g',30.00),(24,'SQR-882-FLF','MAS-DAI-BTR','g',30.00),(25,'SQR-882-FLF','MAS-DRY-BF','g',30.00),(26,'SQR-882-FLF','MAS-DRY-APF','g',30.00),(27,'SQR-662-FLF','MAS-DRY-APF','g',20.00),(28,'SQR-662-FLF','MAS-DRY-SLT','g',20.00),(29,'SQR-662-FLF','MAS-DRY-BF','g',20.00),(30,'SQR-662-BTR','MAS-DAI-BTR','g',10.00),(31,'OVR-VIE-DLM','MAS-DRY-APF','g',10.00),(32,'OVR-VIE-DLM','MAS-DRY-BF','g',10.00);
/*!40000 ALTER TABLE `m2222-recipe_ingredient` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m3-production_batch`
--

DROP TABLE IF EXISTS `m3-production_batch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m3-production_batch` (
  `prodbatch-Id` int(11) NOT NULL AUTO_INCREMENT,
  `recvar-Id` varchar(15) NOT NULL,
  `prodbatch-Name` varchar(60) NOT NULL,
  `prodbatch-Qty` int(11) NOT NULL,
  `prodbatch-Status` text NOT NULL,
  PRIMARY KEY (`prodbatch-Id`),
  KEY `fk_prod_batch_recipe_variant3` (`recvar-Id`),
  CONSTRAINT `fk_prod_batch_recipe_variant3` FOREIGN KEY (`recvar-Id`) REFERENCES `m222-recipe_variant3` (`recvar-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m3-production_batch`
--

LOCK TABLES `m3-production_batch` WRITE;
/*!40000 ALTER TABLE `m3-production_batch` DISABLE KEYS */;
INSERT INTO `m3-production_batch` VALUES (4,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',1,'Finished'),(5,'SQR-662-SMF','Base Square Cake | 6x6x2.5 | Semi Fondant',2,'Cancelled'),(6,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',2,'Finished'),(7,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',2,'Finished'),(8,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',1,'Finished'),(9,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',1,'Finished'),(10,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',1,'Finished'),(11,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',2,'Cancelled'),(12,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',1,'Finished'),(13,'SQR-662-BTR','Base Square Cake | 6x6x2.5 | Buttercream',1,'Cancelled'),(14,'OVR-VIE-DLM','Double Baked Almond Croissant | Standard',2,'Finished'),(15,'OVR-VIE-STR','Strawberry Croissant | Standard',1,'Pending'),(16,'OVR-VIE-DLM','Double Baked Almond Croissant | Standard',1,'Finished'),(17,'OVR-VIE-DLM','Double Baked Almond Croissant | Standard',2,'Finished'),(18,'OVR-VIE-DLM','Double Baked Almond Croissant | Standard',4,'Finished'),(19,'OVR-VIE-DLM','Double Baked Almond Croissant | Standard',1,'Pending'),(20,'OVR-VIE-DLM','Double Baked Almond Croissant | Standard',1,'Pending'),(21,'OVR-VIE-DLM','Double Baked Almond Croissant | Standard',1,'Finished');
/*!40000 ALTER TABLE `m3-production_batch` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m33-production_log`
--

DROP TABLE IF EXISTS `m33-production_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m33-production_log` (
  `prodlog-Id` int(11) NOT NULL AUTO_INCREMENT,
  `prodbatch-Id` int(11) NOT NULL,
  `prodlog-QtySuccess` int(10) DEFAULT NULL,
  `prodlog-QtyError` int(10) DEFAULT NULL,
  `prodlog-ExpiryDate` date DEFAULT NULL,
  `prodlog-Timestamp` datetime NOT NULL,
  `prodlog-Reason` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`prodlog-Id`),
  KEY `fk_prodbatch-Id` (`prodbatch-Id`),
  CONSTRAINT `fk_prodbatch-Id` FOREIGN KEY (`prodbatch-Id`) REFERENCES `m3-production_batch` (`prodbatch-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m33-production_log`
--

LOCK TABLES `m33-production_log` WRITE;
/*!40000 ALTER TABLE `m33-production_log` DISABLE KEYS */;
INSERT INTO `m33-production_log` VALUES (1,4,1,0,'2026-10-31','2026-10-20 14:52:47',''),(2,6,1,1,'2026-10-31','2026-10-20 15:01:29','Burnt'),(3,7,1,1,'2026-10-30','2026-10-20 15:08:28','Burnt'),(4,9,1,0,'2026-10-31','2026-10-20 16:54:26',''),(5,10,1,0,'2026-10-31','2026-10-20 16:55:13',''),(6,8,1,0,'2026-10-19','2026-10-20 16:56:15',''),(7,12,1,0,'2026-11-30','2026-11-01 11:25:30',''),(8,14,2,0,'2026-11-30','2026-11-01 12:41:55',''),(9,16,1,0,'2026-11-30','2026-11-19 11:30:31',''),(10,17,1,1,'2026-11-30','2026-11-20 11:14:42','Burnt'),(11,18,4,0,'2026-12-12','2026-12-08 04:40:05',''),(12,21,1,0,'2026-12-31','2026-12-09 05:00:35','');
/*!40000 ALTER TABLE `m33-production_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m4-finishedgoods_master`
--

DROP TABLE IF EXISTS `m4-finishedgoods_master`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m4-finishedgoods_master` (
  `fgm-Id` int(11) NOT NULL AUTO_INCREMENT,
  `prodlog-Id` int(11) NOT NULL,
  `fgm-QtyStock` smallint(6) NOT NULL,
  `fgm-ExpiryDate` date NOT NULL,
  `fgm-Status` text NOT NULL,
  PRIMARY KEY (`fgm-Id`),
  KEY `fk_prodlog-Id` (`prodlog-Id`),
  CONSTRAINT `fk_prodlog-Id` FOREIGN KEY (`prodlog-Id`) REFERENCES `m33-production_log` (`prodlog-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m4-finishedgoods_master`
--

LOCK TABLES `m4-finishedgoods_master` WRITE;
/*!40000 ALTER TABLE `m4-finishedgoods_master` DISABLE KEYS */;
INSERT INTO `m4-finishedgoods_master` VALUES (1,4,2,'2026-10-31','Expired'),(2,5,1,'2026-10-20','Expired'),(3,6,1,'2026-10-19','Expired'),(4,7,1,'2026-11-30','Expired'),(5,8,0,'2026-11-30','In-Stock'),(6,9,1,'2026-11-30','Expired'),(7,10,0,'2026-11-30','Expired'),(8,11,5,'2026-12-12','In-Stock'),(9,12,1,'2026-12-31','In-Stock');
/*!40000 ALTER TABLE `m4-finishedgoods_master` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m5-waste_log`
--

DROP TABLE IF EXISTS `m5-waste_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m5-waste_log` (
  `waste-Id` int(11) NOT NULL AUTO_INCREMENT,
  `fgm-Id` int(11) DEFAULT NULL,
  `prodlog-Id` int(11) DEFAULT NULL,
  `ing-Id` int(11) DEFAULT NULL,
  `waste-Qty` int(11) NOT NULL,
  `waste-UnitCost` double(10,5) NOT NULL,
  `waste-TotalCost` double(11,2) NOT NULL,
  `waste-Reason` varchar(255) NOT NULL,
  `waste-Timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`waste-Id`),
  KEY `fk_fgmId` (`fgm-Id`),
  KEY `fk_ing-Id` (`ing-Id`),
  KEY `fk_prlg` (`prodlog-Id`),
  CONSTRAINT `fk_fgmId` FOREIGN KEY (`fgm-Id`) REFERENCES `m4-finishedgoods_master` (`fgm-Id`),
  CONSTRAINT `fk_ing-Id` FOREIGN KEY (`ing-Id`) REFERENCES `m111-ingredient_item` (`ing-Id`),
  CONSTRAINT `fk_prlg` FOREIGN KEY (`prodlog-Id`) REFERENCES `m33-production_log` (`prodlog-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m5-waste_log`
--

LOCK TABLES `m5-waste_log` WRITE;
/*!40000 ALTER TABLE `m5-waste_log` DISABLE KEYS */;
INSERT INTO `m5-waste_log` VALUES (1,NULL,2,NULL,1,39.00000,39.00,'Burnt','2026-10-20 16:06:20'),(2,NULL,3,NULL,1,39.00000,39.00,'Burnt','2026-10-20 16:06:20'),(3,3,NULL,NULL,1,39.00000,39.00,'Expired','2026-10-20 16:06:20'),(4,NULL,NULL,2,1,1.85000,1.83,'Expired','2026-10-20 16:06:20'),(5,NULL,NULL,3,1,0.10000,40.00,'Expired','2026-10-20 16:06:20'),(6,NULL,NULL,9,1,0.87500,350.00,'Expired','2026-10-20 16:06:20'),(7,NULL,NULL,10,1,2.16667,65.00,'Expired','2026-10-20 16:06:20'),(8,NULL,NULL,11,1,1.08333,65.00,'Expired','2026-10-20 16:06:20'),(9,NULL,NULL,12,1,1.50000,300.00,'Expired','2026-10-20 16:06:20'),(10,NULL,NULL,13,1,0.50000,1.00,'Expired','2026-10-20 16:06:20'),(11,NULL,NULL,14,1,1.00000,2.00,'Expired','2026-10-20 16:06:20'),(12,NULL,NULL,15,1,1.50000,30.00,'Expired','2026-10-20 16:06:20'),(13,NULL,NULL,16,1,4.00000,20.00,'Expired','2026-10-20 16:06:20'),(14,NULL,NULL,17,1,1.50000,90.00,'Expired','2026-10-20 16:06:20'),(15,NULL,NULL,18,1,0.80000,80.00,'Expired','2026-10-20 16:06:20'),(16,NULL,NULL,19,1,17.50000,700.00,'Expired','2026-10-20 16:06:20'),(17,NULL,NULL,20,1,6.00000,300.00,'Expired','2026-10-20 16:06:20'),(18,NULL,NULL,21,1,3.33333,100.00,'Expired','2026-10-20 16:06:20'),(19,NULL,NULL,22,1,0.75000,15.00,'Expired','2026-10-20 16:06:20'),(20,NULL,NULL,24,1,1.25000,50.00,'Expired','2026-10-20 16:06:20'),(21,NULL,NULL,32,1,0.75000,300.00,'Expired','2026-10-20 16:14:07'),(22,2,NULL,NULL,1,39.00000,39.00,'Expired','2026-10-20 16:17:10'),(23,NULL,10,NULL,1,2.38330,2.38,'Burnt','2026-11-20 03:14:42'),(24,1,NULL,NULL,2,30.50000,61.00,'Expired','2026-11-20 03:16:56'),(25,NULL,NULL,6,1,38.33333,765.90,'Expired','2026-11-20 03:16:57'),(26,NULL,NULL,7,1,38.33333,958.33,'Expired','2026-11-20 03:16:57'),(27,NULL,NULL,8,1,40.00000,600.00,'Expired','2026-11-20 03:16:57'),(28,NULL,NULL,26,1,0.40000,180.00,'Expired','2026-11-20 03:16:57'),(29,NULL,NULL,30,1,2.00000,340.00,'Expired','2026-11-20 03:16:57'),(30,NULL,NULL,31,1,1.50000,255.00,'Expired','2026-11-20 03:16:57'),(31,NULL,NULL,33,1,2.00000,400.00,'Expired','2026-11-20 03:16:57'),(32,NULL,NULL,34,1,0.50000,50.00,'Expired','2026-11-20 03:16:57'),(33,NULL,NULL,35,1,0.04000,19.40,'Expired','2026-11-20 03:16:57'),(34,4,NULL,NULL,1,61.00000,61.00,'Expired','2026-12-06 01:53:42'),(35,NULL,NULL,36,1,0.20000,98.00,'Expired','2026-12-06 01:53:42'),(36,NULL,NULL,37,1,0.20000,98.00,'Expired','2026-12-06 01:53:42'),(37,NULL,NULL,38,1,0.20000,88.00,'Expired','2026-12-06 01:53:42'),(38,NULL,NULL,39,1,0.50000,50.00,'Expired','2026-12-06 01:53:42');
/*!40000 ALTER TABLE `m5-waste_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m6-history`
--

DROP TABLE IF EXISTS `m6-history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m6-history` (
  `hist-Id` int(11) NOT NULL AUTO_INCREMENT,
  `ing-Id` int(11) DEFAULT NULL,
  `recing-Id` int(11) DEFAULT NULL,
  `prodbatch-Id` int(11) DEFAULT NULL,
  `fgm-Id` int(11) DEFAULT NULL,
  `hist-Action` text NOT NULL,
  `hist-Source` text NOT NULL,
  `hist-Timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`hist-Id`),
  KEY `fk_ing` (`ing-Id`),
  KEY `fk_prodb` (`prodbatch-Id`),
  KEY `fk_fgm` (`fgm-Id`),
  KEY `fk_recing` (`recing-Id`),
  CONSTRAINT `fk_fgm` FOREIGN KEY (`fgm-Id`) REFERENCES `m4-finishedgoods_master` (`fgm-Id`),
  CONSTRAINT `fk_ing` FOREIGN KEY (`ing-Id`) REFERENCES `m111-ingredient_item` (`ing-Id`),
  CONSTRAINT `fk_prodb` FOREIGN KEY (`prodbatch-Id`) REFERENCES `m3-production_batch` (`prodbatch-Id`),
  CONSTRAINT `fk_recing` FOREIGN KEY (`recing-Id`) REFERENCES `m2222-recipe_ingredient` (`recing-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m6-history`
--

LOCK TABLES `m6-history` WRITE;
/*!40000 ALTER TABLE `m6-history` DISABLE KEYS */;
INSERT INTO `m6-history` VALUES (1,1,NULL,NULL,NULL,'Stock Out Ingredients','Raw Ingredients','2026-10-21 05:59:55'),(2,6,NULL,NULL,NULL,'Stock Out Ingredients','Raw Ingredients','2026-10-21 06:04:20'),(3,8,NULL,NULL,NULL,'Stock Out Ingredients','Raw Ingredients','2026-10-21 06:05:44'),(4,33,NULL,NULL,NULL,'Stock In Ingredients','Raw Ingredients','2026-10-21 06:06:18'),(5,NULL,NULL,NULL,1,'Edited Batch Quantity/Expiration Date','Finished Goods','2026-10-21 06:06:57'),(6,NULL,12,NULL,NULL,'Edited Recipe Ingredient','Recipe Ingredient Table','2026-10-21 06:07:46'),(7,NULL,30,NULL,NULL,'Added Recipe Ingredient','Recipe Ingredient Table','2026-10-21 06:08:59'),(8,NULL,NULL,11,NULL,'Edited Batch','Production Queue','2026-10-21 06:10:10'),(9,NULL,NULL,11,NULL,'Cancelled Batch','Production Queue','2026-10-21 06:10:20'),(10,34,NULL,NULL,NULL,'Stock In Ingredients','Raw Ingredients','2026-10-27 11:52:35'),(11,35,NULL,NULL,NULL,'Stock In Ingredients','Raw Ingredients','2026-11-01 03:23:13'),(12,36,NULL,NULL,NULL,'Stock In Ingredients','Raw Ingredients','2026-11-01 03:24:05'),(13,37,NULL,NULL,NULL,'Stock In Ingredients','Raw Ingredients','2026-11-01 03:24:32'),(14,38,NULL,NULL,NULL,'Stock In Ingredients','Raw Ingredients','2026-11-01 03:25:09'),(15,NULL,31,NULL,NULL,'Added Recipe Ingredient','Recipe Ingredient Table','2026-11-01 04:18:01'),(16,NULL,32,NULL,NULL,'Added Recipe Ingredient','Recipe Ingredient Table','2026-11-01 04:18:11'),(18,NULL,NULL,15,NULL,'Edited Batch','Production Queue','2026-11-22 06:00:31'),(19,39,NULL,NULL,NULL,'Stock In Ingredients','Raw Ingredients','2026-11-22 06:01:22'),(20,NULL,NULL,13,NULL,'Cancelled Batch','Production Queue','2026-12-06 03:32:13'),(21,40,NULL,NULL,NULL,'Stock In Ingredients','Raw Ingredients','2026-12-07 20:39:21'),(22,NULL,NULL,18,NULL,'Edited Batch','Production Queue','2026-12-07 20:39:48'),(23,NULL,NULL,18,NULL,'Edited Batch','Production Queue','2026-12-07 20:39:53'),(25,NULL,NULL,NULL,8,'Edited Batch Quantity/Expiration Date','Finished Goods','2026-12-08 17:13:36');
/*!40000 ALTER TABLE `m6-history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m8-dispatch_log`
--

DROP TABLE IF EXISTS `m8-dispatch_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m8-dispatch_log` (
  `dl-Id` int(11) NOT NULL AUTO_INCREMENT,
  `fgm-Id` int(11) NOT NULL,
  `rec-Id` varchar(15) NOT NULL,
  `dl-RecipeVariant` varchar(50) DEFAULT NULL,
  `dl-Channel` varchar(30) NOT NULL DEFAULT 'POS-Retail',
  `dl-Timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `dl-QtyToSend` int(11) NOT NULL,
  `dl-Received` int(11) DEFAULT NULL,
  `dl-Status` text NOT NULL,
  PRIMARY KEY (`dl-Id`),
  KEY `fkd_fgmId` (`fgm-Id`),
  KEY `fkd_rec-Id` (`rec-Id`),
  CONSTRAINT `fkd_fgmId` FOREIGN KEY (`fgm-Id`) REFERENCES `m4-finishedgoods_master` (`fgm-Id`),
  CONSTRAINT `fkd_rec-Id` FOREIGN KEY (`rec-Id`) REFERENCES `m22-recipe_master` (`rec-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m8-dispatch_log`
--

LOCK TABLES `m8-dispatch_log` WRITE;
/*!40000 ALTER TABLE `m8-dispatch_log` DISABLE KEYS */;
INSERT INTO `m8-dispatch_log` VALUES (1,4,'CUS-SQR-CAK','SQR-662-BTR','POS-Retail','2026-11-01 18:47:28',1,0,'Cancelled'),(2,5,'VIE-DBL-ALM','OVR-VIE-DLM','POS-Retail','2026-11-01 18:46:47',1,1,'Received'),(3,5,'VIE-DBL-ALM','OVR-VIE-DLM','POS-Retail','2026-11-01 18:55:43',1,1,'Received'),(4,7,'VIE-DBL-ALM','OVR-VIE-DLM','POS-Retail','2026-12-08 16:12:16',1,1,'Received');
/*!40000 ALTER TABLE `m8-dispatch_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `m9-dispatch_record`
--

DROP TABLE IF EXISTS `m9-dispatch_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `m9-dispatch_record` (
  `dr-Id` int(11) NOT NULL AUTO_INCREMENT,
  `dl-Id` int(11) NOT NULL,
  `sxm-shiftId` int(11) DEFAULT NULL,
  `ua-managerUserId` int(11) DEFAULT NULL,
  `dr-Timestamp` timestamp NULL DEFAULT NULL,
  `dr-ReceivedQty` int(11) NOT NULL,
  `dr-ExpiryDate` date NOT NULL,
  `dr-Status` text NOT NULL,
  PRIMARY KEY (`dr-Id`),
  KEY `fk_dl-Id` (`dl-Id`),
  KEY `idx_dispatch_shift` (`sxm-shiftId`),
  KEY `idx_dispatch_manager` (`ua-managerUserId`),
  CONSTRAINT `fk_dispatch_manager` FOREIGN KEY (`ua-managerUserId`) REFERENCES `m15-user_account` (`ua-userID`),
  CONSTRAINT `fk_dispatch_shift` FOREIGN KEY (`sxm-shiftId`) REFERENCES `m16_shift_xmaster` (`sxm-shiftId`),
  CONSTRAINT `fk_dl-Id` FOREIGN KEY (`dl-Id`) REFERENCES `m8-dispatch_log` (`dl-Id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `m9-dispatch_record`
--

LOCK TABLES `m9-dispatch_record` WRITE;
/*!40000 ALTER TABLE `m9-dispatch_record` DISABLE KEYS */;
INSERT INTO `m9-dispatch_record` VALUES (5,2,NULL,NULL,'2026-11-01 18:46:47',1,'2026-11-30','Received'),(6,1,NULL,NULL,'2026-11-01 18:47:28',0,'2026-11-30','Cancelled'),(7,3,NULL,NULL,'2026-11-01 18:55:43',1,'2026-11-30','Received'),(8,4,NULL,5,'2026-12-08 16:12:16',1,'2026-11-30','Received');
/*!40000 ALTER TABLE `m9-dispatch_record` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'cl-inv_test'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-09 10:06:02
