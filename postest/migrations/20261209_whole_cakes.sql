-- Whole cakes at the PoS-Retail café, and slices cut from them on demand.
-- Run after 20261209_cafe_menu.sql. Safe to run more than once.
--
-- * Inventory sends whole cakes to the café. The counter sells them whole ("Whole Cakes" category:
--   the 8" and the 6" of the ten sliced cakes) or by the slice.
-- * A slice product names the whole cake it is cut from (pti-CutFrom) and how many slices one cake
--   gives (pti-CutYield = 8). When a slice is sold and no cut slices are left, checkout cuts the oldest
--   whole cake: the whole batch goes down by one and a slice batch of 8 is added that records the cake
--   it came from (pts-CutFromId) and when it was cut (pts-CutAt). Cut slices are good for at most two
--   days after cutting (and never past the cake's own best-before date). 6" cakes are sold whole only.
-- * Eight slices add up to the whole cake: each 8" whole price is a multiple of ₱40, so a slice is
--   whole ÷ 8 in exact ₱5 steps. The kiosk sells the same 8" cakes at the same prices.

-- 1. Columns -------------------------------------------------------------------------------------
ALTER TABLE `m10.1-product_information`
    ADD COLUMN IF NOT EXISTS `pti-CutFrom` int(11) DEFAULT NULL AFTER `pti-Price`,
    ADD COLUMN IF NOT EXISTS `pti-CutYield` tinyint(3) UNSIGNED DEFAULT NULL AFTER `pti-CutFrom`;
ALTER TABLE `m10.1-product_information`
    ADD CONSTRAINT `fk_pti_cutfrom` FOREIGN KEY IF NOT EXISTS (`pti-CutFrom`)
        REFERENCES `m10.1-product_information` (`pti-Id`);

ALTER TABLE `m10.2-product_stock`
    ADD COLUMN IF NOT EXISTS `pts-CutFromId` int(11) DEFAULT NULL AFTER `pts-Expiry`,
    ADD COLUMN IF NOT EXISTS `pts-CutAt` datetime DEFAULT NULL AFTER `pts-CutFromId`;
ALTER TABLE `m10.2-product_stock`
    ADD CONSTRAINT `fk_pts_cutfrom` FOREIGN KEY IF NOT EXISTS (`pts-CutFromId`)
        REFERENCES `m10.2-product_stock` (`pts-Id`);

START TRANSACTION;

-- 2. The ten sliced cakes: their 8" (cut into slices) and 6" (whole only) sizes -------------------
DROP TEMPORARY TABLE IF EXISTS `tmp_whole`;
CREATE TEMPORARY TABLE `tmp_whole` (
  `rec_id`  varchar(15) NOT NULL PRIMARY KEY,
  `pos`     int NOT NULL,
  `v8`      varchar(15) NOT NULL,     -- the 8" variant the slices are cut from
  `price8`  decimal(10,2) NOT NULL,   -- whole 8" price, a multiple of ₱40
  `v6`      varchar(15) NOT NULL      -- the 6" variant sold whole (price as at the kiosk)
);
INSERT INTO `tmp_whole` VALUES
  ('PRE-RED-VEL',  1, 'PRE-R82-VEL', 1200.00, 'PRE-R62-VEL'),
  ('PRE-TIR-CRE',  2, 'PRE-T82-CCC', 1440.00, 'PRE-T62-CCC'),   -- was ₱1,445
  ('PRE-CAR-CIN',  3, 'PRE-C82-CIN', 1200.00, 'PRE-C62-CIN'),
  ('PRE-CHC-RUM',  4, 'PRE-R82-RMC', 1440.00, 'PRE-R62-RMC'),   -- was ₱1,445
  ('PRE-UBE-MAC',  5, 'PRE-U82-MCP', 1240.00, 'PRE-U62-MCP'),   -- was ₱1,250
  ('PRE-DRU-MOI',  6, 'PRE-D82-MCH', 1440.00, 'PRE-D62-MCH'),   -- was ₱1,445
  ('CHI-BLU-CHE',  7, 'CHI-8IN-BLU', 1200.00, 'CHI-6IN-BLU'),
  ('CHI-ORO-CHE',  8, 'CHI-8IN-ORO', 1200.00, 'CHI-6IN-ORO'),
  ('CHI-UBE-CHE',  9, 'CHI-8IN-UBE', 1320.00, 'CHI-6IN-UBE'),   -- was ₱1,300
  ('CHI-MWC-CHE', 10, 'CHI-8IN-MWC', 1240.00, 'CHI-6IN-MWC');   -- was ₱1,250

-- The kiosk sells the same 8" cakes: same price.
UPDATE `m13.3-cakefamily_variant` v
JOIN `tmp_whole` w ON w.`v8` = v.`recvar-Id`
SET v.`cfv-Price` = w.`price8`;

-- 3. POS category and products --------------------------------------------------------------------
INSERT INTO `m10-product_category` (`reccat-Id`, `ptc-Category`)
SELECT 'CAT-SCK', 'Whole Cakes'
WHERE NOT EXISTS (SELECT 1 FROM `m10-product_category` WHERE `ptc-Category` = 'Whole Cakes');

-- Names and variants follow the recipes exactly, so dispatched cakes find their product.
INSERT INTO `m10.1-product_information` (`ptc-Id`, `pti-Photo`, `pti-Name`, `pti-Variant`, `pti-Price`)
SELECT c.`ptc-Id`, r.`rec-PhotoPath`, r.`rec-Name`, v.`recvar-Type`,
       IF(s.`size` = 8, w.`price8`, k.`cfv-Price`)
FROM `tmp_whole` w
JOIN (SELECT 8 AS `size` UNION ALL SELECT 6) s
JOIN `m22-recipe_master` r ON r.`rec-Id` = w.`rec_id`
JOIN `m222-recipe_variant3` v ON v.`recvar-Id` = IF(s.`size` = 8, w.`v8`, w.`v6`)
JOIN `m13.3-cakefamily_variant` k ON k.`recvar-Id` = v.`recvar-Id`
JOIN `m10-product_category` c ON c.`ptc-Category` = 'Whole Cakes'
WHERE NOT EXISTS (
  SELECT 1 FROM `m10.1-product_information` p
  WHERE p.`ptc-Id` = c.`ptc-Id` AND p.`pti-Name` = r.`rec-Name` AND p.`pti-Variant` <=> v.`recvar-Type`
)
ORDER BY w.`pos`, s.`size` DESC;

-- 4. Slices: cut from the 8" whole cake, 8 to a cake, priced at whole ÷ 8 -------------------------
UPDATE `m10.1-product_information` slice
JOIN `m10-product_category` sc ON sc.`ptc-Id` = slice.`ptc-Id` AND sc.`ptc-Category` = 'Sliced Cakes'
JOIN `m22-recipe_master` r ON r.`rec-Name` = slice.`pti-Name` AND r.`reccat-Id` = sc.`reccat-Id`
JOIN `tmp_whole` w ON w.`rec_id` = r.`rec-Id`
JOIN `m222-recipe_variant3` v8 ON v8.`recvar-Id` = w.`v8`
JOIN `m10-product_category` wc ON wc.`ptc-Category` = 'Whole Cakes'
JOIN `m10.1-product_information` whole
  ON whole.`ptc-Id` = wc.`ptc-Id` AND whole.`pti-Name` = r.`rec-Name` AND whole.`pti-Variant` = v8.`recvar-Type`
SET slice.`pti-CutFrom` = whole.`pti-Id`,
    slice.`pti-CutYield` = 8,
    slice.`pti-Price` = w.`price8` / 8
WHERE slice.`pti-Variant` = 'Slice';

DROP TEMPORARY TABLE IF EXISTS `tmp_whole`;

COMMIT;
