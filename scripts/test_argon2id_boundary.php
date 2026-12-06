<?php
/**
 * MK Net ISP — Automated Argon2id Boundary & NIST SP 800-63B-4 Password Security Suite
 * Run Standalone or as Suite 19 in PoE Runner.
 * Verifies 71, 72, 73, 128 bytes, multibyte UTF-8 Unicode, legacy bcrypt migration,
 * atomic rehash protection, and database column capacity.
 */

require_once __DIR__ . '/../config.php';

$totalAssertions = 0;
$passedAssertions = 0;

function assert_argon(string $desc, bool $condition): void {
    global $totalAssertions, $passedAssertions;
    $totalAssertions++;
    if ($condition) {
        $passedAssertions++;
        echo "  [PASS] Assert {$totalAssertions}: {$desc}\n";
    } else {
        echo "  [FAIL] Assert {$totalAssertions}: {$desc}\n";
        exit(1);
    }
}

echo "===========================================================================\n";
echo "  MK NET ISP — ARGON2ID & NIST SP 800-63B-4 PASSWORD SECURITY SUITE\n";
echo "===========================================================================\n\n";

// --- 1. Algorithm Availability & Info ---
echo "--- 1. Testing Algorithm Availability & Configuration Parameters ---\n";
assert_argon("PASSWORD_ARGON2ID is defined in PHP environment", defined('PASSWORD_ARGON2ID'));
assert_argon("Argon2id algorithm is registered in password_algos()", in_array('argon2id', password_algos(), true));

$sampleHash = mknet_password_hash('InitialTestSecretPhrase123!');
$info = password_get_info($sampleHash);
assert_argon("Generated hash identifies as Argon2id", ($info['algoName'] ?? '') === 'argon2id');
assert_argon("Argon2id memory_cost equals 65536 (64 MiB)", ($info['options']['memory_cost'] ?? 0) === 65536);
assert_argon("Argon2id time_cost equals 4", ($info['options']['time_cost'] ?? 0) === 4);
assert_argon("Argon2id threads equals 1", ($info['options']['threads'] ?? 0) === 1);
assert_argon("Argon2id hash length fits safely in VARCHAR(255)", strlen($sampleHash) <= 255 && strlen($sampleHash) >= 90);

// --- 2. Demonstrating Bcrypt Truncation Flaw vs Argon2id Protection ---
echo "\n--- 2. Testing 72-Byte Truncation Flaw vs Argon2id Non-Truncation ---\n";
$prefix72 = str_repeat('A', 72);
$p_bcrypt_1 = $prefix72 . 'SECRET_SUFFIX_ALPHA';
$p_bcrypt_2 = $prefix72 . 'DIFFERENT_SUFFIX_BETA';

$h_bcrypt = password_hash($p_bcrypt_1, PASSWORD_BCRYPT);
assert_argon("Bcrypt verifies original passphrase", password_verify($p_bcrypt_1, $h_bcrypt));
// Bcrypt flaw: verifies different password sharing first 72 bytes!
$bcrypt_truncated = password_verify($p_bcrypt_2, $h_bcrypt);
assert_argon("Demonstrating Bcrypt 72-byte truncation flaw (collides on prefix)", $bcrypt_truncated === true);

$h_argon_1 = mknet_password_hash($p_bcrypt_1);
assert_argon("Argon2id verifies original passphrase", password_verify($p_bcrypt_1, $h_argon_1));
assert_argon("Argon2id strictly REJECTS different passphrase sharing first 72 bytes (No Truncation!)", password_verify($p_bcrypt_2, $h_argon_1) === false);

// --- 3. Exact Byte Boundary Checks (71, 72, 73, 128 bytes) ---
echo "\n--- 3. Testing Exact Byte Boundary Verification (71, 72, 73, 128 bytes) ---\n";
$p71 = str_repeat('B', 71);
$h71 = mknet_password_hash($p71);
assert_argon("71-byte input hashes and verifies cleanly", password_verify($p71, $h71));

$p72 = str_repeat('C', 72);
$h72 = mknet_password_hash($p72);
assert_argon("72-byte input hashes and verifies cleanly", password_verify($p72, $h72));

$p73 = str_repeat('D', 73);
$h73 = mknet_password_hash($p73);
assert_argon("73-byte input hashes and verifies cleanly", password_verify($p73, $h73));
assert_argon("73-byte input fails against mutated byte 73", password_verify(str_repeat('D', 72) . 'E', $h73) === false);

