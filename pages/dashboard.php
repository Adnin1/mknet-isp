<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

// Canonical redirect to unified Self-Care Super Portal
$qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
header("Location: " . base_url('pages/selfcare_dashboard.php' . $qs), true, 302);
exit;
