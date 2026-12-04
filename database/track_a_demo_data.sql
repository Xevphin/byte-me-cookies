-- =====================================================================
-- Track A (Pair 2) — OPTIONAL demo data for the prototype demo.
-- Run AFTER schema.sql and track_a_storefront.sql.
--
-- 1) Turns the test cookies from schema.sql into the SIX flavours in our
--    Business Plan, SRS and Figma (all RM5.00) with their real photos.
--    Rows are matched by their old names, so this only changes the seed rows.
--    *** Agree with Pair 1 / the team before running this on the shared DB. ***
-- 2) Points the banners at cookie photos.
-- 3) Fixes the test-account password to Admin@123 (see below).
-- 4) Adds sample orders for rahim_test (password Admin@123) so My Orders
--    and the Best-sellers ranking have something to show.
-- =====================================================================
USE `byte_me_cookies`;
SET NAMES utf8mb4;

-- 1) Six flavours, RM5.00 each ------------------------------------------
UPDATE `COOKIE` SET flavour_name = 'Classic Sea Salt Choc Chip', category = 'Chocolate', unit_price = 5.00,
  description = 'Our signature cookie: chewy centre, crisp edges and semi-sweet chocolate chips, finished with flaky sea salt for a sweet-salty bite. Contains: gluten, egg, dairy.',
  ingredients = 'Wheat flour, Butter, Brown sugar, Egg, Semi-sweet chocolate, Sea salt flakes',
  image_path = 'assets/images/cookies/classic-sea-salt-choc-chip.webp', stock_qty = 60, status = 'Available'
WHERE flavour_name = 'Classic Choc Chip';

UPDATE `COOKIE` SET flavour_name = 'Double Dark Espresso', category = 'Chocolate', unit_price = 5.00,
  description = 'Rich dark cocoa dough with espresso and melty dark chocolate chunks, made for late-night study sessions. Contains: gluten, egg, dairy.',
  ingredients = 'Wheat flour, Dark cocoa, Espresso, Butter, Dark chocolate, Egg',
  image_path = 'assets/images/cookies/double-dark-espresso.webp', stock_qty = 40, status = 'Available'
WHERE flavour_name = 'Double Fudge Brownie';

UPDATE `COOKIE` SET flavour_name = 'Matcha White Chocolate', category = 'Specialty', unit_price = 5.00,
  description = 'Earthy Japanese matcha balanced with sweet white chocolate chunks. Contains: gluten, egg, dairy.',
  ingredients = 'Wheat flour, Matcha powder, White chocolate, Butter, Sugar, Egg',
  image_path = 'assets/images/cookies/matcha-white-chocolate.webp', stock_qty = 0, status = 'Sold Out'
WHERE flavour_name = 'Matcha White Choc';

UPDATE `COOKIE` SET flavour_name = 'Brown Butter Walnut', category = 'Nutty', unit_price = 5.00,
  description = 'Nutty brown butter dough loaded with toasted walnuts and a pecan on top. Contains: gluten, egg, dairy, tree nuts.',
  ingredients = 'Wheat flour, Brown butter, Walnuts, Pecan, Brown sugar, Egg',
  image_path = 'assets/images/cookies/brown-butter-walnut.webp', stock_qty = 35, status = 'Available'
WHERE flavour_name = 'Biscoff Lotus Crunch';

UPDATE `COOKIE` SET category = 'Specialty', unit_price = 5.00,
  description = 'Soft red velvet cookie with a creamy cheese centre and white chocolate pieces. Contains: gluten, egg, dairy.',
  ingredients = 'Wheat flour, Cocoa, Cream cheese, White chocolate, Butter, Egg',
  image_path = 'assets/images/cookies/red-velvet-cream-cheese.webp', stock_qty = 50, status = 'Available'
WHERE flavour_name = 'Red Velvet Cream Cheese';

INSERT INTO `COOKIE` (flavour_name, category, description, ingredients, unit_price, image_path, stock_qty, status)
SELECT 'Pandan Gula Melaka', 'Local Fusion',
  'A local favourite: fragrant pandan dough with chunks of gula Melaka and toasted coconut. Contains: gluten, egg, dairy.',
  'Wheat flour, Pandan, Gula Melaka, Desiccated coconut, Butter, Egg', 5.00,
  'assets/images/cookies/pandan-gula-melaka.webp', 45, 'Available'