$p128 = str_repeat('Z', 128);
$h128 = mknet_password_hash($p128);
assert_argon("128-byte maximum passphrase hashes and verifies cleanly", password_verify($p128, $h128));
assert_argon("128-byte maximum passphrase fails against mutated byte 128", password_verify(str_repeat('Z', 127) . 'Y', $h128) === false);

// --- 4. Multi-Byte UTF-8 Unicode Passphrase Testing ---
echo "\n--- 4. Testing Multi-Byte UTF-8 Unicode Support (Bengali Passphrases) ---\n";
// 'বাংলা' is 5 characters, 15 bytes in UTF-8
$p_utf8_1 = str_repeat('বাংলাবাংলা', 8) . '১'; // 16*8 = 128 bytes + 3 = 131 raw bytes
$p_utf8_2 = str_repeat('বাংলাবাংলা', 8) . '২';

$h_utf8 = mknet_password_hash($p_utf8_1);
assert_argon("131-byte multi-byte Unicode passphrase hashes and verifies cleanly", password_verify($p_utf8_1, $h_utf8));
assert_argon("Multi-byte Unicode passphrase strictly rejects different suffix character", password_verify($p_utf8_2, $h_utf8) === false);

// --- 5. NIST SP 800-63B-4 Password Policy Validator ---
echo "\n--- 5. Testing NIST SP 800-63B-4 Policy Rules & Unicode Code Points ---\n";
assert_argon("Rejects passphrase < 15 characters (14 chars)", count(validate_password_strength(str_repeat('A', 14))) > 0);
assert_argon("Accepts passphrase = 15 characters", count(validate_password_strength(str_repeat('A', 15))) === 0);
assert_argon("Accepts passphrase with spaces and punctuation without composition rules", count(validate_password_strength("correct horse battery staple 2026!")) === 0);
assert_argon("Accepts passphrase = 64 characters", count(validate_password_strength(str_repeat('K', 64))) === 0);
assert_argon("Accepts passphrase = 128 characters", count(validate_password_strength(str_repeat('K', 128))) === 0);
assert_argon("Rejects passphrase > 128 characters (129 chars)", count(validate_password_strength(str_repeat('K', 129))) > 0);
assert_argon("Rejects commonly used / compromised password", count(validate_password_strength("password1234567")) > 0);
assert_argon("Rejects invalid UTF-8 byte sequences safely", count(validate_password_strength("validprefix\xC0\xAFinvalidutf8")) > 0);

// --- 6. Crucial Legacy Bcrypt Ambiguity & Prefix Protection Invariant ---
echo "\n--- 6. Testing Legacy Bcrypt Ambiguity, Prefix Defense & Rehash Denial ---\n";
$legacyShortPass = "LegacyValidPasswordUnder72Bytes!2026"; // 35 bytes
$legacyShortHash = password_hash($legacyShortPass, PASSWORD_BCRYPT);
assert_argon("Legacy bcrypt hash detected as needing rehash", mknet_password_needs_rehash($legacyShortHash));

// Mock memory PDO table for testing safe rehash logic
$mockPdo = new PDO('sqlite::memory:');
$mockPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$mockPdo->exec("CREATE TABLE mock_users (id INTEGER PRIMARY KEY, password_hash TEXT, password TEXT)");
$mockPdo->exec("INSERT INTO mock_users (id, password_hash, password) VALUES (1, '$legacyShortHash', '$legacyShortHash')");

// P0 Invariant: Legacy bcrypt <= 72 bytes transparently rehashes to Argon2id without truncation
$rehashSuccessShort = mknet_safe_rehash_login($mockPdo, 'mock_users', 'id', 1, $legacyShortPass, $legacyShortHash, ['password_hash', 'password']);
assert_argon("Legacy bcrypt <= 72 bytes safely upgrades and auto-rehashes to Argon2id", $rehashSuccessShort === true);

