-- MK Net ISP: Additive Schema Migration for Customer Lifecycle, Campaigns, Equipment, and Referral Rewards
-- Version: 2026_11_17_customer_lifecycle_campaigns_and_rewards
-- Non-destructive: Adds new tables and missing columns with fallback checks.

-- 1. Extend users table with customer lifecycle and identity fields
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `customer_id` VARCHAR(32) NULL UNIQUE;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `service_status` VARCHAR(25) NOT NULL DEFAULT 'pending_activation';
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `installation_address` TEXT NULL;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `service_area` VARCHAR(100) NULL;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `referral_code` VARCHAR(50) NULL UNIQUE;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `referred_by_user_id` INT NULL;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `password_hash` VARCHAR(255) NULL;

-- 2. Extend referrals table to match code and reward tiers
ALTER TABLE `referrals` ADD COLUMN IF NOT EXISTS `referred_user_id` INT NULL;
ALTER TABLE `referrals` ADD COLUMN IF NOT EXISTS `code` VARCHAR(50) NULL;
ALTER TABLE `referrals` ADD COLUMN IF NOT EXISTS `reward_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00;
ALTER TABLE `referrals` ADD COLUMN IF NOT EXISTS `reward_tier` VARCHAR(50) NULL;
ALTER TABLE `referrals` ADD COLUMN IF NOT EXISTS `qualified_at` DATETIME NULL;
ALTER TABLE `referrals` ADD COLUMN IF NOT EXISTS `completed_at` DATETIME NULL;

-- 3. Create service_orders table
CREATE TABLE IF NOT EXISTS `service_orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_number` VARCHAR(32) NOT NULL UNIQUE,
    `user_id` INT NOT NULL,
    `package_id` INT NOT NULL,
    `status` ENUM('draft', 'submitted', 'pending_payment', 'paid', 'fulfilled', 'cancelled') NOT NULL DEFAULT 'submitted',
    `installation_address` TEXT NOT NULL,
    `service_area` VARCHAR(100) NULL,
    `welcome_benefits_applied` TINYINT(1) NOT NULL DEFAULT 1,
    `free_installation` TINYINT(1) NOT NULL DEFAULT 1,
    `free_equipment` TINYINT(1) NOT NULL DEFAULT 1,
    `free_package_change` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Create installation_jobs table
CREATE TABLE IF NOT EXISTS `installation_jobs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `service_order_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `technician_name` VARCHAR(100) NULL,
    `scheduled_at` DATETIME NULL,
    `completed_at` DATETIME NULL,
    `status` ENUM('not_scheduled', 'scheduled', 'in_progress', 'installed', 'failed', 'cancelled') NOT NULL DEFAULT 'not_scheduled',
    `onu_serial` VARCHAR(64) NULL,
    `router_serial` VARCHAR(64) NULL,
    `notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_service_order_id` (`service_order_id`),
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Create equipment_inventory table
CREATE TABLE IF NOT EXISTS `equipment_inventory` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `equipment_type` ENUM('onu', 'router') NOT NULL,
    `brand_model` VARCHAR(100) NOT NULL,
    `serial_number` VARCHAR(64) NOT NULL UNIQUE,
    `mac_address` VARCHAR(32) NULL UNIQUE,
    `status` ENUM('in_stock', 'assigned', 'installed', 'damaged', 'returned') NOT NULL DEFAULT 'in_stock',
    `assigned_user_id` INT NULL,
    `assigned_job_id` INT NULL,
    `assigned_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_serial` (`serial_number`),
    INDEX `idx_status` (`status`),
    INDEX `idx_assigned_user` (`assigned_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Create campaign_redemptions table
CREATE TABLE IF NOT EXISTS `campaign_redemptions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `campaign_code` VARCHAR(50) NOT NULL,
    `user_id` INT NOT NULL,
    `invoice_id` INT NOT NULL,
    `paid_months` INT NOT NULL DEFAULT 6,
    `bonus_months` INT NOT NULL DEFAULT 1,
    `service_period_start` DATE NOT NULL,
    `service_period_end` DATE NOT NULL,
    `status` ENUM('active', 'expired', 'reversed') NOT NULL DEFAULT 'active',
    `idempotency_key` VARCHAR(100) NOT NULL UNIQUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user_campaign` (`user_id`, `campaign_code`),
    INDEX `idx_invoice_id` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Create referral_rewards table
CREATE TABLE IF NOT EXISTS `referral_rewards` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `referrer_user_id` INT NOT NULL,
    `referred_user_id` INT NOT NULL,
    `reward_tier` ENUM('tier_1_feature_unlock', 'tier_2_free_subscription') NOT NULL,
    `status` ENUM('pending', 'qualified', 'approved', 'granted', 'redeemed', 'expired', 'reversed') NOT NULL DEFAULT 'qualified',
    `entitlement_details` TEXT NULL,
    `duration_days` INT NOT NULL DEFAULT 30,
    `granted_at` DATETIME NULL,
    `expires_at` DATETIME NULL,
    `idempotency_key` VARCHAR(100) NOT NULL UNIQUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_referrer` (`referrer_user_id`),
    INDEX `idx_referred` (`referred_user_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Create admin_audit_logs table
CREATE TABLE IF NOT EXISTS `admin_audit_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `admin_id` INT NULL,
    `admin_email` VARCHAR(150) NULL,
    `action` VARCHAR(100) NOT NULL,
    `target_type` VARCHAR(50) NOT NULL,
    `target_id` VARCHAR(50) NULL,
    `details` TEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_admin_id` (`admin_id`),
    INDEX `idx_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
