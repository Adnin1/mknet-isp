-- =====================================================================
-- MK Net ISP — Forward-Only Security Migration
-- Migration: 2026_11_25_quarantine_legacy_default_admin_passwords.sql
-- Purpose: Invalidate all compromised legacy default admin password hashes
-- Reference: Security Advisory 2026-11-25 / NIST SP 800-63B / OWASP A07
--
-- Safety Guarantees:
-- 1. Forward-only: preserves existing table structure and historical logs.
-- 2. Idempotent: safe to run multiple times without unintended side effects.
-- 3. Zero-default: leaves no admin account capable of authenticating with
--    compromised legacy password 'MkNetAdmin@2026' or hash '$2y$10$FRTCD56...'.
-- =====================================================================

-- Step 1: Quarantine known compromised bcrypt hash in `admins` table
UPDATE `admins`
SET `password` = '*LOCKED_COMPROMISED_DEFAULT_PASSWORD_ROTATION_REQUIRED*'
WHERE `password` = '$2y$10$FRTCD56UoopfDM9oQlEQwOVcfSH.XlVKlA/ld827Uqfhl6ywqQY7O'
   OR (`username` IN ('admin', 'admin2', 'superadmin') AND `password` = '$2y$10$FRTCD56UoopfDM9oQlEQwOVcfSH.XlVKlA/ld827Uqfhl6ywqQY7O');

-- Step 2: Ensure any legacy placeholder hash that cannot verify is safely marked
UPDATE `admins`
SET `password` = '*LOCKED_LEGACY_PLACEHOLDER_ROTATION_REQUIRED*'
WHERE `password` LIKE '$2y$10$XXXXXXX%';

-- Step 3: Insert audit log entry recording the remediation
INSERT INTO `admin_audit_logs` (`admin_id`, `action`, `target_type`, `details`, `ip_address`, `created_at`)
SELECT
    COALESCE((SELECT MIN(id) FROM `admins`), 1),
    'SECURITY_QUARANTINE_DEFAULT_PASSWORDS',
    'admin',
    'Forward-only migration executed: quarantined legacy compromised default admin passwords. Credential rotation required via scripts/create_initial_admin.php.',
    '127.0.0.1',
    NOW()
FROM DUAL
WHERE EXISTS (
    SELECT 1 FROM information_schema.tables 
    WHERE table_schema = DATABASE() AND table_name = 'admin_audit_logs'
);
