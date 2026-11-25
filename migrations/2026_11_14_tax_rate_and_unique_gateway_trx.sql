-- Migration: 2026_11_14_tax_rate_and_unique_gateway_trx.sql
-- Description: Adds statutory 5.0% VAT (Third Schedule S012.14) & configurable Supplementary Duty (Second Schedule Act No. 77 of 2026) to settings, and enforces unique index on payment_transactions (gateway, trx_id)

ALTER TABLE `settings` ADD COLUMN IF NOT EXISTS `tax_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 5.00;
ALTER TABLE `settings` ADD COLUMN IF NOT EXISTS `sd_rate_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00;
ALTER TABLE `settings` ADD COLUMN IF NOT EXISTS `is_tax_inclusive` TINYINT(1) NOT NULL DEFAULT 0;

UPDATE `settings` SET `tax_rate_percent` = 5.00 WHERE `id` = 1 AND (`tax_rate_percent` IS NULL OR `tax_rate_percent` = 15.00);

ALTER TABLE `payment_transactions` ADD UNIQUE INDEX IF NOT EXISTS `uq_gateway_trx` (`gateway`, `trx_id`);

INSERT IGNORE INTO `schema_migrations` (`version`, `filename`, `description`, `applied_at`) VALUES ('2026_11_14_tax_rate_and_unique_gateway_trx', '2026_11_14_tax_rate_and_unique_gateway_trx.sql', 'Statutory 5.0% VAT, configurable SD, and unique gateway transaction index', NOW());
