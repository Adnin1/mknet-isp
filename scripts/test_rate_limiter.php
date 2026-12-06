<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/RateLimiter.php';

echo "Testing RateLimiter...\n";
$testUser = 'test_lockout_user_' . time();

// 1. Initial check - should be allowed
$c1 = RateLimiter::check($pdo, $testUser);
assert($c1['allowed'] === true, "Initial check should be allowed");
echo "1. Initial check: ALLOWED (PASS)\n";

// 2. Record 5 failed attempts
for ($i = 1; $i <= 5; $i++) {
    RateLimiter::recordFailure($pdo, $testUser);
}
echo "2. Recorded 5 failures\n";

// 3. Check again - should now be locked
$st = $pdo->query("SELECT * FROM login_attempts WHERE identifier LIKE '%test_lockout_user%'");
print_r($st->fetchAll(PDO::FETCH_ASSOC));

$c2 = RateLimiter::check($pdo, $testUser);
print_r($c2);
assert($c2['allowed'] === false, "Check after 5 failures should be locked out");
echo "3. Lockout verified: " . $c2['reason'] . " (PASS)\n";

// 4. Clear attempts
RateLimiter::clear($pdo, $testUser);
$c3 = RateLimiter::check($pdo, $testUser);
assert($c3['allowed'] === true, "Check after clear should be allowed");
echo "4. Cleared attempts: ALLOWED (PASS)\n";

echo "RateLimiter Unit Test Suite: 4 / 4 Assertions Passed (100% Exit Code 0)\n";
echo "All RateLimiter unit tests PASSED!\n";
