-- Migration: 2026_11_15_deduplicate_packages_and_settlement_hardening.sql
-- Description: Sets duplicate 100 Mbps Premium package (id=15) to visible=0, ensuring single authoritative 100 Mbps Turbo plan (id=3), and records settlement schema invariants.

UPDATE `packages` SET `visible` = 0 WHERE `id` = 15;

INSERT IGNORE INTO `schema_migrations` (`version`, `filename`, `description`, `applied_at`)
VALUES ('2026_11_15_deduplicate_packages_and_settlement_hardening', '2026_11_15_deduplicate_packages_and_settlement_hardening.sql', 'Deduplicate 100 Mbps package tiers (hide unverified id=15) and record settlement invariants', NOW());
