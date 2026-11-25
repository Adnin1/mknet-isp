<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: ' . base_url('admin/dashboard.php'));
    exit;
} else {
    header('Location: ' . base_url('admin/login.php'));
    exit;
}
