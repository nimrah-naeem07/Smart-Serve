<?php
// JSON API for the mobile app: api/index.php?action=...
// The app logs in once and then sends "Authorization: Bearer <token>". Cookies are never used here,
// so another website cannot act for a logged-in customer.
define('SMART_SERVE_API', true);
require dirname(__DIR__) . '/config.php';
require dirname(__DIR__) . '/includes/customer_actions.php';

const API_TOKEN_DAYS = 60;

function respond(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    exit(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
}

set_exception_handler(function (Throwable $e): void {
    if ($e instanceof CustomerError) respond(['error' => $e->getMessage()], 422);
    error_log((string)$e);
    respond(['error' => 'Something went wrong. Please try again.'], 500);
});

// Only a hash is stored, so a copy of the database cannot be used to log in
function issue_token(PDO $pdo, array $customer): string {
    $token = bin2hex(random_bytes(32));
    $pdo->exec('DELETE FROM api_tokens WHERE expires_at < NOW()');
    $pdo->prepare('INSERT INTO api_tokens (customer_id, token_hash, session_version, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ' . API_TOKEN_DAYS . ' DAY)')
        ->execute([$customer['id'], hash('sha256', $token), $customer['session_version']]);
    return $token;
}

function sent_token(): string {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    return preg_match('/^Bearer ([a-f0-9]{64})$/D', $header, $m) ? $m[1] : '';
}

function current_customer(PDO $pdo): array {
    $st = $pdo->prepare('SELECT c.* FROM api_tokens t JOIN customer_rewards c ON c.id = t.customer_id AND c.session_version = t.session_version
                         WHERE t.token_hash = ? AND t.expires_at > NOW()');
    $st->execute([hash('sha256', sent_token())]);
    return $st->fetch() ?: respond(['error' => 'Please log in again.'], 401);
}

function customer_json(PDO $pdo, array $customer): array {
    $st = $pdo->prepare('SELECT id, customer_name, email, rewards_points FROM customer_rewards WHERE id = ?');
    $st->execute([$customer['id']]);
    $row = $st->fetch();
    return ['id' => (int)$row['id'], 'name' => $row['customer_name'], 'email' => $row['email'],
            'points' => (int)$row['rewards_points'], 'uncollected' => uncollected_orders($pdo, $row['email'])];
}

function orders_json(PDO $pdo, int $customerId): array {
    $st = $pdo->prepare('SELECT o.*, s.slot_label, EXISTS (SELECT 1 FROM feedback f WHERE f.order_id = o.id) AS reviewed
                         FROM customer_orders o LEFT JOIN pickup_slots s ON s.id = o.pickup_slot_id
                         WHERE o.customer_reward_id = ? ORDER BY o.id DESC LIMIT 100');
    $st->execute([$customerId]);
    $orders = $st->fetchAll();
    $items = order_items($pdo, array_column($orders, 'id'));
    return array_map(fn($o) => [
        'id' => (int)$o['id'],
        'token' => $o['token_code'],
        'status' => $o['order_status'],
        'slot' => $o['slot_label'] ?? 'Standard',
        'items' => $items[(int)$o['id']] ?? [],
        'total' => (float)$o['total_amount'],
        'discount' => (float)$o['discount_amount'],
        'refund' => (float)$o['refund_amount'],
        'payment_method' => $o['payment_method'],
        'payment_status' => $o['payment_status'],
        'created_at' => date('c', strtotime($o['created_at'])),
        'can_cancel' => $o['order_status'] === 'Pending',
        'can_pay' => DEMO_PAYMENTS && $o['payment_method'] === 'Online' && $o['order_status'] !== 'Cancelled' && in_array($o['payment_status'], ['Pending', 'Failed'], true),
        'can_review' => $o['order_status'] === 'Completed' && !(int)$o['reviewed'],
    ], $orders);
}

$routes = [
    'menu' => 'GET', 'me' => 'GET', 'orders' => 'GET',
    'signup' => 'POST', 'login' => 'POST', 'logout' => 'POST', 'password' => 'POST',
    'order' => 'POST', 'cancel' => 'POST', 'pay' => 'POST', 'review' => 'POST',
];
$action = $_GET['action'] ?? '';
if (!isset($routes[$action])) respond(['error' => 'Not found.'], 404);
if ($_SERVER['REQUEST_METHOD'] !== $routes[$action]) {
    header('Allow: ' . $routes[$action]);
    respond(['error' => 'Method not allowed.'], 405);
}

$body = [];
if ($routes[$action] === 'POST') {
    $body = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
    if (!is_array($body)) respond(['error' => 'Invalid request.'], 400);
}
$text = fn(string $key): string => is_string($body[$key] ?? null) ? $body[$key] : '';
$int = fn(string $key): int => is_int($body[$key] ?? null) ? $body[$key] : 0;

if ($action === 'menu') {
    $items = $pdo->query('SELECT f.id, f.name, f.description, f.price, f.stock_qty, f.image_url, c.name AS category FROM food_items f LEFT JOIN categories c ON c.id = f.category_id WHERE f.is_available = 1 ORDER BY f.id DESC')->fetchAll();
    respond([
        'items' => array_map(fn($i) => ['id' => (int)$i['id'], 'name' => $i['name'], 'description' => $i['description'] ?? '', 'price' => (float)$i['price'],
                                        'stock' => min(MAX_OPEN_ITEMS, max(0, (int)$i['stock_qty'])), 'image' => $i['image_url'] ?? '', 'category' => $i['category'] ?? 'Other'], $items),
        'slots' => array_map(fn($s) => ['id' => (int)$s['id'], 'label' => $s['slot_label'], 'closed' => $s['closed']], pickup_slots($pdo)),
        'online_payment' => DEMO_PAYMENTS,
        'reward' => ['cost' => REWARD_POINTS_COST, 'discount' => REWARD_DISCOUNT],
        'review_categories' => FEEDBACK_CATEGORIES,
    ]);
}

if ($action === 'signup' || $action === 'login') {
    $customer = $action === 'signup'
        ? customer_signup($pdo, trim($text('name')), trim($text('email')), $text('password'))
        : customer_login($pdo, trim($text('email')), $text('password'));
    respond(['token' => issue_token($pdo, $customer), 'customer' => customer_json($pdo, $customer)]);
}

// Everything below needs a logged-in customer
$customer = current_customer($pdo);
$customerId = (int)$customer['id'];

switch ($action) {
    case 'me':
        respond(['customer' => customer_json($pdo, $customer)]);
    case 'orders':
        respond(['orders' => orders_json($pdo, $customerId)]);
    case 'logout':
        $pdo->prepare('DELETE FROM api_tokens WHERE token_hash = ?')->execute([hash('sha256', sent_token())]);
        respond(['ok' => true]);
    case 'password':
        $customer['session_version'] = change_customer_password($pdo, $customer, $text('current_password'), $text('new_password'));
        $pdo->prepare('DELETE FROM api_tokens WHERE customer_id = ?')->execute([$customerId]);
        respond(['token' => issue_token($pdo, $customer)]);
    case 'order':
        $cart = is_array($body['cart'] ?? null) ? $body['cart'] : [];
        $order = create_order($pdo, $customerId, $int('slot_id'), $text('payment_method') === 'Online' ? 'Online' : 'Cash', $cart, ($body['use_rewards'] ?? false) === true);
        respond(['order_id' => $order['id'], 'token' => $order['token'], 'total' => $order['total']]);
    case 'cancel':
        cancel_customer_order($pdo, $int('order_id'), $customerId);
        respond(['ok' => true]);
    case 'pay':
        $provider = $text('provider');
        if (!in_array($provider, ['JazzCash', 'Easypaisa'], true)) throw new CustomerError('Please select a payment method.');
        $reference = wallet_reference($provider, $text('mobile'));
        if ($text('otp') !== DEMO_OTP) throw new CustomerError('Wrong OTP. Please try again.');
        record_demo_payment($pdo, $int('order_id'), $customerId, $provider, $reference);
        respond(['ok' => true]);
    case 'review':
        save_review($pdo, $customerId, $customer['customer_name'], $int('order_id'), $text('category'), $int('rating'), trim($text('comments')));
        respond(['ok' => true]);
}
