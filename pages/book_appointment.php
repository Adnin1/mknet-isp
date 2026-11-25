<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header("Location: " . base_url('pages/selfcare_login.php'));
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . base_url('pages/selfcare_dashboard.php'));
    exit;
}

// CSRF check
if (!csrf_verify()) {
    header("Location: " . base_url('pages/selfcare_dashboard.php?error=' . urlencode('Security token expired. Please try again.')));
    exit;
}

$allowedTypes = [
    'new_installation' => 'New Connection & Installation',
    'router_setup' => 'Wi-Fi Router Configuration / Setup',
    'troubleshooting' => 'Optical Fiber Issue / Signal Loss',
    'router_replacement' => 'Hardware / Router Replacement',
    'address_shift' => 'Connection Shifting to New Address',
    'physical_support' => 'General Physical Support Visit'
];

$requestType = trim((string)($_POST['request_type'] ?? 'troubleshooting'));
if (!array_key_exists($requestType, $allowedTypes)) {
    $requestType = 'troubleshooting';
}

$preferredDate = trim((string)($_POST['preferred_date'] ?? ''));
if ($preferredDate === '' || !strtotime($preferredDate) || strtotime($preferredDate) < strtotime('today')) {
    $preferredDate = date('Y-m-d', strtotime('+1 day'));
}

$allowedWindows = ['morning' => 'Morning (09:00 AM - 12:00 PM)', 'afternoon' => 'Afternoon (12:00 PM - 04:00 PM)', 'evening' => 'Evening (04:00 PM - 08:00 PM)'];
$timeWindow = trim((string)($_POST['preferred_time_window'] ?? 'morning'));
if (!array_key_exists($timeWindow, $allowedWindows)) {
    $timeWindow = 'morning';
}

$serviceAddress = trim((string)($_POST['service_address'] ?? ''));
if ($serviceAddress === '') {
    // Fallback to user installation address
    $uStmt = $pdo->prepare("SELECT installation_address FROM users WHERE id = ?");
    $uStmt->execute([$userId]);
    $serviceAddress = (string)$uStmt->fetchColumn() ?: 'On file with support';
}

$contactPhone = trim((string)($_POST['contact_phone'] ?? ''));
if ($contactPhone === '') {
    $uStmt = $pdo->prepare("SELECT phone FROM users WHERE id = ?");
    $uStmt->execute([$userId]);
    $contactPhone = (string)$uStmt->fetchColumn() ?: 'On file';
}

$problemDesc = trim((string)($_POST['problem_description'] ?? ''));

// Generate unique appointment number
$appNumber = 'APT-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

try {
    $stmt = $pdo->prepare(
        "INSERT INTO service_appointments
            (appointment_number, user_id, request_type, preferred_date, preferred_time_window, service_address, contact_phone, problem_description, status, created_at)
         VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, 'submitted', NOW())"
    );
    $stmt->execute([
        $appNumber,
        $userId,
        $requestType,
        $preferredDate,
        $timeWindow,
        $serviceAddress,
        $contactPhone,
        $problemDesc
    ]);

    // Send notification
    try {
        Notifier::send(
            $pdo,
            $userId,
            'Service Appointment Requested',
            "Your appointment request ({$allowedTypes[$requestType]}) has been recorded under Ref: {$appNumber}. Our technical team will reach out shortly.",
            'info',
            'pages/selfcare_dashboard.php#appointments'
        );
    } catch (Throwable $eNotif) {
        // Log or ignore non-fatal notification error
    }

    header("Location: " . base_url('pages/selfcare_dashboard.php?notice=' . urlencode("Appointment request #{$appNumber} submitted successfully. Our NOC team will contact you.")));
    exit;
} catch (Throwable $e) {
    header("Location: " . base_url('pages/selfcare_dashboard.php?error=' . urlencode('Failed to submit appointment: ' . $e->getMessage())));
    exit;
}
