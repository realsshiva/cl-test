-- Kiosk Cake Builder (2026-12-09): the full design of a "Design Your Own" cake.
-- Safe to run more than once. Only adds a column; nothing is dropped or changed.
-- Run with:  mysql -uroot cl-inv_test < kiosktest/migrations/20261209_kiosk_cake_builder.sql
--
-- m13.7 keeps its readable columns (cca-Color, cca-side, cca-Toppings, cca-Message). cca-Design
-- holds everything the visual builder lets the customer choose, as JSON checked by
-- kioskCustomReadPost() in kiosktest/custom/coptions.php: the exact colors, color style, side design
-- per tier, top border, lettering, where each topping and the message sit, the photo on top,
-- allergens to avoid, the pickup date and notes for the bakers. NULL = a cake saved before the
-- builder (it is drawn and listed from the readable columns alone).

SET NAMES utf8mb4;

ALTER TABLE `m13.7-custom_cake_addition`
    ADD COLUMN IF NOT EXISTS `cca-Design` text DEFAULT NULL;
