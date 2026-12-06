-- =====================================================================
-- Kiosk tables for cl-inv_test (from the CkPrototype update, dump of 2026-12-06)
--
-- Adds ONLY these 6 new tables and their rows:
--   m13-cakefamily_category, m13.2-cakefamily_item, m13.3-cakefamily_variant
--   (the kiosk cake catalog), and m14-kioskcart_master, m14.2-kioskcart_item,
--   m14.3-kiosktransaction_master (kiosk orders; includes the 7 sample orders).
--
-- It does NOT drop, alter or insert into any existing table. The foreign keys
-- only reference existing rows in m22-recipe_master and m222-recipe_variant3.
-- If any of the 6 tables already exists, CREATE TABLE fails and nothing more runs.
--
-- Run: mysql -u root cl-inv_test < 20261206_add_kiosk_tables.sql
-- =====================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;

--
-- Table structure for table `m13-cakefamily_category`
--

CREATE TABLE `m13-cakefamily_category` (
  `cfc-Id` varchar(15) NOT NULL,
  `cfc-Name` varchar(200) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `m13-cakefamily_category`
--

INSERT INTO `m13-cakefamily_category` (`cfc-Id`, `cfc-Name`) VALUES
('Chicago', 'Chicago-Style Cheesecake'),
('Classic', 'Classic Celebration Cake'),
('Premium', 'Premium Celebration Cake');

-- --------------------------------------------------------

--
-- Table structure for table `m13.2-cakefamily_item`
--

CREATE TABLE `m13.2-cakefamily_item` (
  `cfi-Id` int(11) NOT NULL,
  `cfc-Id` varchar(15) NOT NULL,
  `rec-Id` varchar(15) NOT NULL,
  `cfi-Description` text NOT NULL,
  `cfi-Photopath` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `m13.2-cakefamily_item`
--

INSERT INTO `m13.2-cakefamily_item` (`cfi-Id`, `cfc-Id`, `rec-Id`, `cfi-Description`, `cfi-Photopath`) VALUES
(1, 'Premium', 'PRE-RED-VEL', 'Savor moist, crimson-hued velvet layers paired with a rich and tangy cream cheese filling. Finished with smooth white frosting swirls and dark chocolate shards, this timeless favorite delivers an elegant balance of subtle cocoa and velvety sweetness.', NULL),
(2, 'Premium', 'PRE-CAR-CIN', 'Enjoy warmly spiced carrot and cinnamon cake layers generously filled with smooth, luscious cream cheese. Topped with piped frosting rosettes and charming mini carrot accents, every slice offers comforting homestyle flavor with a festive finish.', NULL),
(3, 'Premium', 'PRE-UBE-MAC', 'Delight in soft, aromatic purple yam cake crowned with a generous mound of sweet, tender macapuno coconut strings. Framed by delicate whipped cream rosettes, this Filipino classic blends earthy ube richness with creamy tropical sweetness.', NULL),
(4, 'Premium', 'PRE-DRU-MOI', 'Indulge in an intensely decadent chocolate cake infused with bold notes of brandy and whiskey for a sophisticated grown-up treat. Dusted with rich cocoa powder and boasting a fudgy, melt-in-your-mouth center, it is crafted for true dark chocolate enthusiasts.', NULL),
(5, 'Premium', 'PRE-TIR-CRE', 'Experience delicate, coffee-kissed cake layers enveloped in airy mascarpone-style cream and finished with a rich dusting of cocoa. Every forkful balances bold espresso aroma with velvety sweetness, making it an effortless crowd-pleaser for coffee lovers.', NULL),
(6, 'Premium', 'PRE-CHC-RUM', 'Treat yourself to rich chocolate cake layers elevated by warm hints of dark rum and luscious caramel. Coated in glossy dark chocolate ganache and topped with decadent truffle rosettes, this cake brings deep, celebratory indulgence to any occasion.', NULL),
(7, 'Classic', 'CLA-CHL-BLU', 'Indulge in a velvety, no-bake cream cheese filling layered over a buttery graham cracker crust and generously topped with sweet-tart blueberry compote. Served chilled in a convenient 6x2.5\" tin can, this refreshing classic offers the perfect balance of rich creaminess and fruity brightness in every spoonful.', NULL),
(8, 'Classic', 'CLA-CHL-MAN', 'Enjoy a tropical twist on a beloved classic featuring a smooth, creamy cheesecake base paired with a crisp graham crust and luscious ripe mango topping. Perfectly chilled in a 6x2.5\" tin can, every bite delivers a refreshing burst of sweet, sunny mango flavor that melts in your mouth.', NULL),
(9, 'Classic', 'CLA-CHL-STR', 'Treat yourself to a rich and silky chilled cheesecake set on a golden graham crust and crowned with a vibrant, ruby-red strawberry glaze. Packaged in a ready-to-enjoy 6x2.5\" tin can, this dessert combines tangy-sweet berry goodness with cool, creamy indulgence.', NULL),
(10, 'Classic', 'CLA-BBL-CHE', 'Enjoy a dense, oven-baked cream cheese cake bordered by snowy whipped cream and generously filled with glossy blueberry compote. Its rich, velvety texture pairs seamlessly with the bright, fruity tang of real blueberries in every bite.', NULL),
(11, 'Classic', 'CLA-BST-CHE', 'Savor a classic baked cheesecake crowned with a vibrant, ruby-red strawberry topping and framed by fluffy whipped cream. Combining creamy richness with sweet-tart berry freshness, this centerpiece dessert is both visually striking and deeply satisfying.', NULL),
(12, 'Classic', 'CLA-MAN-CAR', 'Delight in light, airy chiffon cake layered with silky caramel cream and topped with juicy, golden mango cubes. Finished with delicate cream rosettes, this refreshing creation delivers a harmonious blend of tropical sweetness and velvety caramel.', NULL),
(13, 'Classic', 'CLA-UBE-CAR', 'Experience fluffy purple yam chiffon cake coated in vibrant ube glaze and accented with whipped cream rosettes and caramel drops. Light yet deeply flavorful, it pairs classic Filipino ube richness with hints of sweet, buttery caramel.', NULL),
(14, 'Classic', 'CLA-YEM-CAR', 'Indulge in soft, cloud-like chiffon blanketed in smooth, golden yema custard frosting and garnished with caramel-topped cream swirls. Sweet, nostalgic, and melt-in-your-mouth tender, this beloved classic is made for joyful celebrations.', NULL),
(15, 'Chicago', 'CHI-BLU-CHE', 'Enjoy a creamy, golden-edged cheesecake set on a crisp graham crust and lavishly topped with dark, juicy blueberry compote. Each slice offers a satisfying contrast between luscious cream cheese richness and sweet-tart berry flavor.', NULL),
(16, 'Chicago', 'CHI-SMO-CHE', 'Dive into a decadent chocolate-swirled cheesecake crowned with toasted, gooey marshmallows, chocolate drizzle, and crunchy graham crumbs. Capturing all the nostalgic warmth of a campfire classic, this indulgent treat satisfies every sweet craving.', NULL),
(17, 'Chicago', 'CHI-MWC-CHE', 'Savor the refined harmony of earthy, premium green tea and creamy white chocolate swirled into a rich baked cheesecake. Topped with a smooth matcha glaze and delicate garnish, it offers a balanced, not-too-sweet finish for tea lovers.', NULL),
(18, 'Chicago', 'CHI-ALC-CHE', 'Treat yourself to a velvety white chocolate cheesecake generously blanketed in toasted, crunchy sliced almonds. Inspired by the iconic pastry flavor, every bite delivers a delightful contrast of nutty crunch and creamy sweetness.', NULL),
(19, 'Chicago', 'CHI-BCC-CHE', 'Enjoy the comforting flavors of ripe, sweet banana baked into a rich cream cheese base studded with melty chocolate chips. Finished with chocolate drizzles and banana accents, this hearty cheesecake turns a timeless pairing into pure decadence.', NULL),
(20, 'Chicago', 'CHI-UBE-CHE', 'Delight in a rich, creamy purple yam cheesecake crowned with sweet macapuno coconut strings and bordered by fluffy cream puffs. Combining velvety cheesecake texture with iconic Filipino flavors, this showstopper is both indulgent and comforting.', NULL),
(21, 'Chicago', 'CHI-ORO-CHE', 'Indulge in a rich cookies-and-cream cheesecake loaded with crushed chocolate sandwich cookies and topped with whole Oreo halves and dark ganache. Every creamy, chocolatey bite delivers the irresistible crunch and sweetness of everyone\'s favorite cookie.', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `m13.3-cakefamily_variant`
--

CREATE TABLE `m13.3-cakefamily_variant` (
  `cfv-Id` int(11) NOT NULL,
  `cfi-Id` int(11) NOT NULL,
  `recvar-Id` varchar(15) NOT NULL,
  `cfv-Height` varchar(15) NOT NULL,
  `cfv-Width` varchar(15) NOT NULL,
  `cfv-Price` decimal(10,2) NOT NULL,
  `cfv-Pax` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `m13.3-cakefamily_variant`
--

INSERT INTO `m13.3-cakefamily_variant` (`cfv-Id`, `cfi-Id`, `recvar-Id`, `cfv-Height`, `cfv-Width`, `cfv-Price`, `cfv-Pax`) VALUES
(1, 7, 'CLA-B62-CHL', '2.5 Inches', '6 Inches', 465.00, '4-6 Pax'),
(2, 8, 'CLA-M62-CHL', '2.5 Inches', '6 Inches', 465.00, '4-6 Pax'),
(3, 9, 'CLA-S62-CHL', '2.5 Inches', '6 Inches', 465.00, '4-6 Pax'),
(4, 10, 'CLA-B62-BKD', '2.5 Inches', '6 Inches', 650.00, '4-6 Pax'),
(5, 10, 'CLA-B82-BKD', '2.5 Inches', '8 Inches', 1200.00, '8-12 Pax'),
(6, 11, 'CLA-S62-BKD', '2.5 Inches', '6 Inches', 650.00, '4-6 Pax'),
(7, 11, 'CLA-S82-BKD', '2.5 Inches', '8 Inches', 1200.00, '8-12 Pax'),
(8, 12, 'CLA-M62-CML', '2 Inches', '6 Inches', 599.00, '4-6 Pax'),
(9, 12, 'CLA-M63-CML', '3 Inches', '6 Inches', 799.00, '6-8 Pax'),
(10, 12, 'CLA-M64-CML', '4 Inches', '6 Inches', 995.00, '8-10 Pax'),
(11, 12, 'CLA-M82-CML', '2 Inches', '8 Inches', 1150.00, '10-12 Pax'),
(12, 13, 'CLA-U62-CML', '2 Inches', '6 Inches', 599.00, '4-6 Pax'),
(13, 13, 'CLA-U63-CML', '3 Inches', '6 Inches', 799.00, '6-8 Pax'),
(14, 13, 'CLA-U64-CML', '4 Inches', '6 Inches', 995.00, '8-10 Pax'),
(15, 13, 'CLA-U82-CML', '2 Inches', '8 Inches', 1150.00, '10-12 Pax'),
(16, 14, 'CLA-Y62-CML', '2 Inches', '6 Inches', 599.00, '4-6 Pax'),
(17, 14, 'CLA-Y63-CML', '3 Inches', '6 Inches', 799.00, '6-8 Pax'),
(18, 14, 'CLA-Y64-CML', '4 Inches', '6 Inches', 995.00, '8-10 Pax'),
(19, 14, 'CLA-Y82-CML', '2 Inches', '8 Inches', 1150.00, '10-12 Pax'),
(20, 1, 'PRE-R62-VEL', '2 Inches', '6 Inches', 650.00, '4-6 Pax'),
(21, 1, 'PRE-R63-VEL', '3 Inches', '6 Inches', 850.00, '6-8 Pax'),
(22, 1, 'PRE-R64-VEL', '4 Inches', '6 Inches', 1045.00, '8-10 Pax'),
(23, 1, 'PRE-R82-VEL', '2 Inches', '8 Inches', 1200.00, '10-12 Pax'),
(24, 2, 'PRE-C62-CIN', '2 Inches', '6 Inches', 650.00, '4-6 Pax'),
(25, 2, 'PRE-C63-CIN', '3 Inches', '6 Inches', 850.00, '6-8 Pax'),
(26, 2, 'PRE-C64-CIN', '4 Inches', '6 Inches', 1045.00, '8-10 Pax'),
(27, 2, 'PRE-C82-CIN', '2 Inches', '8 Inches', 1200.00, '10-12 Pax'),
(28, 3, 'PRE-U62-MCP', '2 Inches', '6 Inches', 695.00, '4-6 Pax'),
(29, 3, 'PRE-U63-MCP', '3 Inches', '6 Inches', 895.00, '6-8 Pax'),
(30, 3, 'PRE-U64-MCP', '4 Inches', '6 Inches', 1099.00, '8-10 Pax'),
(31, 3, 'PRE-U82-MCP', '2 Inches', '8 Inches', 1250.00, '10-12 Pax'),
(32, 4, 'PRE-D62-MCH', '2 Inches', '6 Inches', 795.00, '4-6 Pax'),
(33, 4, 'PRE-D63-MCH', '3 Inches', '6 Inches', 1085.00, '6-8 Pax'),
(34, 4, 'PRE-D64-MCH', '4 Inches', '6 Inches', 1295.00, '8-10 Pax'),
(35, 4, 'PRE-D82-MCH', '2 Inches', '8 Inches', 1445.00, '10-12 Pax'),
(36, 5, 'PRE-T62-CCC', '2 Inches', '6 Inches', 795.00, '4-6 Pax'),
(37, 5, 'PRE-T63-CCC', '3 Inches', '6 Inches', 1085.00, '6-8 Pax'),
(38, 5, 'PRE-T64-CCC', '4 Inches', '6 Inches', 1295.00, '8-10 Pax'),
(39, 5, 'PRE-T82-CCC', '2 Inches', '8 Inches', 1445.00, '10-12 Pax'),
(40, 6, 'PRE-R62-RMC', '2 Inches', '6 Inches', 795.00, '4-6 Pax'),
(41, 6, 'PRE-R63-RMC', '3 Inches', '6 Inches', 1085.00, '6-8 Pax'),
(42, 6, 'PRE-R64-RMC', '4 Inches', '6 Inches', 1295.00, '8-10 Pax'),
(43, 6, 'PRE-R82-RMC', '2 Inches', '8 Inches', 1445.00, '10-12 Pax'),
(44, 21, 'CHI-8IN-ORO', '8 Inches', '8 Inches', 1200.00, '8-12 Pax'),
(45, 21, 'CHI-6IN-ORO', '6 Inches', '6 Inches', 650.00, '4-6 Pax'),
(46, 15, 'CHI-8IN-BLU', '8 Inches', '8 Inches', 1200.00, '8-12 Pax'),
(47, 15, 'CHI-6IN-BLU', '6 Inches', '6 Inches', 650.00, '4-6 Pax'),
(48, 16, 'CHI-8IN-SMO', '8 Inches', '8 Inches', 1200.00, '8-12 Pax'),
(49, 16, 'CHI-6IN-SMO', '6 Inches', '6 Inches', 650.00, '4-6 Pax'),
(50, 18, 'CHI-8IN-ALC', '8 Inches', '8 Inches', 1350.00, '8-12 Pax'),
(51, 18, 'CHI-6IN-ALC', '6 Inches', '6 Inches', 700.00, '4-6 Pax'),
(52, 17, 'CHI-8IN-MWC', '8 Inches', '8 Inches', 1250.00, '8-12 Pax'),
(53, 17, 'CHI-6IN-MWC', '6 Inches', '6 Inches', 675.00, '4-6 Pax'),
(54, 19, 'CHI-8IN-BCC', '8 Inches', '8 Inches', 1200.00, '8-12 Pax'),
(55, 19, 'CHI-6IN-BCC', '6 Inches', '6 Inches', 650.00, '4-6 Pax'),
(56, 20, 'CHI-8IN-UBE', '8 Inches', '8 Inches', 1300.00, '8-12 Pax'),
(57, 20, 'CHI-6IN-UBE', '6 Inches', '6 Inches', 675.00, '4-6 Pax');

-- --------------------------------------------------------

--
-- Table structure for table `m14-kioskcart_master`
--

CREATE TABLE `m14-kioskcart_master` (
  `kcm-OrderId` int(11) NOT NULL,
  `kcm-OrderTicketNo` int(50) NOT NULL,
  `kcm-OrderDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `kcm-OrderAmountDue` double(10,2) NOT NULL,
  `kcm-OrderStatus` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `m14-kioskcart_master`
--

INSERT INTO `m14-kioskcart_master` (`kcm-OrderId`, `kcm-OrderTicketNo`, `kcm-OrderDate`, `kcm-OrderAmountDue`, `kcm-OrderStatus`) VALUES
(1, 1, '2026-11-24 03:49:55', 930.00, 'Payment Pending'),
(2, 2, '2026-11-24 03:56:10', 1950.00, 'Payment Pending'),
(3, 3, '2026-11-24 04:01:15', 930.00, 'Payment Pending'),
(4, 4, '2026-11-24 04:04:53', 465.00, 'Payment Pending'),
(5, 5, '2026-11-24 06:01:51', 930.00, 'Payment Pending'),
(6, 6, '2026-11-24 06:15:02', 1395.00, 'Payment Pending'),
(7, 1, '2026-12-05 08:25:28', 465.00, 'Payment Pending');

-- --------------------------------------------------------

--
-- Table structure for table `m14.2-kioskcart_item`
--

CREATE TABLE `m14.2-kioskcart_item` (
  `kci-ItemId` int(11) NOT NULL,
  `kcm-OrderId` int(11) NOT NULL,
  `kci-ProductId` varchar(255) NOT NULL,
  `kci-ProductName` varchar(255) NOT NULL,
  `kci-Quantity` int(50) NOT NULL,
  `kci-UnitPrice` double(10,2) NOT NULL,
  `kci-LineTotal` double(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `m14.2-kioskcart_item`
--

INSERT INTO `m14.2-kioskcart_item` (`kci-ItemId`, `kcm-OrderId`, `kci-ProductId`, `kci-ProductName`, `kci-Quantity`, `kci-UnitPrice`, `kci-LineTotal`) VALUES
(1, 1, 'CLA-B62-CHL', 'Chilled Blueberry Cheesecake - 6x2.5', 1, 465.00, 465.00),
(2, 1, 'CLA-B62-CHL', 'Chilled Blueberry Cheesecake - 6x2.5', 1, 465.00, 465.00),
(3, 2, 'PRE-R62-VEL', 'Red Velvet Cake - 6x2', 1, 650.00, 650.00),
(4, 2, 'PRE-R62-VEL', 'Red Velvet Cake - 6x2', 2, 650.00, 1300.00),
(5, 3, 'CLA-B62-CHL', 'Chilled Blueberry Cheesecake - 6x2.5', 2, 465.00, 930.00),
(6, 4, 'CLA-B62-CHL', 'Chilled Blueberry Cheesecake - 6x2.5', 1, 465.00, 465.00),
(7, 5, 'CLA-B62-CHL', 'Chilled Blueberry Cheesecake - 6x2.5', 2, 465.00, 930.00),
(8, 6, 'CLA-B62-CHL', 'Chilled Blueberry Cheesecake - 6x2.5', 3, 465.00, 1395.00),
(9, 7, 'CLA-B62-CHL', 'Chilled Blueberry Cheesecake - 6x2.5', 1, 465.00, 465.00);

-- --------------------------------------------------------

--
-- Table structure for table `m14.3-kiosktransaction_master`
--

CREATE TABLE `m14.3-kiosktransaction_master` (
  `ktm-TransactionId` int(11) NOT NULL,
  `kcm-OrderId` int(11) NOT NULL,
  `ktm-InvoiceNo` varchar(250) NOT NULL,
  `ktm-TransactionDate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `ktm-AmountDue` double(10,2) NOT NULL,
  `ktm-AmountTendered` double(10,2) NOT NULL,
  `ktm-Change` double(10,2) NOT NULL,
  `ktm-PaymentMode` text NOT NULL,
  `ktm-ReferenceNo` varchar(250) NOT NULL,
  `ktm-Status` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--

-- Indexes for `m13-cakefamily_category`
ALTER TABLE `m13-cakefamily_category`
  ADD PRIMARY KEY (`cfc-Id`);

-- Indexes for `m13.2-cakefamily_item`
ALTER TABLE `m13.2-cakefamily_item`
  ADD PRIMARY KEY (`cfi-Id`),
  ADD KEY `fkcf_rec-Id` (`rec-Id`),
  ADD KEY `fkcf_cfc-Id` (`cfc-Id`);

-- Indexes for `m13.3-cakefamily_variant`
ALTER TABLE `m13.3-cakefamily_variant`
  ADD PRIMARY KEY (`cfv-Id`),
  ADD KEY `fkcf_cfi-Id` (`cfi-Id`),
  ADD KEY `fkcf_recvar-Id` (`recvar-Id`);

-- Indexes for `m14-kioskcart_master`
ALTER TABLE `m14-kioskcart_master`
  ADD PRIMARY KEY (`kcm-OrderId`);

-- Indexes for `m14.2-kioskcart_item`
ALTER TABLE `m14.2-kioskcart_item`
  ADD PRIMARY KEY (`kci-ItemId`),
  ADD KEY `fkc_kcm-OrderId` (`kcm-OrderId`);

-- Indexes for `m14.3-kiosktransaction_master`
ALTER TABLE `m14.3-kiosktransaction_master`
  ADD PRIMARY KEY (`ktm-TransactionId`),
  ADD KEY `fkt_kcm-OrderId` (`kcm-OrderId`);

-- AUTO_INCREMENT for `m13.2-cakefamily_item`
ALTER TABLE `m13.2-cakefamily_item`
  MODIFY `cfi-Id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

-- AUTO_INCREMENT for `m13.3-cakefamily_variant`
ALTER TABLE `m13.3-cakefamily_variant`
  MODIFY `cfv-Id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=58;

-- AUTO_INCREMENT for `m14-kioskcart_master`
ALTER TABLE `m14-kioskcart_master`
  MODIFY `kcm-OrderId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

-- AUTO_INCREMENT for `m14.2-kioskcart_item`
ALTER TABLE `m14.2-kioskcart_item`
  MODIFY `kci-ItemId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

-- AUTO_INCREMENT for `m14.3-kiosktransaction_master`
ALTER TABLE `m14.3-kiosktransaction_master`
  MODIFY `ktm-TransactionId` int(11) NOT NULL AUTO_INCREMENT;

-- Constraints for `m13.2-cakefamily_item`
ALTER TABLE `m13.2-cakefamily_item`
  ADD CONSTRAINT `fkcf_cfc-Id` FOREIGN KEY (`cfc-Id`) REFERENCES `m13-cakefamily_category` (`cfc-Id`),
  ADD CONSTRAINT `fkcf_rec-Id` FOREIGN KEY (`rec-Id`) REFERENCES `m22-recipe_master` (`rec-Id`);

-- Constraints for `m13.3-cakefamily_variant`
ALTER TABLE `m13.3-cakefamily_variant`
  ADD CONSTRAINT `fkcf_cfi-Id` FOREIGN KEY (`cfi-Id`) REFERENCES `m13.2-cakefamily_item` (`cfi-Id`),
  ADD CONSTRAINT `fkcf_recvar-Id` FOREIGN KEY (`recvar-Id`) REFERENCES `m222-recipe_variant3` (`recvar-Id`);

-- Constraints for `m14.2-kioskcart_item`
ALTER TABLE `m14.2-kioskcart_item`
  ADD CONSTRAINT `fkc_kcm-OrderId` FOREIGN KEY (`kcm-OrderId`) REFERENCES `m14-kioskcart_master` (`kcm-OrderId`);

-- Constraints for `m14.3-kiosktransaction_master`
ALTER TABLE `m14.3-kiosktransaction_master`
  ADD CONSTRAINT `fkt_kcm-OrderId` FOREIGN KEY (`kcm-OrderId`) REFERENCES `m14-kioskcart_master` (`kcm-OrderId`);
