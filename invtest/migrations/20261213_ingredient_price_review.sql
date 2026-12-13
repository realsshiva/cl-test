-- Ingredient price review (2026-12-13): four SAMPLE ingredient prices brought in line with typical
-- Philippine bakery-supply prices. Every batch of the ingredient is scaled by the same factor, so the
-- price changes between deliveries are kept and the average price per unit becomes the new price.
-- Safe to run more than once (an ingredient already at its price is left alone).
-- Run with:  mysql -uroot cl-inv_test < invtest/migrations/20261213_ingredient_price_review.sql
-- then:      php invtest/migrations/refresh_recipe_costs.php --as-of=2026-12-09
--
--   Dark Chocolate    ₱526/kg -> ₱1,050/kg  (couverture, not compound chocolate)
--   White Chocolate   ₱447/kg -> ₱1,100/kg  (couverture)
--   Vanilla Extract   ₱0.68/mL -> ₱0.22/mL  (imitation vanilla, as most local bakeries use;
--                                            the batches are renamed "Vanilla Flavor (imitation)")
--   Powdered Milk     ₱311/kg -> ₱420/kg    (full cream)
-- ing-Price is the total paid for the batch (ing-OriginalQty), so the new price per unit is
-- multiplied back by each batch's quantity.

SET NAMES utf8mb4;
START TRANSACTION;

UPDATE `m111-ingredient_item` i
JOIN (
    SELECT `ingmaster-Id`, `ing-UnitType`, AVG(`ing-Price` / `ing-OriginalQty`) AS `avg-unit`,
           CASE `ingmaster-Id`
               WHEN 'MAS-TOP-DCH' THEN 1050
               WHEN 'MAS-TOP-CHC' THEN 1100
               WHEN 'MAS-LIQ-VAN' THEN 0.22
               WHEN 'MAS-DAI-PM'  THEN 420
           END AS `target-unit`
    FROM `m111-ingredient_item`
    WHERE `ingmaster-Id` IN ('MAS-TOP-DCH', 'MAS-TOP-CHC', 'MAS-LIQ-VAN', 'MAS-DAI-PM')
      AND `ing-OriginalQty` > 0
    GROUP BY `ingmaster-Id`, `ing-UnitType`
) t ON t.`ingmaster-Id` = i.`ingmaster-Id` AND t.`ing-UnitType` = i.`ing-UnitType`
SET i.`ing-Price` = ROUND(i.`ing-Price` * t.`target-unit` / t.`avg-unit`, 2)
WHERE ABS(t.`avg-unit` - t.`target-unit`) / t.`target-unit` > 0.02
  AND t.`ing-UnitType` IN ('kg', 'mL');

UPDATE `m111-ingredient_item` SET `ing-Brand` = 'Vanilla Flavor (imitation)'
WHERE `ingmaster-Id` = 'MAS-LIQ-VAN' AND `ing-Brand` = 'Vanilla Extract';

COMMIT;
