-- V9.4.9: Durable Payment Notification Outbox & Deduplication Schema
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_general_ci
-- Compatible with: MariaDB 10.4.32+, 10.11 LTS, 11.4 LTS, MySQL 8.0+

CREATE TABLE IF NOT EXISTS `payment_notification_outbox` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idempotency_key` varchar(128) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `event_type` varchar(64) NOT NULL DEFAULT 'payment_receipt',
  `payload` text NOT NULL,
  `delivery_status` enum('pending','processing','delivered','failed','delivery_unknown') NOT NULL DEFAULT 'pending',
  `delivery_channel` varchar(32) NOT NULL DEFAULT 'in_app',
  `claim_token` varchar(64) DEFAULT NULL,
  `lease_expires_at` datetime DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `max_attempts` int(11) NOT NULL DEFAULT 5,
  `next_attempt_at` datetime DEFAULT NULL,
  `last_attempt_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `provider_message_id` varchar(255) DEFAULT NULL,
  `claimed_by_pid` int(11) DEFAULT NULL,
  `claimed_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_idempotency_key` (`idempotency_key`),
  KEY `idx_status_next_id` (`delivery_status`, `next_attempt_at`, `id`),
  KEY `idx_lease_status` (`delivery_status`, `lease_expires_at`),
  KEY `idx_claim_token` (`claim_token`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Atomic notification deduplication column in notifications table
-- Adds outbox_event_id column if not exists (MariaDB 10.2+)
ALTER TABLE `notifications` ADD COLUMN IF NOT EXISTS `outbox_event_id` int(11) DEFAULT NULL;

-- Rollback:
-- ALTER TABLE `notifications` DROP COLUMN IF EXISTS `outbox_event_id`;
-- DROP TABLE IF EXISTS `payment_notification_outbox`;
