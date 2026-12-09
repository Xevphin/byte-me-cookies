-- Byte Me Cookies (TMF3973) - Host-Ready Database Schema
-- Import directly into your pre-created hosting database (InfinityFree / ByetHost / TinkerHost / Hostinger).
-- Matches SRS ER Diagram (USER, COOKIE, ORDER, ORDER_ITEM, BANNER)

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `ORDER_ITEM`;
DROP TABLE IF EXISTS `ORDER`;
DROP TABLE IF EXISTS `BANNER`;
DROP TABLE IF EXISTS `COOKIE`;
DROP TABLE IF EXISTS `USER`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. USER TABLE
CREATE TABLE `USER` (
    `user_id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(25) DEFAULT '',
    `campus` VARCHAR(100) DEFAULT '',
    `role` ENUM('member', 'admin') NOT NULL DEFAULT 'member',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. COOKIE TABLE
CREATE TABLE `COOKIE` (
    `cookie_id` INT AUTO_INCREMENT PRIMARY KEY,
    `flavour_name` VARCHAR(100) NOT NULL,
    `category` VARCHAR(40) NOT NULL DEFAULT 'Classic',
    `description` TEXT,
    `ingredients` TEXT,
    `unit_price` DECIMAL(10, 2) NOT NULL,
    `image_path` VARCHAR(255) DEFAULT 'assets/images/three-cookies.png',
    `stock_qty` INT NOT NULL DEFAULT 0,
    `status` ENUM('Available', 'Sold Out', 'Hidden') NOT NULL DEFAULT 'Available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. ORDER TABLE
CREATE TABLE `ORDER` (
    `order_id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `delivery_method` ENUM('Pickup', 'Delivery') NOT NULL DEFAULT 'Pickup',
    `delivery_location` TEXT,
    `runner_note` VARCHAR(255) DEFAULT '',
    `contact_phone` VARCHAR(25) NOT NULL,
    `subtotal` DECIMAL(10, 2) NOT NULL,
    `delivery_fee` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(10, 2) NOT NULL,
    `payment_method` VARCHAR(50) NOT NULL DEFAULT 'DuitNow QR',
    `payment_ref` VARCHAR(100) DEFAULT '',
    `receipt_path` VARCHAR(255) DEFAULT NULL,
    `payment_status` ENUM('Pending Verification', 'Verified', 'Rejected') NOT NULL DEFAULT 'Pending Verification',
    `order_status` ENUM('Pending', 'Confirmed', 'Baking', 'Out for Delivery', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending',
    `baking_session` VARCHAR(100) DEFAULT 'Next Available Batch',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_order_user` FOREIGN KEY (`user_id`) REFERENCES `USER`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. ORDER_ITEM TABLE
CREATE TABLE `ORDER_ITEM` (
    `item_id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `cookie_id` INT NOT NULL,
    `quantity` INT NOT NULL,
    `unit_price` DECIMAL(10, 2) NOT NULL,
    CONSTRAINT `fk_item_order` FOREIGN KEY (`order_id`) REFERENCES `ORDER`(`order_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_item_cookie` FOREIGN KEY (`cookie_id`) REFERENCES `COOKIE`(`cookie_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. BANNER TABLE
CREATE TABLE `BANNER` (
    `banner_id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(120) NOT NULL,
    `subtitle` VARCHAR(255) DEFAULT '',
    `image_path` VARCHAR(255) DEFAULT 'assets/images/three-cookies.png',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `display_order` INT NOT NULL DEFAULT 1,
    `start_date` DATE DEFAULT NULL,
    `end_date` DATE DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- SEED DATA FOR TESTING
-- Password for both test accounts: password
-- ==========================================
INSERT INTO `USER` (`username`, `email`, `password_hash`, `full_name`, `phone`, `campus`, `role`) VALUES
('admin_bmc', 'admin@bytemecookies.my', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Byte Me Baker Admin', '012-3456789', 'Faculty of Computer Science and Information Technology', 'admin'),
('rahim_test', 'rahim@student.unimas.my', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Abdul Rahim', '011-22334455', 'Kolej Dahlia', 'member');

INSERT INTO `COOKIE` (`flavour_name`, `category`, `description`, `ingredients`, `unit_price`, `image_path`, `stock_qty`, `status`) VALUES
('Classic Sea Salt Choc Chip', 'Chocolate', 'Crispy golden edges with a soft, gooey dark chocolate center and flaky sea salt. Contains: gluten, dairy, egg.', 'Wheat flour, unsalted butter, brown sugar, dark chocolate chunks, egg, sea salt', 6.50, 'assets/images/cookies/classic-sea-salt-choc-chip.webp', 30, 'Available'),
('Double Dark Espresso', 'Chocolate', 'Rich dark cocoa dough infused with espresso and loaded with melted dark chocolate chunks. Contains: gluten, dairy, egg.', 'Dark cocoa powder, espresso, dark chocolate, butter, brown sugar, egg, sea salt', 7.50, 'assets/images/cookies/double-dark-espresso.webp', 25, 'Available'),
('Matcha White Chocolate', 'Specialty', 'Earthy Uji matcha cookie studded with creamy white chocolate chunks. Contains: gluten, dairy, egg.', 'Uji matcha powder, white chocolate, unsalted butter, wheat flour, egg', 8.00, 'assets/images/cookies/matcha-white-chocolate.webp', 20, 'Available'),
('Red Velvet Cream Cheese', 'Specialty', 'Velvety crimson cookie with a tangy cream cheese swirl and white chocolate chunks. Contains: gluten, dairy, egg.', 'Cocoa powder, cream cheese, butter, buttermilk, white chocolate chips', 8.00, 'assets/images/cookies/red-velvet-cream-cheese.webp', 15, 'Available'),
('Brown Butter Walnut', 'Nutty', 'Toasted brown butter dough packed with roasted walnuts and caramelized pecan notes. Contains: gluten, dairy, egg, tree nuts.', 'Browned butter, roasted walnuts, brown sugar, wheat flour, egg, vanilla extract', 8.50, 'assets/images/cookies/brown-butter-walnut.webp', 18, 'Available'),
('Pandan Gula Melaka', 'Local Fusion', 'Fragrant pandan cookie topped with gula melaka chunks and toasted coconut flakes. Contains: gluten, dairy, egg.', 'Pandan extract, gula melaka, toasted coconut, unsalted butter, wheat flour, egg', 8.00, 'assets/images/cookies/pandan-gula-melaka.webp', 22, 'Available');

INSERT INTO `BANNER` (`title`, `subtitle`, `image_path`, `is_active`, `display_order`, `start_date`, `end_date`) VALUES
('Fresh Batch Fridays at UNIMAS!', 'Order before 2:00 PM for warm evening pickup at FCSIT.', 'assets/images/three-cookies.png', 1, 1, '2026-11-20', '2026-12-31'),
('Exam Week Fuel Bundle', 'Buy any 4 cookies and get free campus delivery to your Kolej!', 'assets/images/cookies/pandan-gula-melaka.webp', 1, 2, '2026-11-01', '2026-12-31');
