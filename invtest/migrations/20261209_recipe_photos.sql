-- Recipe photos (2026-12-09): links each Inventory recipe to its sample photo in assets/img/recipes/.
-- Safe to run more than once. A recipe that already has a photo keeps it.
-- Run with:  mysql -uroot cl-inv_test < invtest/migrations/20261209_recipe_photos.sql
-- The photos are free-license sample photos; see assets/img/recipes/CREDITS.md. Recipes and
-- production show them; owners and admins can replace one on the recipe page (Change photo).

SET NAMES utf8mb4;

UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CHI-ALC-CHE.jpg' WHERE `rec-Id` = 'CHI-ALC-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CHI-BCC-CHE.jpg' WHERE `rec-Id` = 'CHI-BCC-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CHI-BLU-CHE.jpg' WHERE `rec-Id` = 'CHI-BLU-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CHI-MWC-CHE.jpg' WHERE `rec-Id` = 'CHI-MWC-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CHI-ORO-CHE.jpg' WHERE `rec-Id` = 'CHI-ORO-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CHI-SMO-CHE.jpg' WHERE `rec-Id` = 'CHI-SMO-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CHI-UBE-CHE.jpg' WHERE `rec-Id` = 'CHI-UBE-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CLA-BBL-CHE.jpg' WHERE `rec-Id` = 'CLA-BBL-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CLA-BST-CHE.jpg' WHERE `rec-Id` = 'CLA-BST-CHE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CLA-CHL-BLU.jpg' WHERE `rec-Id` = 'CLA-CHL-BLU' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CLA-CHL-MAN.jpg' WHERE `rec-Id` = 'CLA-CHL-MAN' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CLA-CHL-STR.jpg' WHERE `rec-Id` = 'CLA-CHL-STR' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CLA-MAN-CAR.jpg' WHERE `rec-Id` = 'CLA-MAN-CAR' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CLA-UBE-CAR.jpg' WHERE `rec-Id` = 'CLA-UBE-CAR' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CLA-YEM-CAR.jpg' WHERE `rec-Id` = 'CLA-YEM-CAR' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CON-CAK-POP.jpg' WHERE `rec-Id` = 'CON-CAK-POP' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CON-CAK-SCL.jpg' WHERE `rec-Id` = 'CON-CAK-SCL' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CON-CPP-TWR.jpg' WHERE `rec-Id` = 'CON-CPP-TWR' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CON-CSC-TWR.jpg' WHERE `rec-Id` = 'CON-CSC-TWR' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CON-THE-DRC.jpg' WHERE `rec-Id` = 'CON-THE-DRC' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUP-CAK-BOU.jpg' WHERE `rec-Id` = 'CUP-CAK-BOU' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUP-CAK-CUS.jpg' WHERE `rec-Id` = 'CUP-CAK-CUS' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-1TR-MIN.jpg' WHERE `rec-Id` = 'CUS-1TR-MIN' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-1TR-RD6.jpg' WHERE `rec-Id` = 'CUS-1TR-RD6' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-1TR-RD8.jpg' WHERE `rec-Id` = 'CUS-1TR-RD8' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-2TR-MIN.jpg' WHERE `rec-Id` = 'CUS-2TR-MIN' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-2TR-RD6.jpg' WHERE `rec-Id` = 'CUS-2TR-RD6' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-2TR-RND.jpg' WHERE `rec-Id` = 'CUS-2TR-RND' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-CHC-BNT.jpg' WHERE `rec-Id` = 'CUS-CHC-BNT' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-RDV-BNT.jpg' WHERE `rec-Id` = 'CUS-RDV-BNT' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-REC-CAK.jpg' WHERE `rec-Id` = 'CUS-REC-CAK' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/CUS-SQR-CAK.jpg' WHERE `rec-Id` = 'CUS-SQR-CAK' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/DON-MIN-TWR.jpg' WHERE `rec-Id` = 'DON-MIN-TWR' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/DON-PER-WFD.jpg' WHERE `rec-Id` = 'DON-PER-WFD' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/MAC-DCH-PST.jpg' WHERE `rec-Id` = 'MAC-DCH-PST' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/MAC-LEM-WCH.jpg' WHERE `rec-Id` = 'MAC-LEM-WCH' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/MAC-MAN-GCH.jpg' WHERE `rec-Id` = 'MAC-MAN-GCH' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/MAC-SLC-MOC.jpg' WHERE `rec-Id` = 'MAC-SLC-MOC' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/MAC-STR-CRE.jpg' WHERE `rec-Id` = 'MAC-STR-CRE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/MAC-UBE-GCH.jpg' WHERE `rec-Id` = 'MAC-UBE-GCH' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/MAC-WCH-PST.jpg' WHERE `rec-Id` = 'MAC-WCH-PST' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/PRE-CAR-CIN.jpg' WHERE `rec-Id` = 'PRE-CAR-CIN' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/PRE-CHC-RUM.jpg' WHERE `rec-Id` = 'PRE-CHC-RUM' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/PRE-DRU-MOI.jpg' WHERE `rec-Id` = 'PRE-DRU-MOI' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/PRE-RED-VEL.jpg' WHERE `rec-Id` = 'PRE-RED-VEL' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/PRE-TIR-CRE.jpg' WHERE `rec-Id` = 'PRE-TIR-CRE' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/PRE-UBE-MAC.jpg' WHERE `rec-Id` = 'PRE-UBE-MAC' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/VIE-DBL-ALM.jpg' WHERE `rec-Id` = 'VIE-DBL-ALM' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/VIE-DBL-PPC.jpg' WHERE `rec-Id` = 'VIE-DBL-PPC' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/VIE-HAC-CRO.jpg' WHERE `rec-Id` = 'VIE-HAC-CRO' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/VIE-LEC-DAN.jpg' WHERE `rec-Id` = 'VIE-LEC-DAN' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/VIE-PBU-CRO.jpg' WHERE `rec-Id` = 'VIE-PBU-CRO' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/VIE-PPC-CRO.jpg' WHERE `rec-Id` = 'VIE-PPC-CRO' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
UPDATE `m22-recipe_master` SET `rec-PhotoPath` = 'assets/img/recipes/VIE-STR-CRO.jpg' WHERE `rec-Id` = 'VIE-STR-CRO' AND (`rec-PhotoPath` IS NULL OR `rec-PhotoPath` = '');
