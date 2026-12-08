<?php
// Brings an older database up to date with database/smart_servedb.sql. Safe to run more than once.
// Usage: php tools/upgrade_database.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/config.php';

function column_info(PDO $pdo, string $table, string $column): ?array {
    $st = $pdo->prepare("SELECT COLUMN_KEY AS col_key, EXTRA AS col_extra FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $st->execute([$table, $column]);
    return $st->fetch() ?: null;
}

// Returns true if the column was missing and has been added
function add_column(PDO $pdo, string $table, string $column, string $definition, string $extra = ''): bool {
    if (column_info($pdo, $table, $column)) return false;
    $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}{$extra}");
    echo "Added {$table}.{$column}\n";
    return true;
}

$pdo->exec("CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    session_version INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(20) NOT NULL,
    account VARCHAR(120) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (ip, attempted_at),
    INDEX (attempted_at)
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS api_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    session_version INT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customer_rewards(id) ON DELETE CASCADE
)");
add_column($pdo, 'admins', 'session_version', 'INT NOT NULL DEFAULT 0');
add_column($pdo, 'customer_rewards', 'session_version', 'INT NOT NULL DEFAULT 0');

add_column($pdo, 'customer_orders', 'discount_amount', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
add_column($pdo, 'customer_orders', 'points_used', 'INT NOT NULL DEFAULT 0');
add_column($pdo, 'customer_orders', 'points_earned', 'INT NOT NULL DEFAULT 0');
if (add_column($pdo, 'customer_orders', 'points_legacy', 'TINYINT(1) NOT NULL DEFAULT 0')) {
    // These orders got their points when they were placed. It is not recorded which ones used a
    // reward, so they neither earn points again nor change the balance if cancelled.
    $pdo->exec("UPDATE customer_orders SET points_legacy = 1, points_used = 0, points_earned = 0");
}

add_column($pdo, 'feedback', 'likes', 'INT NOT NULL DEFAULT 0');
add_column($pdo, 'feedback', 'dislikes', 'INT NOT NULL DEFAULT 0');
add_column($pdo, 'feedback', 'customer_id', 'INT NULL', ', ADD FOREIGN KEY (customer_id) REFERENCES customer_rewards(id) ON DELETE SET NULL');
add_column($pdo, 'feedback', 'order_id', 'INT NULL UNIQUE', ', ADD FOREIGN KEY (order_id) REFERENCES customer_orders(id) ON DELETE SET NULL');

// Older versions of these two tables had an id that was not filled in automatically
foreach (['payment_accounts', 'payments'] as $table) {
    $id = column_info($pdo, $table, 'id');
    if ($id['col_key'] !== 'PRI' && $table === 'payments') {
        // Rows may share id 0, and nothing refers to a payment's id, so number them again
        $pdo->exec("ALTER TABLE payments DROP COLUMN id, ADD COLUMN id INT NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");
    } elseif ($id['col_key'] !== 'PRI') {
        $pdo->exec("ALTER TABLE {$table} MODIFY id INT NOT NULL AUTO_INCREMENT PRIMARY KEY");
    } elseif (stripos($id['col_extra'], 'auto_increment') === false) {
        $pdo->exec("ALTER TABLE {$table} MODIFY id INT NOT NULL AUTO_INCREMENT");
    } else {
        continue;
    }
    echo "Fixed {$table}.id\n";
}

echo "Database is up to date.\n";
if (!(int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn()) {
    echo "No admin account exists yet. Create one with: php tools/create_admin.php admin\n";
}
