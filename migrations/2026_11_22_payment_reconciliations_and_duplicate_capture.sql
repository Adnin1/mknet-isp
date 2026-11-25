-- Migration: 2026_11_22_payment_reconciliations_and_duplicate_capture.sql
-- Description: Creates payment_reconciliations table for tracking late or duplicate provider payments after invoice settlement.
-- Author: MK Net ISP Engineering

CREATE TABLE IF NOT EXISTS `payment_reconciliations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `payment_transaction_id` int(11) DEFAULT NULL,
  `gateway` varchar(50) NOT NULL,
  `gateway_txn_id` varchar(100) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `currency` varchar(10) NOT NULL DEFAULT 'BDT',
  `reconciliation_reason` varchar(100) NOT NULL DEFAULT 'late_payment_after_settlement',
  `reconciliation_status` enum('pending_review','refund_pending','refunded','credit_applied','rejected') NOT NULL DEFAULT 'pending_review',
  `provider_payload` longtext DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `resolved_by_admin_id` int(11) DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reconcil_gw_trx` (`gateway`, `gateway_txn_id`),
  KEY `idx_reconcil_invoice` (`invoice_id`),
  KEY `idx_reconcil_user` (`user_id`),
  KEY `idx_reconcil_status` (`reconciliation_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
