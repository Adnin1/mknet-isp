<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('Forbidden: CLI execution only.');
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/lib/MikrotikProvisioningService.php';

$limit = 10;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--limit=')) {
        $limit = max(1, min(100, (int)substr($arg, 8)));
    }
}

$mk = new MikrotikProvisioningService($pdo);
$probe = $mk->probeStatus();
if (($probe['state'] ?? '') === 'not_configured') {
    echo json_encode(['status' => 'BLOCKED_EXTERNAL', 'reason' => $probe['detail'] ?? 'RouterOS not configured']) . "\n";
    exit(0);
}

$stmt = $pdo->prepare("SELECT id FROM provisioning_queue WHERE status = 'pending' AND attempts < max_attempts ORDER BY id ASC LIMIT ?");
$stmt->bindValue(1, $limit, PDO::PARAM_INT);
$stmt->execute();
$ids = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

$processed = 0;
$succeeded = 0;
$failed = 0;

foreach ($ids as $qid) {
    $res = $mk->processQueueItem((int)$qid);
    $processed++;
    if (($res['status'] ?? '') === 'success') {
        $succeeded++;
    } else {
        $failed++;
    }
}

echo json_encode([
    'status' => 'DONE',
    'probe_state' => $probe['state'] ?? 'unknown',
    'processed' => $processed,
    'succeeded' => $succeeded,
    'failed' => $failed,
]) . "\n";
exit(0);