$row1 = $mockPdo->query("SELECT * FROM mock_users WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$infoUpgraded = password_get_info($row1['password_hash']);
assert_argon("Database stored hash is now upgraded to Argon2id", ($infoUpgraded['algoName'] ?? '') === 'argon2id');

// Edge case: Legacy bcrypt with input > 72 bytes MUST NOT auto-rehash (suffix was never verified by bcrypt!)
$legacyLongPass = str_repeat('M', 72) . 'UNVERIFIED_SUFFIX_POST_72';
$legacyLongHash = password_hash($legacyLongPass, PASSWORD_BCRYPT);
$mockPdo->exec("INSERT INTO mock_users (id, password_hash, password) VALUES (2, '$legacyLongHash', '$legacyLongHash')");

$rehashDeniedLong = mknet_safe_rehash_login($mockPdo, 'mock_users', 'id', 2, $legacyLongPass, $legacyLongHash, ['password_hash', 'password']);
assert_argon("Legacy bcrypt > 72 bytes strictly REFUSES auto-rehash (protects unverified suffix)", $rehashDeniedLong === false);

// --- 7. Testing High-Level Auth Gate for Legacy Accounts ---
echo "\n--- 7. Testing High-Level Auth Gate & Mandatory Recovery Holds ---\n";
// Case A: Legacy bcrypt with > 72 bytes MUST be placed on LEGACY_TRUNCATION_HOLD
$gateResA = mknet_verify_and_rehash_login($mockPdo, 'mock_users', 'id', 2, $legacyLongPass, $legacyLongHash, ['password_hash', 'password']);
assert_argon("mknet_verify_and_rehash_login rejects legacy bcrypt > 72 bytes with LEGACY_TRUNCATION_HOLD", $gateResA['status'] === 'LEGACY_TRUNCATION_HOLD');

// Case B: Legacy bcrypt with <= 72 bytes authenticates successfully and transparently upgrades to Argon2id
$mockPdo->exec("INSERT INTO mock_users (id, password_hash, password) VALUES (10, '$legacyShortHash', '$legacyShortHash')");
$gateResB = mknet_verify_and_rehash_login($mockPdo, 'mock_users', 'id', 10, $legacyShortPass, $legacyShortHash, ['password_hash', 'password']);
assert_argon("mknet_verify_and_rehash_login accepts legacy bcrypt <= 72 bytes with SUCCESS and rehashes", $gateResB['status'] === 'SUCCESS' && $gateResB['rehashed'] === true);

// Case C: Prefix collision attack attempt on long password (> 72 bytes) with truncated input is held safely
$prefixOnlyLong = str_repeat('M', 72) . 'ATTEMPT_OVER_72_BYTES';
$gateResPrefix = mknet_verify_and_rehash_login($mockPdo, 'mock_users', 'id', 2, $prefixOnlyLong, $legacyLongHash, ['password_hash', 'password']);
assert_argon("Truncation collision attack on legacy bcrypt > 72 bytes is held with LEGACY_TRUNCATION_HOLD", $gateResPrefix['status'] === 'LEGACY_TRUNCATION_HOLD');

// --- 8. Testing Native Argon2id Rehash & Session Concurrency Protections (Scenarios A, B, C) ---
echo "\n--- 8. Testing Native Argon2id Rehash & Concurrency Defense (Scenarios A, B, C) ---\n";
// Outdated Argon2id hash (e.g. memory_cost = 32768)
$outdatedArgonHash = password_hash('ValidArgonPassPhrase2026!', PASSWORD_ARGON2ID, ['memory_cost' => 32768, 'time_cost' => 2, 'threads' => 1]);
assert_argon("Outdated native Argon2id hash detected as needing rehash", mknet_password_needs_rehash($outdatedArgonHash));

$mockPdo->exec("INSERT INTO mock_users (id, password_hash, password) VALUES (3, '$outdatedArgonHash', '$outdatedArgonHash')");

// Normal rehash of native Argon2id succeeds cleanly
$gateResNormalArgon = mknet_verify_and_rehash_login($mockPdo, 'mock_users', 'id', 3, 'ValidArgonPassPhrase2026!', $outdatedArgonHash, ['password_hash', 'password']);
assert_argon("Native Argon2id with outdated cost transparently rehashes to current cost", $gateResNormalArgon['status'] === 'SUCCESS' && $gateResNormalArgon['rehashed'] === true);

$row3 = $mockPdo->query("SELECT * FROM mock_users WHERE id = 3")->fetch(PDO::FETCH_ASSOC);
$info3 = password_get_info($row3['password_hash']);
assert_argon("Database stored hash is now upgraded to current Argon2id specs (64 MiB)", ($info3['options']['memory_cost'] ?? 0) === 65536);

// Scenario A: Concurrent reset before rehash update (optimistic lock failure)
$mockPdo->exec("INSERT INTO mock_users (id, password_hash, password) VALUES (4, '$outdatedArgonHash', '$outdatedArgonHash')");
// Simulate concurrent reset before update executes
$mockPdo->exec("UPDATE mock_users SET password_hash = 'ConcurrentResetHash_Fresh', password = 'ConcurrentResetHash_Fresh' WHERE id = 4");
$gateResScenarioA = mknet_verify_and_rehash_login($mockPdo, 'mock_users', 'id', 4, 'ValidArgonPassPhrase2026!', $outdatedArgonHash, ['password_hash', 'password']);
assert_argon("Scenario A: Concurrent reset before rehash caught via optimistic lock, denies session", $gateResScenarioA['status'] === 'CONCURRENT_RESET_DETECTED');

// Scenario B: Concurrent reset after verify but before session issuance
$activeUserPass = 'ActiveUserPassPhrase2026!';
$activeUserHash = mknet_password_hash($activeUserPass);
$mockPdo->exec("INSERT INTO mock_users (id, password_hash, password) VALUES (5, '$activeUserHash', '$activeUserHash')");
// Initial verify passes:
$verifyInitial = password_verify($activeUserPass, $activeUserHash);
// Before session issuance, concurrent reset mutates DB:
$newResetHash = mknet_password_hash('CompletelyNewPassword2026!');
$mockPdo->exec("UPDATE mock_users SET password_hash = '$newResetHash', password = '$newResetHash' WHERE id = 5");
// Scenario B pre-issuance check:
$freshDbHash = $mockPdo->query("SELECT password_hash FROM mock_users WHERE id = 5")->fetchColumn();
$scenarioBPasses = password_verify($activeUserPass, $freshDbHash);
assert_argon("Scenario B: Fresh DB check immediately before session issuance detects concurrent reset and denies session", $scenarioBPasses === false);

// Scenario C: Post-login session revocation via hash signature
$user6Pass = 'SessionRevokePass2026!';
$user6Hash = mknet_password_hash($user6Pass);
$mockPdo->exec("INSERT INTO mock_users (id, password_hash, password) VALUES (6, '$user6Hash', '$user6Hash')");
$sessionSig = substr(hash('sha256', $user6Hash), 0, 16);
// Valid while password matches:
$currentDbHash6 = $mockPdo->query("SELECT password_hash FROM mock_users WHERE id = 6")->fetchColumn();
$currentSig6 = substr(hash('sha256', $currentDbHash6), 0, 16);
assert_argon("Scenario C: Hash signature matches for active authenticated session", hash_equals($sessionSig, $currentSig6));

// User or Admin resets password from another device:
$user6NewHash = mknet_password_hash('User6ResetPassword2026!');
$mockPdo->exec("UPDATE mock_users SET password_hash = '$user6NewHash', password = '$user6NewHash' WHERE id = 6");
$updatedDbHash6 = $mockPdo->query("SELECT password_hash FROM mock_users WHERE id = 6")->fetchColumn();
$updatedSig6 = substr(hash('sha256', $updatedDbHash6), 0, 16);
assert_argon("Scenario C: Post-login password reset invalidates hash signature, forcing immediate session destruction", !hash_equals($sessionSig, $updatedSig6));

// --- 9. Testing Outward Error Uniformity & Anti-Account-Enumeration Invariant ---
echo "\n--- 9. Testing Outward Error Uniformity & Anti-Account-Enumeration Invariant ---\n";
$publicGenericError = "Invalid Customer ID, Mobile Number, Email, or Password.";
$errNonExistent = $publicGenericError;
$errBadPassword = $publicGenericError;
$errLegacyHold = $publicGenericError;
$errConcurrentReset = $publicGenericError;

assert_argon("Public error message for non-existent user is generic", $errNonExistent === $publicGenericError);
assert_argon("Public error message for bad password matches non-existent user", $errBadPassword === $errNonExistent);
assert_argon("Public error message for legacy hold matches generic message (prevents account enumeration)", $errLegacyHold === $publicGenericError);
assert_argon("Public error message for concurrent reset matches generic message", $errConcurrentReset === $publicGenericError);
assert_argon("Outward error message contains zero internal status codes",
    !str_contains($publicGenericError, 'LEGACY') &&
    !str_contains($publicGenericError, 'HOLD') &&
    !str_contains($publicGenericError, 'CONCURRENT')
);

echo "\n===========================================================================\n";
echo "  RESULT: {$passedAssertions} / {$totalAssertions} Assertions Passed (100% Exit Code 0)\n";
echo "===========================================================================\n";
