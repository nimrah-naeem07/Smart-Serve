<?php
declare(strict_types=1);

// Error details go to the server log, never to visitors
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    set_exception_handler(function (Throwable $e): void {
        error_log((string)$e);
        if (!headers_sent()) http_response_code(500);
        echo 'Something went wrong. Please go back and try again.';
    });
}

if (PHP_SAPI !== 'cli') {
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');

    // No form or link on this site sends lists such as ?code[]=1
    foreach ([$_GET, $_POST] as $input) {
        if (array_filter($input, 'is_array')) {
            http_response_code(400);
            exit('Invalid request.');
        }
    }
}

// The mobile app's API logs in with tokens and never uses sessions
if (session_status() === PHP_SESSION_NONE && !defined('SMART_SERVE_API')) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

define('APP_NAME', 'Smart Serve');
define('BASE_URL', '/smart_serve');

// The cafeteria's time zone, used by both PHP and MySQL
date_default_timezone_set('Asia/Karachi');

// The simulated payment page marks orders as paid without taking money. It is on for PHP's
// built-in dev server, and elsewhere only if SMART_SERVE_DEMO_PAYMENTS=1 is set.
define('DEMO_PAYMENTS', PHP_SAPI === 'cli-server' || getenv('SMART_SERVE_DEMO_PAYMENTS') === '1');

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
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Start MySQL and check config.php. Details are in the PHP error log.');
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

// ---------------- REWARD POINTS ----------------
define('REWARD_POINTS_EARNED', 10);  // per completed order that did not use a reward
define('REWARD_POINTS_COST', 50);    // points spent to get the discount
define('REWARD_DISCOUNT', 50);       // discount in Rs.

// Both functions must run inside a transaction. The order row records what was already
// given or taken, so calling them twice for the same order changes nothing.
function award_order_points(PDO $pdo, int $orderId): void {
    $st = $pdo->prepare("SELECT customer_reward_id, points_used, points_earned, points_legacy FROM customer_orders WHERE id = ? FOR UPDATE");
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o || !$o['customer_reward_id'] || (int)$o['points_legacy'] || (int)$o['points_used'] > 0 || (int)$o['points_earned'] > 0) return;

    $pdo->prepare("UPDATE customer_rewards SET rewards_points = rewards_points + ? WHERE id = ?")
        ->execute([REWARD_POINTS_EARNED, $o['customer_reward_id']]);
    $pdo->prepare("UPDATE customer_orders SET points_earned = ? WHERE id = ?")
        ->execute([REWARD_POINTS_EARNED, $orderId]);
}

// Takes back earned points. Points spent on the order are returned too, unless $returnSpent is false.
function reverse_order_points(PDO $pdo, int $orderId, bool $returnSpent = true): void {
    $st = $pdo->prepare("SELECT customer_reward_id, points_used, points_earned FROM customer_orders WHERE id = ? FOR UPDATE");
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o || !$o['customer_reward_id']) return;

    $returned = $returnSpent ? (int)$o['points_used'] : 0;
    $pdo->prepare("UPDATE customer_rewards SET rewards_points = GREATEST(0, rewards_points + ?) WHERE id = ?")
        ->execute([$returned - (int)$o['points_earned'], $o['customer_reward_id']]);
    $pdo->prepare("UPDATE customer_orders SET points_used = points_used - ?, points_earned = 0 WHERE id = ?")
        ->execute([$returned, $orderId]);
}

// ---------------- ORDER LIMITS ----------------
define('MAX_OPEN_ORDERS', 3);   // orders a customer can have waiting at once
define('MAX_OPEN_ITEMS', 20);   // items across all of those orders

// Call inside a transaction, after reverse_order_points(): ordering locks the customer, then the food
function restore_order_stock(PDO $pdo, int $orderId): void {
    $items = $pdo->prepare("SELECT food_item_id, quantity FROM order_details WHERE order_id = ? ORDER BY food_item_id");
    $items->execute([$orderId]);
    $restore = $pdo->prepare("UPDATE food_items SET stock_qty = stock_qty + ? WHERE id = ?");
    foreach ($items->fetchAll() as $item) {
        $restore->execute([$item['quantity'], $item['food_item_id']]);
    }
}

