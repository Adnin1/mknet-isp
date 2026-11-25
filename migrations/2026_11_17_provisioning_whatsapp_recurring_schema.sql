-- Migration: 2026_11_17_provisioning_whatsapp_recurring_schema.sql
-- Purpose: Additive schema for MikroTik RouterOS provisioning queue, WhatsApp Cloud API webhooks/outbox, and recurring payment mandates

CREATE TABLE IF NOT EXISTS provisioning_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id VARCHAR(32) NOT NULL,
    user_id INT NULL,
    service_type VARCHAR(20) NOT NULL DEFAULT 'pppoe',
    action VARCHAR(30) NOT NULL,
    parameters_json TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts INT NOT NULL DEFAULT 0,
    max_attempts INT NOT NULL DEFAULT 5,
    idempotency_key VARCHAR(100) NOT NULL UNIQUE,
    last_error TEXT NULL,
    executed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_prov_status (status),
    INDEX idx_prov_cust (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_inbound_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id VARCHAR(120) NOT NULL UNIQUE,
    sender_phone VARCHAR(32) NOT NULL,
    message_body TEXT NULL,
    event_type VARCHAR(50) NOT NULL DEFAULT 'message',
    status VARCHAR(25) NOT NULL DEFAULT 'processed',
    raw_payload MEDIUMTEXT NULL,
    processed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wa_sender (sender_phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_outbox (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recipient_phone VARCHAR(32) NOT NULL,
    template_name VARCHAR(100) NULL,
    message_body TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    attempts INT NOT NULL DEFAULT 0,
    last_error TEXT NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wa_outbox_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recurring_payment_mandates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    gateway VARCHAR(50) NOT NULL,
    mandate_ref VARCHAR(100) NOT NULL UNIQUE,
    card_masked VARCHAR(25) NULL,
    card_brand VARCHAR(25) NULL,
    card_expiry VARCHAR(10) NULL,
    token_ref VARCHAR(255) NOT NULL,
    status VARCHAR(25) NOT NULL DEFAULT 'active',
    consent_record TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_rpm_user (user_id),
    INDEX idx_rpm_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recurring_billing_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    mandate_id INT NOT NULL,
    invoice_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    attempt_number INT NOT NULL DEFAULT 1,
    status VARCHAR(25) NOT NULL DEFAULT 'pending',
    gateway_trx_id VARCHAR(100) NULL,
    response_payload TEXT NULL,
    next_retry_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rba_mandate (mandate_id),
    INDEX idx_rba_invoice (invoice_id),
    INDEX idx_rba_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
