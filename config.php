<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('APP_NAME', 'Smart Serve');
define('BASE_URL', '/smart_serve');

$host = 'localhost';
$dbname = 'smart_servedb';
$dbuser = 'root';
$dbpass = ''; // Default XAMPP MySQL root password is blank.

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed. Start MySQL in XAMPP and check your config.php settings. Error: ' . $e->getMessage());
}

// Auto-fix: add customer_rewards.rewards_points if the database was imported from an older SQL file.
try {
    $hasCol = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'rewards_points'")->fetchColumn();
    if ((int)$hasCol === 0) {
        $pdo->exec("ALTER TABLE students ADD COLUMN rewards_points INT NOT NULL DEFAULT 0");
    }
} catch (Throwable $e) {
    // ignore; place_order.php will show a clear error if the table is missing
}


// ---------------- REFUND SETTINGS ----------------
define('CANCEL_FEE_PENDING', 0);    // kitchen shuru hone se pehle cancel -> full refund
define('CANCEL_FEE_PREPARING', 20); // food ban jane ke baad cancel -> 20% cut

try {
    $hasRefund = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_orders' AND COLUMN_NAME = 'refund_amount'")->fetchColumn();
    if ((int)$hasRefund === 0) {
        $pdo->exec("ALTER TABLE customer_orders MODIFY COLUMN payment_status ENUM('Pending','Paid','Failed','Refunded') NOT NULL DEFAULT 'Pending'");
        $pdo->exec("ALTER TABLE customer_orders ADD COLUMN refund_amount DECIMAL(10,2) NOT NULL DEFAULT 0, ADD COLUMN refunded_at DATETIME NULL");
    }
} catch (Throwable $e) {}

function refund_order(PDO $pdo, int $orderId, string $statusBeforeCancel): float {
    $st = $pdo->prepare("SELECT total_amount, payment_method, payment_status FROM customer_orders WHERE id = ?");
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o || $o['payment_method'] !== 'Online' || $o['payment_status'] !== 'Paid') return 0.0;

    $feePercent = (strtolower($statusBeforeCancel) === 'pending') ? CANCEL_FEE_PENDING : CANCEL_FEE_PREPARING;
    $refund = round((float)$o['total_amount'] * (100 - $feePercent) / 100, 2);

    $up = $pdo->prepare("UPDATE customer_orders SET payment_status = 'Refunded', refund_amount = ?, refunded_at = NOW() WHERE id = ? AND payment_status = 'Paid'");
    $up->execute([$refund, $orderId]);
    return $up->rowCount() ? $refund : 0.0;
}
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}