// Orders are for pickup today, so a slot closes when it starts. Labels look like "10:00 AM – 10:15 AM";
// a label without a time never closes.
function slot_has_started(string $label): bool {
    if (!preg_match('/\d{1,2}:\d{2}\s*[AP]M/i', $label, $m)) return false;
    $start = strtotime('today ' . $m[0]);
    return $start !== false && time() >= $start;
}

// Names and quantities on an order, e.g. "Iced Latte ×2"
function order_items(PDO $pdo, array $orderIds): array {
    if (!$orderIds) return [];
    $st = $pdo->prepare("SELECT od.order_id, od.quantity, COALESCE(NULLIF(od.item_name, ''), fi.name, 'Item') AS food_name
                         FROM order_details od LEFT JOIN food_items fi ON fi.id = od.food_item_id
                         WHERE od.order_id IN (" . implode(',', array_fill(0, count($orderIds), '?')) . ") ORDER BY od.id");
    $st->execute(array_values($orderIds));
    $items = [];
    foreach ($st->fetchAll() as $row) {
        $items[(int)$row['order_id']][] = $row['food_name'] . ' ×' . (int)$row['quantity'];
    }
    return $items;
}

// ---------------- LOGIN LIMITS ----------------
define('LOGIN_WINDOW_MINUTES', 15);
define('LOGIN_MAX_PER_ACCOUNT', 5);  // failures for one account from one address
define('LOGIN_MAX_PER_IP', 50);      // for all accounts from one address, counted separately per scope (campus Wi-Fi is shared)
define('LOGIN_LOCKED_MESSAGE', 'Too many failed attempts. Please wait ' . LOGIN_WINDOW_MINUTES . ' minutes and try again.');

// Call before checking a password. The attempt is recorded first, so sending many requests
// at once does not get around the limit. Call clear_login_attempts() when the password is right.
function login_attempt_allowed(PDO $pdo, string $scope, string $account): bool {
    $account = mb_substr($account, 0, 120);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY");
    $pdo->prepare("INSERT INTO login_attempts (scope, account, ip) VALUES (?, ?, ?)")->execute([$scope, $account, $ip]);
    $attemptId = (int)$pdo->lastInsertId();

    $st = $pdo->prepare("SELECT COUNT(*) AS by_ip, COALESCE(SUM(account = ?), 0) AS by_account
                         FROM login_attempts WHERE scope = ? AND ip = ? AND attempted_at > NOW() - INTERVAL " . LOGIN_WINDOW_MINUTES . " MINUTE");
    $st->execute([$account, $scope, $ip]);
    $count = $st->fetch();
    if ((int)$count['by_account'] <= LOGIN_MAX_PER_ACCOUNT && (int)$count['by_ip'] <= LOGIN_MAX_PER_IP) return true;

    // Refused attempts do not extend the wait
    $pdo->prepare("DELETE FROM login_attempts WHERE id = ?")->execute([$attemptId]);
    return false;
}

function clear_login_attempts(PDO $pdo, string $scope, string $account): void {
    $pdo->prepare("DELETE FROM login_attempts WHERE scope = ? AND account = ? AND ip = ?")
        ->execute([$scope, mb_substr($account, 0, 120), $_SERVER['REMOTE_ADDR'] ?? '']);
}

// ---------------- SESSION CHECKS ----------------
// Each account has a session_version that goes up when its password changes.
// A session opened with the old password no longer matches, so it is logged out.
if (!empty($_SESSION['customer_id'])) {
    $st = $pdo->prepare("SELECT session_version FROM customer_rewards WHERE id = ?");
    $st->execute([(int)$_SESSION['customer_id']]);
    $version = $st->fetchColumn();
    if ($version === false || (int)$version !== ($_SESSION['customer_version'] ?? null)) {
        unset($_SESSION['customer_id'], $_SESSION['customer_name'], $_SESSION['customer_email'], $_SESSION['customer_version'], $_SESSION['order_receipt']);
    }
}
if (!empty($_SESSION['admin_logged_in'])) {
    $st = $pdo->prepare("SELECT session_version FROM admins WHERE username = ?");
    $st->execute([(string)($_SESSION['admin_user'] ?? '')]);
    $version = $st->fetchColumn();
    if ($version === false || (int)$version !== ($_SESSION['admin_version'] ?? null)) {
        unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_version']);
    }
}

// ---------------- CSRF PROTECTION ----------------
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function csrf_check(): void {
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('This form has expired. Please go back, refresh the page and try again.');
    }
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}
