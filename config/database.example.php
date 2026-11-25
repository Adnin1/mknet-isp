<?php
/**
 * MK Net ISP — Database Configuration Template
 *
 * PRODUCTION DEPLOYMENT STANDARD:
 * Place this file outside the public web root (DocumentRoot) at:
 *   /var/www/mknet-config/database.php
 * Ensure secure file permissions:
 *   chmod 600 /var/www/mknet-config/database.php
 *   chown www-data:www-data /var/www/mknet-config/database.php
 *
 * Alternatively, specify a custom path via environment variable:
 *   export MKNET_CONFIG_PATH="/path/to/database.php"
 *
 * Or for local development:
 *   Copy to config/database.php (ignored by Git)
 *
 * FORMAT SUPPORT (Both formats are natively supported by the unified loader):
 * Option A (Recommended): Single associative array
 * Option B: Multi-host profile array with automatic failover
 */

// Option A: Single production database profile (Standard Deployment Runbook)
return [
    'driver'   => 'mysql',
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'database' => 'YOUR_DATABASE_NAME',
    'username' => 'YOUR_DATABASE_USER',
    'password' => 'REPLACE_WITH_STRONG_GENERATED_PASSWORD_32_CHARS',
    'charset'  => 'utf8mb4'
];

/*
// Option B: Multi-host configuration with fallback (Alternative profile list)
return [
    [
        'host'     => 'primary.db.internal',
        'port'     => 3306,
        'database' => 'YOUR_DATABASE_NAME',
        'username' => 'YOUR_DATABASE_USER',
        'password' => 'REPLACE_WITH_STRONG_GENERATED_PASSWORD_32_CHARS',
        'charset'  => 'utf8mb4'
    ],
    [
        'host'     => 'replica.db.internal',
        'port'     => 3306,
        'database' => 'YOUR_DATABASE_NAME',
        'username' => 'YOUR_DATABASE_USER',
        'password' => 'REPLACE_WITH_STRONG_GENERATED_PASSWORD_32_CHARS',
        'charset'  => 'utf8mb4'
    ]
];
*/