WHERE NOT EXISTS (SELECT 1 FROM `COOKIE` WHERE flavour_name = 'Pandan Gula Melaka');

-- 2) Banner pictures ------------------------------------------------------
UPDATE `BANNER` SET image_path = 'assets/images/cookies/classic-sea-salt-choc-chip.webp' WHERE display_order = 1 AND image_path = 'assets/images/three-cookies.png';
UPDATE `BANNER` SET image_path = 'assets/images/cookies/double-dark-espresso.webp'       WHERE display_order = 2 AND image_path = 'assets/images/three-cookies.png';

-- 3) Test-account password -----------------------------------------------
-- schema.sql says both test accounts use Admin@123, but its hash is actually for "password".
-- This sets them to Admin@123 as intended (only if they still have that old hash).
UPDATE `USER` SET password_hash = '$2y$10$7uKIGx7pCP2i.aaFyxbZn.me9/HjIv9tWmUWAzuY6HnGtBiaCQBle'
WHERE username IN ('admin_bmc', 'rahim_test')
  AND password_hash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

-- 4) Sample orders for rahim_test ----------------------------------------
SET @m := (SELECT user_id FROM `USER` WHERE username = 'rahim_test');
SET @hasOrders := (SELECT COUNT(*) FROM `ORDER` WHERE user_id = @m);

INSERT INTO `ORDER` (user_id, delivery_method, delivery_location, contact_phone, subtotal, delivery_fee, total_amount,
                     payment_method, payment_ref, payment_status, order_status, baking_session, created_at)
SELECT * FROM (
  SELECT @m AS u, 'Delivery' AS dm, 'Kolej Rafflesia, UNIMAS' AS dl, '011-22334455' AS cp, 15.00 AS st, 3.00 AS df, 18.00 AS ta,
         'DuitNow QR' AS pm, '2026120412345678' AS pr, 'Verified' AS ps, 'Baking' AS os, 'Next Available Batch' AS bs, NOW() - INTERVAL 2 HOUR AS ca
  UNION ALL SELECT @m, 'Pickup', 'Campus Carting stall', '011-22334455', 20.00, 0.00, 20.00, 'Cash', '', 'Verified', 'Completed', '2026-11-14', '2026-11-12 10:15:00'
  UNION ALL SELECT @m, 'Delivery', 'Kolej Rafflesia, UNIMAS', '011-22334455', 15.00, 3.00, 18.00, 'DuitNow QR', '2026110798765432', 'Verified', 'Completed', '2026-11-07', '2026-11-05 21:40:00'
  UNION ALL SELECT @m, 'Delivery', 'FCSIT, UNIMAS', '011-22334455', 30.00, 0.00, 30.00, 'DuitNow QR', '2026103155501234', 'Verified', 'Completed', '2026-10-31', '2026-10-29 13:05:00'
) AS seed
WHERE @m IS NOT NULL AND @hasOrders = 0;

INSERT INTO `ORDER_ITEM` (order_id, cookie_id, quantity, unit_price)
SELECT o.order_id, c.cookie_id, x.qty, 5.00
FROM (
  SELECT 'Kolej Rafflesia, UNIMAS' AS loc, 18.00 AS tot, 'Baking' AS os, 'Classic Sea Salt Choc Chip' AS flavour, 2 AS qty
  UNION ALL SELECT 'Kolej Rafflesia, UNIMAS', 18.00, 'Baking', 'Red Velvet Cream Cheese', 1
  UNION ALL SELECT 'Campus Carting stall', 20.00, 'Completed', 'Pandan Gula Melaka', 4
  UNION ALL SELECT 'Kolej Rafflesia, UNIMAS', 18.00, 'Completed', 'Double Dark Espresso', 2
  UNION ALL SELECT 'Kolej Rafflesia, UNIMAS', 18.00, 'Completed', 'Brown Butter Walnut', 1
  UNION ALL SELECT 'FCSIT, UNIMAS', 30.00, 'Completed', 'Classic Sea Salt Choc Chip', 6
) AS x
JOIN `ORDER`  o ON o.user_id = @m AND o.delivery_location = x.loc AND o.total_amount = x.tot AND o.order_status = x.os
JOIN `COOKIE` c ON c.flavour_name = x.flavour
WHERE @hasOrders = 0;
