<?php
// Consolidated into pages/usage.php (this duplicate page showed every
// customer's data to every visitor with no login check — a privacy bug).
require_once __DIR__ . '/../config.php';
header('Location: ' . base_url('pages/usage.php'));
exit;
