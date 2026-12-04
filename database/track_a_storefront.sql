-- =====================================================================
-- Track A (Pair 2) — small addition to the master schema (database/schema.sql)
-- Run AFTER schema.sql. Safe to run more than once.
--
-- COOKIE.category: the prototype instructions require Public Users to
-- "browse by category"; the menu shows one filter chip per category.
-- (Pair 1: please copy this column into schema.sql when you next update it.)
-- =====================================================================
USE `byte_me_cookies`;
SET NAMES utf8mb4;

ALTER TABLE `COOKIE`
  ADD COLUMN IF NOT EXISTS `category` VARCHAR(40) NOT NULL DEFAULT 'Classic' AFTER `flavour_name`;

-- Categories for the current cookies (matched by name, so nothing else is touched).
UPDATE `COOKIE` SET `category` = 'Chocolate'    WHERE `flavour_name` IN ('Classic Choc Chip', 'Double Fudge Brownie', 'Classic Sea Salt Choc Chip', 'Double Dark Espresso');
UPDATE `COOKIE` SET `category` = 'Specialty'    WHERE `flavour_name` IN ('Matcha White Choc', 'Matcha White Chocolate', 'Red Velvet Cream Cheese', 'Biscoff Lotus Crunch');
UPDATE `COOKIE` SET `category` = 'Nutty'        WHERE `flavour_name` = 'Brown Butter Walnut';
UPDATE `COOKIE` SET `category` = 'Local Fusion' WHERE `flavour_name` = 'Pandan Gula Melaka';
