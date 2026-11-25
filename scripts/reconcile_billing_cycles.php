<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Access Denied: This operational script may only be executed via the CLI interface.\n");
}
require_once __DIR__ . '/../config.php';

$sql = "CREATE TABLE IF NOT EXISTS `billing_cycles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `package_id` INT NULL,
  `last_billed_at` DATE NULL,
  `next_billing_at` DATE NOT NULL,
  `auto_renew` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_bc_user` (`user_id`),
  CONSTRAINT `fk_bc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

try {
    $pdo->exec($sql);
    echo "billing_cycles table created or already exists.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

$stmt = $pdo->query("SHOW TABLES");
$tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
echo "New total tables in MySQL: " . count($tables) . PHP_EOL;
