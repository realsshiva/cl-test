-- Kiosk round cakes (2026-12-09): one "Round Cake" card per tier count on the kiosk.
-- Safe to run more than once. Nothing is dropped; recipe names in Inventory are not changed.
-- Run with:  mysql -uroot cl-inv_test < kiosktest/migrations/20261209_kiosk_round_cakes.sql
--
-- Inventory keeps one recipe per base (6d and 8d). On the kiosk, a base cake (m13.5) may now be
-- shown inside another one: ccf-ShownIn names the base cake whose card it joins. Its sizes are
-- then offered on that card, and Custom Cake Setup lists them together.
--   1-Tier Base 8d Round Cake  -> shown in 1-Tier Base 6d Round Cake  ("1-Tier Base Round Cake")
--   2-Tier Base 6d Round Cake  -> shown in 2-Tier Base 8d Round Cake  ("2-Tier Base Round Cake")
--
-- Also adds the 2-Tier Base 6d Round Cake recipe to Inventory (Custom Cake category) with six
-- sizes, each in Buttercream and All Fondant. Like the other custom sizes they have no ingredients.
-- Prices follow the other custom cakes: the buttercream price of each tier added together, All
-- Fondant 40% more, rounded to 10. They are set only where no price is set yet.

SET NAMES utf8mb4;

ALTER TABLE `m13.5-custom_cake_family`
    ADD COLUMN IF NOT EXISTS `ccf-ShownIn` int(11) DEFAULT NULL AFTER `rec-Id`;
ALTER TABLE `m13.5-custom_cake_family`
    ADD CONSTRAINT `fk_ccf_shownin` FOREIGN KEY IF NOT EXISTS (`ccf-ShownIn`)
        REFERENCES `m13.5-custom_cake_family` (`ccf-Id`) ON DELETE SET NULL;

-- The 2-tier 6d recipe and its sizes (Inventory).
INSERT INTO `m22-recipe_master` (`rec-Id`, `reccat-Id`, `rec-Name`, `rec-PhotoPath`)
SELECT 'CUS-2TR-RD6', 'CAT-CCK', '2-Tier Base 6d Round Cake', NULL
WHERE NOT EXISTS (SELECT 1 FROM `m22-recipe_master` WHERE `rec-Id` = 'CUS-2TR-RD6');

INSERT INTO `m222-recipe_variant3` (`recvar-Id`, `rec-Id`, `recvar-Type`, `recvar-SvgPerBatch`, `recvar-RecCost`)
SELECT n.`id`, 'CUS-2TR-RD6', n.`type`, 1, NULL
FROM (
    SELECT 'R26-433-BTR' AS `id`, '4x3/6x3 Buttercream' AS `type` UNION ALL
    SELECT 'R26-433-ALL', '4x3/6x3 All Fondant' UNION ALL
    SELECT 'R26-434-BTR', '4x3/6x4 Buttercream' UNION ALL
    SELECT 'R26-434-ALL', '4x3/6x4 All Fondant' UNION ALL
    SELECT 'R26-444-BTR', '4x4/6x4 Buttercream' UNION ALL
    SELECT 'R26-444-ALL', '4x4/6x4 All Fondant' UNION ALL
    SELECT 'R26-445-BTR', '4x4/6x5 Buttercream' UNION ALL
    SELECT 'R26-445-ALL', '4x4/6x5 All Fondant' UNION ALL
    SELECT 'R26-455-BTR', '4x5/6x5 Buttercream' UNION ALL
    SELECT 'R26-455-ALL', '4x5/6x5 All Fondant' UNION ALL
    SELECT 'R26-456-BTR', '4x5/6x6 Buttercream' UNION ALL
    SELECT 'R26-456-ALL', '4x5/6x6 All Fondant'
) n
WHERE NOT EXISTS (SELECT 1 FROM `m222-recipe_variant3` v WHERE v.`recvar-Id` = n.`id`);

-- The kiosk base cake and sizes for it (same statements as Custom Cake Setup's sync).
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

-- Prices of the new sizes (only where none is set).
UPDATE `m13.6-custom_cake_variant` c
JOIN (
    SELECT 'R26-433-BTR' AS `id`, 1200.00 AS `price` UNION ALL
    SELECT 'R26-433-ALL', 1680.00 UNION ALL
    SELECT 'R26-434-BTR', 1400.00 UNION ALL
    SELECT 'R26-434-ALL', 1960.00 UNION ALL
    SELECT 'R26-444-BTR', 1500.00 UNION ALL
    SELECT 'R26-444-ALL', 2100.00 UNION ALL
    SELECT 'R26-445-BTR', 1700.00 UNION ALL
    SELECT 'R26-445-ALL', 2380.00 UNION ALL
    SELECT 'R26-455-BTR', 1800.00 UNION ALL
    SELECT 'R26-455-ALL', 2520.00 UNION ALL
    SELECT 'R26-456-BTR', 2000.00 UNION ALL
    SELECT 'R26-456-ALL', 2800.00
) p ON p.`id` = c.`recvar-Id`
SET c.`ccv-Price` = p.`price`
WHERE c.`ccv-Price` IS NULL;

-- One card per tier count: the 8d 1-tier joins the 6d card, the 6d 2-tier joins the 8d card.
UPDATE `m13.5-custom_cake_family` f
JOIN `m13.5-custom_cake_family` shown ON shown.`rec-Id` = 'CUS-1TR-RD6'
SET f.`ccf-ShownIn` = shown.`ccf-Id`
WHERE f.`rec-Id` = 'CUS-1TR-RD8' AND f.`ccf-ShownIn` IS NULL;

UPDATE `m13.5-custom_cake_family` f
JOIN `m13.5-custom_cake_family` shown ON shown.`rec-Id` = 'CUS-2TR-RND'
SET f.`ccf-ShownIn` = shown.`ccf-Id`
WHERE f.`rec-Id` = 'CUS-2TR-RD6' AND f.`ccf-ShownIn` IS NULL;

-- The cards' names, unless the owner has renamed them already.
UPDATE `m13.5-custom_cake_family` SET `ccf-Name` = '1-Tier Base Round Cake'
WHERE `rec-Id` = 'CUS-1TR-RD6' AND `ccf-Name` = '1-Tier Base 6d Round Cake';
UPDATE `m13.5-custom_cake_family` SET `ccf-Name` = '2-Tier Base Round Cake'
WHERE `rec-Id` = 'CUS-2TR-RND' AND `ccf-Name` = '2-Tier Base 8d Round Cake';
