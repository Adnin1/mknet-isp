-- Additive OLT & PON Network Topology Tables for Admin Network Monitor
CREATE TABLE IF NOT EXISTS `olt_devices` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `vendor_model` VARCHAR(120) NOT NULL DEFAULT 'BDCOM/VSOL EPON/GPON',
  `mgmt_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `pop_location` VARCHAR(120) NOT NULL DEFAULT '',
  `pon_ports` INT NOT NULL DEFAULT 8,
  `status` ENUM('online', 'degraded', 'offline') NOT NULL DEFAULT 'online',
  `notes` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_olt_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `olt_pon_links` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `olt_id` INT NOT NULL,
  `pon_port` VARCHAR(32) NOT NULL,
  `pop_area` VARCHAR(120) NOT NULL DEFAULT '',
  `user_id` INT NULL,
  `equipment_id` INT NULL,
  `rx_power_dbm` DECIMAL(5,2) NULL,
  `link_status` ENUM('online', 'los', 'degraded', 'offline') NOT NULL DEFAULT 'online',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_olt_pon_port` (`olt_id`, `pon_port`),
  KEY `idx_olt_user` (`user_id`),
  KEY `idx_olt_equipment` (`equipment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
