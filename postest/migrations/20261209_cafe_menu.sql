-- Café menu for the PoS-Retail counter (HG-MAIN), product photos, and two kiosk cashiers.
-- Safe to run more than once: every insert checks that its row is not there yet.
--
-- 1. Sliced cakes. Each sliced cake gets a new "Slice" size in Inventory: 1/8 of the 8" cake, so a
--    production batch of N slices uses N/8 of the whole-cake formula, and the slices are dispatched
--    to the POS one by one like croissants. The POS sells them in a new "Sliced Cakes" category,
--    priced at 1/8 of the whole 8" price plus a 25% café markup, rounded to the nearest ₱5.
-- 2. Café items: cupcakes, the seven macarons, donuts and the two croissants not yet on the POS.
--    A POS product is matched to its recipe by name and variant (pti-Name = rec-Name,
--    pti-Variant = recvar-Type, in a category with the recipe's reccat-Id), so the names follow the
--    recipes exactly; that is how dispatched stock reaches the right product.
-- 3. Photos: POS products and kiosk standard cakes reuse their recipe's photo; sliced cakes and
--    Cornetto get their own from assets/img/products/ (credits in its CREDITS.md).
-- 4. Two sample Bakeshop Cashier accounts for the kiosk counter (password: Kiosk@2026).
--
-- After running this, recost the new slice sizes:  php invtest/migrations/refresh_recipe_costs.php

START TRANSACTION;

-- ---------------------------------------------------------------------------------------------
-- 1. Slice sizes in Inventory
-- ---------------------------------------------------------------------------------------------
DROP TEMPORARY TABLE IF EXISTS `tmp_slice`;
CREATE TEMPORARY TABLE `tmp_slice` (
  `slice_id` varchar(15) NOT NULL PRIMARY KEY,
  `rec_id`   varchar(15) NOT NULL,
  `base_id`  varchar(15) NOT NULL,
  `price`    decimal(10,2) NOT NULL
);
INSERT INTO `tmp_slice` VALUES
  ('PRE-RSL-VEL', 'PRE-RED-VEL', 'PRE-R82-VEL', 190.00),  -- 8x2 ₱1,200
  ('PRE-TSL-CCC', 'PRE-TIR-CRE', 'PRE-T82-CCC', 225.00),  -- 8x2 ₱1,445
  ('PRE-CSL-CIN', 'PRE-CAR-CIN', 'PRE-C82-CIN', 190.00),  -- 8x2 ₱1,200
  ('PRE-RSL-RMC', 'PRE-CHC-RUM', 'PRE-R82-RMC', 225.00),  -- 8x2 ₱1,445
  ('PRE-USL-MCP', 'PRE-UBE-MAC', 'PRE-U82-MCP', 195.00),  -- 8x2 ₱1,250
  ('PRE-DSL-MCH', 'PRE-DRU-MOI', 'PRE-D82-MCH', 225.00),  -- 8x2 ₱1,445
  ('CHI-SLC-BLU', 'CHI-BLU-CHE', 'CHI-8IN-BLU', 190.00),  -- 8"  ₱1,200
  ('CHI-SLC-ORO', 'CHI-ORO-CHE', 'CHI-8IN-ORO', 190.00),  -- 8"  ₱1,200
  ('CHI-SLC-UBE', 'CHI-UBE-CHE', 'CHI-8IN-UBE', 205.00),  -- 8"  ₱1,300
  ('CHI-SLC-MWC', 'CHI-MWC-CHE', 'CHI-8IN-MWC', 195.00);  -- 8"  ₱1,250

-- The variant must be in both tables: variant3 is what the pages list, variant2 is what the
-- recipe-ingredient rows point at.
INSERT INTO `m222-recipe_variant2` (`recvar-Id`, `rec-Id`, `recvar-SvgPerBatch`, `recvar-SizeOrPcs`, `recvar-RecCost`, `recvar-Foundation`)
SELECT s.`slice_id`, s.`rec_id`, 1, 'Slice', NULL, NULL
FROM `tmp_slice` s
WHERE NOT EXISTS (SELECT 1 FROM `m222-recipe_variant2` v WHERE v.`recvar-Id` = s.`slice_id`);

INSERT INTO `m222-recipe_variant3` (`recvar-Id`, `rec-Id`, `recvar-Type`, `recvar-SvgPerBatch`, `recvar-RecCost`)
SELECT s.`slice_id`, s.`rec_id`, 'Slice', 1, NULL
FROM `tmp_slice` s
WHERE NOT EXISTS (SELECT 1 FROM `m222-recipe_variant3` v WHERE v.`recvar-Id` = s.`slice_id`);

-- Formula: 1/8 of the whole 8" cake, ingredient by ingredient (only for slices with no formula yet).
INSERT INTO `m2222-recipe_ingredient` (`recvar-Id`, `ingmaster-Id`, `recing-UnitType`, `recing-QtyNeed`)
SELECT s.`slice_id`, ri.`ingmaster-Id`, ri.`recing-UnitType`, GREATEST(ROUND(ri.`recing-QtyNeed` / 8, 2), 0.01)
FROM `tmp_slice` s
JOIN `m2222-recipe_ingredient` ri ON ri.`recvar-Id` = s.`base_id`
WHERE NOT EXISTS (SELECT 1 FROM `m2222-recipe_ingredient` x WHERE x.`recvar-Id` = s.`slice_id`)
ORDER BY s.`slice_id`, ri.`recing-Id`;

-- ---------------------------------------------------------------------------------------------
-- 2. POS categories and products
-- ---------------------------------------------------------------------------------------------
INSERT INTO `m10-product_category` (`reccat-Id`, `ptc-Category`)
SELECT c.`reccat`, c.`name`
FROM (SELECT 'CAT-SCK' AS `reccat`, 'Sliced Cakes' AS `name`, 1 AS `pos`
      UNION ALL SELECT 'CAT-CUP', 'Cupcakes', 2
      UNION ALL SELECT 'CAT-MAC', 'Macarons', 3
      UNION ALL SELECT 'CAT-DNT', 'Donuts', 4) c
WHERE NOT EXISTS (SELECT 1 FROM `m10-product_category` p WHERE p.`ptc-Category` = c.`name`)
ORDER BY c.`pos`;

DROP TEMPORARY TABLE IF EXISTS `tmp_product`;
CREATE TEMPORARY TABLE `tmp_product` (
  `pos`      int NOT NULL PRIMARY KEY,
  `category` varchar(30) NOT NULL,
  `name`     varchar(50) NOT NULL,
  `variant`  varchar(50) DEFAULT NULL,
  `price`    decimal(10,2) NOT NULL
);
INSERT INTO `tmp_product` (`pos`, `category`, `name`, `variant`, `price`)
SELECT 100 + (@slice := @slice + 1), 'Sliced Cakes', r.`rec-Name`, 'Slice', s.`price`
FROM `tmp_slice` s
JOIN `m22-recipe_master` r ON r.`rec-Id` = s.`rec_id`
CROSS JOIN (SELECT @slice := 0) init
ORDER BY FIELD(s.`slice_id`, 'PRE-RSL-VEL', 'PRE-TSL-CCC', 'PRE-CSL-CIN', 'PRE-RSL-RMC', 'PRE-USL-MCP',
                             'PRE-DSL-MCH', 'CHI-SLC-BLU', 'CHI-SLC-ORO', 'CHI-SLC-UBE', 'CHI-SLC-MWC');
INSERT INTO `tmp_product` (`pos`, `category`, `name`, `variant`, `price`) VALUES
  (201, 'Cupcakes',     'Base Cupcake',                     'Standard',  95.00),
  (301, 'Macarons',     'Dark Chocolate Pistachio',         'Standard',  75.00),
  (302, 'Macarons',     'White Chocolate Pistachio',        'Standard',  75.00),
  (303, 'Macarons',     'Lemon White Chocolate',            'Standard',  65.00),
  (304, 'Macarons',     'Mango Ganache',                    'Standard',  65.00),
  (305, 'Macarons',     'Salted Caramel Mocha',             'Standard',  65.00),
  (306, 'Macarons',     'Strawberry Cream',                 'Standard',  65.00),
  (307, 'Macarons',     'Ube Ganache',                      'Standard',  65.00),
  (401, 'Donuts',       'Personalized Base Donut',          'Standard', 120.00),
  (501, 'Viennoiserie', 'Strawberry Croissant',             'Standard', 260.00),
  (502, 'Viennoiserie', 'Plain Pain Au Chocolat Croissant', 'Standard', 240.00);

INSERT INTO `m10.1-product_information` (`ptc-Id`, `pti-Photo`, `pti-Name`, `pti-Variant`, `pti-Price`)
SELECT c.`ptc-Id`, NULL, t.`name`, t.`variant`, t.`price`
FROM `tmp_product` t
JOIN `m10-product_category` c ON c.`ptc-Category` = t.`category`
WHERE NOT EXISTS (
  SELECT 1 FROM `m10.1-product_information` p
  WHERE p.`ptc-Id` = c.`ptc-Id` AND p.`pti-Name` = t.`name` AND p.`pti-Variant` <=> t.`variant`
)
ORDER BY t.`pos`;

-- ---------------------------------------------------------------------------------------------
-- 3. Photos (only where none is set yet)
-- ---------------------------------------------------------------------------------------------
-- POS products with a recipe: the recipe's photo.
UPDATE `m10.1-product_information` p
JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
JOIN `m22-recipe_master` r ON r.`reccat-Id` = c.`reccat-Id` AND r.`rec-Name` = p.`pti-Name`
SET p.`pti-Photo` = r.`rec-PhotoPath`
WHERE (p.`pti-Photo` IS NULL OR p.`pti-Photo` = '')
  AND r.`rec-PhotoPath` IS NOT NULL AND r.`rec-PhotoPath` <> '';

-- Sliced cakes: a photo of a slice rather than the whole cake (replaces the recipe photo set above).
UPDATE `m10.1-product_information` p
JOIN `m10-product_category` c ON c.`ptc-Id` = p.`ptc-Id`
JOIN `m22-recipe_master` r ON r.`reccat-Id` = c.`reccat-Id` AND r.`rec-Name` = p.`pti-Name`
SET p.`pti-Photo` = CONCAT('assets/img/products/SLICE-', r.`rec-Id`, '.jpg')
WHERE p.`pti-Variant` = 'Slice'
  AND r.`rec-Id` IN ('PRE-RED-VEL', 'PRE-TIR-CRE', 'PRE-CAR-CIN', 'PRE-CHC-RUM', 'PRE-UBE-MAC', 'PRE-DRU-MOI',
                     'CHI-BLU-CHE', 'CHI-ORO-CHE', 'CHI-UBE-CHE', 'CHI-MWC-CHE')
  AND (p.`pti-Photo` IS NULL OR p.`pti-Photo` = '' OR p.`pti-Photo` = r.`rec-PhotoPath`);

-- Cornetto (no recipe): one photo per flavour.
UPDATE `m10.1-product_information`
SET `pti-Photo` = CASE `pti-Variant`
    WHEN 'Rocky Road' THEN 'assets/img/products/CORNETTO-ROCKY-ROAD.jpg'
    WHEN 'Strawberry' THEN 'assets/img/products/CORNETTO-STRAWBERRY.jpg'
    WHEN 'Vanilla'    THEN 'assets/img/products/CORNETTO-VANILLA.jpg'
    WHEN 'Matcha'     THEN 'assets/img/products/CORNETTO-MATCHA.jpg'
  END
WHERE `pti-Name` = 'Cornetto' AND `pti-Variant` IN ('Rocky Road', 'Strawberry', 'Vanilla', 'Matcha')
  AND (`pti-Photo` IS NULL OR `pti-Photo` = '');

-- Kiosk standard cakes: the recipe's photo.
UPDATE `m13.2-cakefamily_item` i
JOIN `m22-recipe_master` r ON r.`rec-Id` = i.`rec-Id`
SET i.`cfi-Photopath` = r.`rec-PhotoPath`
WHERE (i.`cfi-Photopath` IS NULL OR i.`cfi-Photopath` = '')
  AND r.`rec-PhotoPath` IS NOT NULL AND r.`rec-PhotoPath` <> '';

-- ---------------------------------------------------------------------------------------------
-- 4. Kiosk cashiers (PoS-Kiosk, bs-SystemId 5)
-- ---------------------------------------------------------------------------------------------
INSERT INTO `m15-user_account` (`bs-SystemId`, `ua-fullName`, `ua-username`, `ua-passwordHash`, `ua-userRole`, `ua-is_active`, `ua-createdAt`, `ua-updatedAt`)
SELECT 5, a.`full_name`, a.`username`, '$2y$10$bkTu7MiYFG9y702oxe90jeJC8bq4s6PKS0wrGc9DkVWAbCTRtnUD2', 'Bakeshop Cashier', 1,
       '2026-09-14 09:00:00', '2026-09-14 09:00:00'
FROM (SELECT 'Liza Marie Garcia' AS `full_name`, 'lmgarcia' AS `username`, 1 AS `pos`
      UNION ALL SELECT 'John Paul Villanueva', 'jpvillanueva', 2) a
WHERE NOT EXISTS (SELECT 1 FROM `m15-user_account` u WHERE u.`ua-username` = a.`username`)
ORDER BY a.`pos`;

DROP TEMPORARY TABLE IF EXISTS `tmp_slice`;
DROP TEMPORARY TABLE IF EXISTS `tmp_product`;

COMMIT;
