-- Byte Me Cookies (TMF3973) - Master Database Schema
-- Matches SRS ER Diagram (USER, COOKIE, ORDER, ORDER_ITEM, BANNER)

DROP DATABASE IF EXISTS `byte_me_cookies`;
CREATE DATABASE `byte_me_cookies` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `byte_me_cookies`;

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
) ENGINE=InnoDB;

-- 2. COOKIE TABLE
CREATE TABLE `COOKIE` (
    `cookie_id` INT AUTO_INCREMENT PRIMARY KEY,
    `flavour_name` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `ingredients` TEXT,
    `unit_price` DECIMAL(10, 2) NOT NULL,
    `image_path` VARCHAR(255) DEFAULT 'assets/images/three-cookies.png',
    `stock_qty` INT NOT NULL DEFAULT 0,
    `status` ENUM('Available', 'Sold Out', 'Hidden') NOT NULL DEFAULT 'Available'
) ENGINE=InnoDB;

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
) ENGINE=InnoDB;

-- 4. ORDER_ITEM TABLE
CREATE TABLE `ORDER_ITEM` (
    `item_id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `cookie_id` INT NOT NULL,
    `quantity` INT NOT NULL,
    `unit_price` DECIMAL(10, 2) NOT NULL,
    CONSTRAINT `fk_item_order` FOREIGN KEY (`order_id`) REFERENCES `ORDER`(`order_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_item_cookie` FOREIGN KEY (`cookie_id`) REFERENCES `COOKIE`(`cookie_id`) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 5. BANNER TABLE
CREATE TABLE `BANNER` (
    `banner_id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(120) NOT NULL,
    `subtitle` VARCHAR(255) DEFAULT '',
    `image_path` VARCHAR(255) DEFAULT 'assets/images/three-cookies.png',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `display_order` INT NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ==========================================
-- SEED DATA FOR TESTING
-- Password for both test accounts: Admin@123 (8 chars, 1 upper, 1 digit, 1 special)
-- ==========================================
INSERT INTO `USER` (`username`, `email`, `password_hash`, `full_name`, `phone`, `campus`, `role`) VALUES
('admin_bmc', 'admin@bytemecookies.my', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Byte Me Baker Admin', '012-3456789', 'FCSIT UNIMAS', 'admin'),
('rahim_test', 'rahim@student.unimas.my', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Abdul Rahim', '011-22334455', 'Kolej Rafflesia, UNIMAS', 'member');

INSERT INTO `COOKIE` (`flavour_name`, `description`, `ingredients`, `unit_price`, `image_path`, `stock_qty`, `status`) VALUES
('Classic Choc Chip', 'Crispy golden edges with a soft, gooey dark chocolate center.', 'Wheat flour, unsalted butter, brown sugar, dark chocolate chips, egg, vanilla extract', 6.50, 'assets/images/three-cookies.png', 30, 'Available'),
('Double Fudge Brownie', 'Rich cocoa dough loaded with Belgian milk and dark chocolate chunks.', 'Cocoa powder, dark chocolate, butter, caster sugar, egg, sea salt', 7.50, 'assets/images/three-cookies.png', 25, 'Available'),
('Matcha White Choc', 'Earthy Uji matcha cookie studded with creamy white chocolate chips.', 'Uji matcha powder, white chocolate, unsalted butter, wheat flour, egg', 8.00, 'assets/images/three-cookies.png', 20, 'Available'),
('Biscoff Lotus Crunch', 'Caramelized biscuit cookie topped with warm Biscoff spread drizzle.', 'Lotus Biscoff spread, crushed Biscoff biscuits, butter, brown sugar, flour', 8.50, 'assets/images/three-cookies.png', 18, 'Available'),
('Red Velvet Cream Cheese', 'Velvety crimson cookie with a tangy cream cheese swirl.', 'Cocoa powder, cream cheese, butter, buttermilk, white chocolate chips', 8.00, 'assets/images/three-cookies.png', 15, 'Available');

INSERT INTO `BANNER` (`title`, `subtitle`, `image_path`, `is_active`, `display_order`) VALUES
('Fresh Batch Fridays at UNIMAS!', 'Order before 2:00 PM for warm evening pickup at FCSIT.', 'assets/images/three-cookies.png', 1, 1),
('Exam Week Fuel Bundle', 'Buy any 4 cookies and get free campus delivery to your Kolej!', 'assets/images/three-cookies.png', 1, 2);