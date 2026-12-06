<?php
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $mysqlPdo = new PDO("mysql:host=127.0.0.1;dbname=mknet;charset=utf8mb4", "root", "", $options);
    echo "Connected to MySQL successfully!\n";
    $tables = $mysqlPdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "Tables in MySQL mknet: " . count($tables) . "\n";
    echo implode(", ", array_slice($tables, 0, 15)) . "...\n\n";

    $users = $mysqlPdo->query("SELECT id, name, email, phone, password_hash, password FROM users LIMIT 5")->fetchAll();
    echo "Users in MySQL:\n";
    foreach ($users as $u) {
        echo "ID: {$u['id']} | Email: {$u['email']} | Phone: {$u['phone']}\n";
    }

    $admins = $mysqlPdo->query("SELECT id, username, email FROM admins LIMIT 5")->fetchAll();
    echo "\nAdmins in MySQL:\n";
    foreach ($admins as $a) {
        echo "ID: {$a['id']} | Username: {$a['username']} | Email: {$a['email']}\n";
    }
} catch (Throwable $e) {
    echo "MySQL Error: " . $e->getMessage() . "\n";
}
