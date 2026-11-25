-- MK Net ISP V9.3.2 Store Products, Orders and Service Appointments Migration
-- Authoritative, additive, forward-only schema migration
-- Target: MariaDB 10.4+ / MySQL 8.0+ / SQLite 3

CREATE TABLE IF NOT EXISTS `products` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `category` VARCHAR(50) NOT NULL DEFAULT 'accessory',
    `description` TEXT NULL,
    `price_bdt` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `stock_quantity` INT NOT NULL DEFAULT 10,
    `image_url` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_products_category` (`category`),
    INDEX `idx_products_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `store_orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_number` VARCHAR(64) NOT NULL UNIQUE,
    `user_id` INT NOT NULL,
    `invoice_id` INT NULL,
    `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `delivery_address` TEXT NULL,
    `delivery_method` VARCHAR(50) NOT NULL DEFAULT 'home_delivery',
    `status` VARCHAR(50) NOT NULL DEFAULT 'pending_payment',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_store_orders_user` (`user_id`),
    INDEX `idx_store_orders_invoice` (`invoice_id`),
    INDEX `idx_store_orders_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `store_order_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `unit_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `total_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `assigned_serial` VARCHAR(100) NULL,
    INDEX `idx_store_items_order` (`order_id`),
    INDEX `idx_store_items_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `service_appointments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `appointment_number` VARCHAR(64) NOT NULL UNIQUE,
    `user_id` INT NOT NULL,
    `request_type` VARCHAR(64) NOT NULL,
    `preferred_date` DATE NOT NULL,
    `preferred_time_window` VARCHAR(32) NOT NULL DEFAULT 'morning',
    `service_address` TEXT NOT NULL,
    `contact_phone` VARCHAR(32) NOT NULL,
    `problem_description` TEXT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'submitted',
    `technician_name` VARCHAR(100) NULL,
    `scheduled_date` DATE NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_service_app_user` (`user_id`),
    INDEX `idx_service_app_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Initial Seed for Official Products (Idempotent INSERT IGNORE / ON DUPLICATE)
INSERT INTO `products` (`id`, `name`, `category`, `description`, `price_bdt`, `stock_quantity`, `is_active`, `created_at`) VALUES
(1, 'Archer AX12 Wi-Fi 6 Dual-Band Router', 'router', 'Gigabit ports, OFDMA technology, 1500 Mbps dual-band wireless speed for ultra-smooth 4K streaming and low latency gaming.', 3200.00, 25, 1, NOW()),
(2, 'XPON Optical Network Unit (ONU)', 'onu', 'High-speed fiber terminal, EPON/GPON compatible, ultra-durable heat dissipation chassis with gigabit Ethernet port.', 1350.00, 50, 1, NOW()),
(3, 'Dedicated Real Public Static IP', 'addon', 'Public static IPv4 for CC Camera remote viewing, self-hosted web servers, and port forwarding.', 500.00, 100, 1, NOW()),
(4, 'Cat6 High-Speed Shielded Patch Cable (20m)', 'accessory', 'High-grade 100% pure copper twisted pair with gold-plated RJ45 connectors for stable gigabit transmission.', 450.00, 40, 1, NOW()),
(5, 'Gaming Low-Latency FastPath Booster', 'addon', 'Optimized dynamic routing bypass directly into BDIX and GGC peering nodes for sub-5ms in-game latency.', 300.00, 200, 1, NOW())
ON DUPLICATE KEY UPDATE `price_bdt` = VALUES(`price_bdt`);
