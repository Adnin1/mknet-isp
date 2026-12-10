-- Additive HR Management & Paired Hotspot User Auto-Provisioning Schema
CREATE TABLE IF NOT EXISTS `hotspot_users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `customer_id` VARCHAR(64) NOT NULL,
  `hotspot_username` VARCHAR(80) NOT NULL,
  `hotspot_profile` VARCHAR(80) NOT NULL DEFAULT 'hotspot-default',
  `status` ENUM('active', 'paused', 'disabled') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_hotspot_username` (`hotspot_username`),
  KEY `idx_hotspot_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `hr_employees` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `role_title` VARCHAR(80) NOT NULL DEFAULT 'Field Technician',
  `department` VARCHAR(80) NOT NULL DEFAULT 'NOC & Fiber',
  `phone` VARCHAR(40) NOT NULL DEFAULT '',
  `email` VARCHAR(120) NOT NULL DEFAULT '',
  `monthly_salary_bdt` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `attendance_status` ENUM('present', 'absent', 'on_leave') NOT NULL DEFAULT 'present',
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `joined_at` DATE NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `hr_payroll_logs` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `employee_id` INT NOT NULL,
  `pay_month` VARCHAR(16) NOT NULL,
  `amount_bdt` DECIMAL(10,2) NOT NULL,
  `status` ENUM('paid', 'pending') NOT NULL DEFAULT 'paid',
  `paid_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `note` VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_payroll_emp` (`employee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
