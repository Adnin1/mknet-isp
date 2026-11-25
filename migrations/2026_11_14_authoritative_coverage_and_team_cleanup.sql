-- ==============================================================================
-- MK NET ISP: Authoritative Coverage, About & Team Data Deduplication Migration
-- Version: 2026_11_14_authoritative_coverage_and_team_cleanup.sql
-- Invariant: Eliminate duplicate coverage records, remove dev notes, sanitize team PII
-- ==============================================================================

-- 1. Deduplicate & Sanitize coverage_areas table
-- Clean up empty status values
UPDATE `coverage_areas` SET `status` = 'Available' WHERE `status` = '' OR `status` IS NULL;

-- Remove duplicate coverage entries, keeping authoritative canonical record with lowest ID for valid records
DELETE c1 FROM `coverage_areas` c1
INNER JOIN `coverage_areas` c2
WHERE c1.id > c2.id
  AND LOWER(TRIM(c1.district)) = LOWER(TRIM(c2.district))
  AND LOWER(TRIM(c1.upazila)) = LOWER(TRIM(c2.upazila));

-- Re-standardize specific known subscriber counts and statuses to authoritative network values
UPDATE `coverage_areas` SET `customers` = 450, `status` = 'Covered' WHERE `district` = 'Bogra' AND `upazila` = 'Sadar';
UPDATE `coverage_areas` SET `customers` = 600, `status` = 'Available' WHERE `district` = 'Bogra' AND `upazila` = 'Sherpur';
UPDATE `coverage_areas` SET `customers` = 850, `status` = 'Available' WHERE `district` = 'Chattogram' AND `upazila` = 'Sitakunda';
UPDATE `coverage_areas` SET `customers` = 900, `status` = 'Available' WHERE `district` = 'Chattogram' AND `upazila` = 'Anwara';
UPDATE `coverage_areas` SET `customers` = 0, `status` = 'Planned' WHERE `district` = 'Chattogram' AND `upazila` = 'Pahartali';
UPDATE `coverage_areas` SET `customers` = 800, `status` = 'Covered' WHERE `district` = 'Dhaka' AND `upazila` = 'Gulshan';
UPDATE `coverage_areas` SET `customers` = 1200, `status` = 'Available' WHERE `district` = 'Dhaka' AND `upazila` = 'Savar';
UPDATE `coverage_areas` SET `customers` = 950, `status` = 'Available' WHERE `district` = 'Dhaka' AND `upazila` = 'Keraniganj';

-- Add unique constraint on (district, upazila) to permanently prevent duplicate coverage rows
ALTER TABLE `coverage_areas` ADD UNIQUE KEY IF NOT EXISTS `uq_district_upazila` (`district`, `upazila`);

-- 2. Clean up about table: remove internal developer notes and duplicate vision records
DELETE FROM `about` WHERE `id` = 1; -- "Content fixed in code... Super admin cannot control from panel"
DELETE FROM `about` WHERE `id` IN (2, 3, 4, 5, 6); -- Duplicate mission/vision placeholder rows

-- Ensure authoritative rows are present and clean
UPDATE `about` SET `title` = 'Our Vision & Mission', `content` = 'MK Net facilitates seamless information flow through innovative, high-availability fiber ICT infrastructure and customer-centric internet services.' WHERE `id` = 7;
UPDATE `about` SET `title` = 'Security Commitment', `content` = 'We are committed to data privacy, network security, and continual operational improvement, fully adhering to national regulatory and cybersecurity standards.' WHERE `id` = 8;
UPDATE `about` SET `title` = 'Customer Support Commitment', `content` = 'Reliable connectivity, transparent pricing, and 24/7 dedicated network operations center support for residential, business, and enterprise clients.' WHERE `id` = 9;

-- 3. Clean up team table: remove duplicate profiles and sanitize private contact info
DELETE FROM `team` WHERE `id` IN (8, 9, 11, 12, 13); -- Remove duplicate employee records

-- Sanitize personal phone numbers and dummy personal emails for public privacy
UPDATE `team` SET `phone` = NULL, `email` = 'support@mknet.lovestoblog.com', `facebook` = NULL, `linkedin` = NULL, `twitter` = NULL WHERE `id` = 7;
UPDATE `team` SET `phone` = NULL, `email` = 'support@mknet.lovestoblog.com', `facebook` = NULL, `linkedin` = NULL, `twitter` = NULL WHERE `id` = 10;

INSERT IGNORE INTO `schema_migrations` (`version`, `filename`, `description`, `applied_at`) VALUES ('2026_11_14_authoritative_coverage_and_team_cleanup', '2026_11_14_authoritative_coverage_and_team_cleanup.sql', 'Deduplicate coverage areas with unique constraint, remove dev notes, sanitize team PII', NOW());
