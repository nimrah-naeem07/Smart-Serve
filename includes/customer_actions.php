<?php
// What a customer can do, shared by the website and the mobile app's API so both follow the same rules.
// A CustomerError carries a message that is safe to show to the customer.
class CustomerError extends RuntimeException {}

const DEMO_OTP = '123456';
const FEEDBACK_CATEGORIES = ['Food Quality', 'Order Speed', 'Cleanliness', 'Staff Behavior', 'App Portal'];
const MAX_UNCOLLECTED = 4; // ordering is blocked at this many uncollected orders

// ---------------- ACCOUNTS ----------------
function customer_signup(PDO $pdo, string $name, string $email, string $password): array {
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        throw new CustomerError('Please enter your name, valid email, and a password (min 6 chars).');
    }
    if (mb_strlen($name) > 100 || mb_strlen($email) > 120) {
        throw new CustomerError('Please use a name of up to 100 characters and an email of up to 120.');
    }
    if (!login_attempt_allowed($pdo, 'signup', $email)) {
        throw new CustomerError('Too many sign-up attempts. Please wait ' . LOGIN_WINDOW_MINUTES . ' minutes and try again.');
    }
    // Never let a sign-up take over an existing account, even one without a password
    $taken = 'An account with this email already exists. Please log in, or ask cafeteria staff to reset your password.';
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM customer_rewards WHERE email = ?');
    $stmt->execute([$email]);
    if ((int)$stmt->fetchColumn()) throw new CustomerError($taken);

    try {
        $pdo->prepare('INSERT INTO customer_rewards (customer_name, email, password, rewards_points) VALUES (?, ?, ?, 10)')
            ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') throw new CustomerError($taken); // the same sign-up arrived twice
        throw $e;
    }
    return ['id' => (int)$pdo->lastInsertId(), 'customer_name' => $name, 'email' => $email, 'session_version' => 0];
}

function customer_login(PDO $pdo, string $email, string $password): array {
    if (!login_attempt_allowed($pdo, 'customer', $email)) throw new CustomerError(LOGIN_LOCKED_MESSAGE);
    $stmt = $pdo->prepare('SELECT * FROM customer_rewards WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user || empty($user['password']) || !password_verify($password, $user['password'])) {
        throw new CustomerError('Invalid email or password. If you cannot get in, ask cafeteria staff to reset your password.');
    }
    clear_login_attempts($pdo, 'customer', $email);
    return $user;
}

// Returns the new session_version. Every other session and app login stops working.
function change_customer_password(PDO $pdo, array $customer, string $current, string $new): int {
    if (strlen($new) < 6) throw new CustomerError('The new password must be at least 6 characters.');
    if (!login_attempt_allowed($pdo, 'customer', $customer['email'])) throw new CustomerError(LOGIN_LOCKED_MESSAGE);
    if (!password_verify($current, (string)$customer['password'])) throw new CustomerError('Your current password is not correct.');
    clear_login_attempts($pdo, 'customer', $customer['email']);
    $pdo->prepare('UPDATE customer_rewards SET password = ?, session_version = session_version + 1 WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $customer['id']]);
    return (int)$customer['session_version'] + 1;
}

// ---------------- ORDERS ----------------
function uncollected_orders(PDO $pdo, string $email): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM customer_orders WHERE customer_email = ? AND order_status = 'Uncollected'");
    $st->execute([$email]);
    return (int)$st->fetchColumn();
}

// Active slots with 'closed' set to '' (open), 'passed' or 'full today'
function pickup_slots(PDO $pdo): array {
    $slots = $pdo->query("SELECT s.id, s.slot_label, s.capacity <= (SELECT COUNT(*) FROM customer_orders o WHERE o.pickup_slot_id = s.id AND o.created_at >= CURDATE() AND o.order_status <> 'Cancelled') AS is_full FROM pickup_slots s WHERE s.is_active=1 ORDER BY s.id")->fetchAll();
    foreach ($slots as &$slot) {
        $slot['closed'] = slot_has_started($slot['slot_label']) ? 'passed' : ($slot['is_full'] ? 'full today' : '');
    }
    return $slots;
}

// $cart is a list of ['id' => food id, 'qty' => quantity]. Prices always come from the database.
function create_order(PDO $pdo, int $customerId, int $slotId, string $method, array $cart, bool $useRewards): array {
    if ($slotId < 1 || !$cart) throw new CustomerError('Please select a valid pickup slot and add at least one item.');
    if ($method === 'Online' && !DEMO_PAYMENTS) throw new CustomerError('Online payment is not available. Please choose cash at pickup.');

    $pdo->beginTransaction();
    try {
        // Lock the customer and the slot before counting, so parallel orders cannot slip past the limits
        $st = $pdo->prepare('SELECT id, customer_name, email, rewards_points FROM customer_rewards WHERE id = ? FOR UPDATE');
        $st->execute([$customerId]);
        $customer = $st->fetch();
        if (!$customer) throw new CustomerError('Customer account not found. Please log in again.');

        $st = $pdo->prepare('SELECT capacity, slot_label FROM pickup_slots WHERE id=? AND is_active=1 FOR UPDATE');
        $st->execute([$slotId]);
        $slot = $st->fetch();
        if (!$slot) throw new CustomerError('Please choose a valid pickup slot.');
        if (slot_has_started($slot['slot_label'])) throw new CustomerError('That pickup time has passed for today. Please choose a later one.');

        // Nothing may be counted before this point: MySQL's first plain SELECT fixes what this transaction
        // sees, and a count taken before the locks would miss orders that were just placed.
        if (uncollected_orders($pdo, $customer['email']) >= MAX_UNCOLLECTED) {
            throw new CustomerError('You have not picked up your order ' . MAX_UNCOLLECTED . ' times. Under the food waste policy, your ordering access has been blocked.');
        }

        $st = $pdo->prepare("SELECT COUNT(*) FROM customer_orders WHERE pickup_slot_id = ? AND created_at >= CURDATE() AND order_status <> 'Cancelled'");
        $st->execute([$slotId]);
        if ((int)$st->fetchColumn() >= (int)$slot['capacity']) {
            throw new CustomerError('That pickup slot is full for today. Please choose another one.');
        }

        $st = $pdo->prepare("SELECT COUNT(DISTINCT o.id) AS orders, COALESCE(SUM(d.quantity), 0) AS items
                             FROM customer_orders o LEFT JOIN order_details d ON d.order_id = o.id
                             WHERE o.customer_reward_id = ? AND o.order_status IN ('Pending','Preparing','Ready')");
        $st->execute([$customerId]);
        $open = $st->fetch();
        if ((int)$open['orders'] >= MAX_OPEN_ORDERS) {
            throw new CustomerError('You already have ' . MAX_OPEN_ORDERS . ' open orders. Please collect or cancel one first.');
        }

        // Combine repeated lines first, so stock is checked against the full quantity of each item
        $quantities = [];
        foreach ($cart as $line) {
            if (!is_array($line) || !is_scalar($line['id'] ?? 0) || !is_scalar($line['qty'] ?? 0)) continue;
            $id = (int)($line['id'] ?? 0);
            $qty = min(MAX_OPEN_ITEMS + 1, (int)($line['qty'] ?? 0));
            if ($id < 1 || $qty < 1) continue;
            $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
        }
        if (!$quantities) throw new CustomerError('Your cart is empty.');
        if (array_sum($quantities) + (int)$open['items'] > MAX_OPEN_ITEMS) {
            throw new CustomerError('You can have up to ' . MAX_OPEN_ITEMS . ' items on order at a time, including orders you have not collected yet.');
        }

        ksort($quantities);
        $lines = [];
        $original = 0;
        $food = $pdo->prepare('SELECT name, price, stock_qty, is_available FROM food_items WHERE id=? FOR UPDATE');
        foreach ($quantities as $id => $qty) {
            $food->execute([$id]);
            $item = $food->fetch();
            if (!$item || !(int)$item['is_available']) throw new CustomerError('An item is no longer available. Please refresh the menu.');
            if ((int)$item['stock_qty'] < $qty) throw new CustomerError('Not enough stock for ' . $item['name'] . '. Please update your cart.');
            $subtotal = (float)$item['price'] * $qty;
            $original += $subtotal;
            $lines[] = [$id, $item['name'], $qty, (float)$item['price'], $subtotal];
        }

        $discount = 0;
        $pointsUsed = 0;
        if ($useRewards) {
            if ((int)$customer['rewards_points'] < REWARD_POINTS_COST) {
                throw new CustomerError('You do not have enough reward points (minimum ' . REWARD_POINTS_COST . ' required).');
            }
            $pointsUsed = REWARD_POINTS_COST;
            $discount = min(REWARD_DISCOUNT, $original);
            $pdo->prepare('UPDATE customer_rewards SET rewards_points = rewards_points - ? WHERE id = ?')->execute([$pointsUsed, $customerId]);
        }
        $total = $original - $discount;
        // Points for regular orders are added when the order is completed (see award_order_points)

        $token = 'SS' . strtoupper(bin2hex(random_bytes(5)));
        $pdo->prepare("INSERT INTO customer_orders (customer_reward_id, customer_name, customer_email, token_code, pickup_slot_id, total_amount, discount_amount, points_used, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,'Pending')")
            ->execute([$customerId, $customer['customer_name'], $customer['email'], $token, $slotId, $total, $discount, $pointsUsed, $method]);
        $orderId = (int)$pdo->lastInsertId();

        $detail = $pdo->prepare('INSERT INTO order_details (order_id,food_item_id,item_name,quantity,unit_price,subtotal) VALUES (?,?,?,?,?,?)');
        $sell = $pdo->prepare('UPDATE food_items SET stock_qty=stock_qty-? WHERE id=?');
        foreach ($lines as $line) {
            $detail->execute([$orderId, ...$line]);
            $sell->execute([$line[2], $line[0]]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return ['id' => $orderId, 'name' => $customer['customer_name'], 'token' => $token, 'total' => $total, 'original' => $original, 'discount' => $discount, 'meth' => $method];
}

// Only the owner can cancel, and only while the order is pending. Returns the order's token.
function cancel_customer_order(PDO $pdo, int $orderId, int $customerId): string {
    $pdo->beginTransaction();
    try {
        // Lock the row so a repeated request cannot restore the stock twice
        $st = $pdo->prepare('SELECT order_status, token_code FROM customer_orders WHERE id = ? AND customer_reward_id = ? FOR UPDATE');
        $st->execute([$orderId, $customerId]);
        $order = $st->fetch();
        if (!$order || $order['order_status'] !== 'Pending') {
            throw new CustomerError('This order could not be cancelled. Log in with the account that placed it; only pending orders can be cancelled.');
        }
        $pdo->prepare("UPDATE customer_orders SET order_status = 'Cancelled' WHERE id = ?")->execute([$orderId]);
        refund_order($pdo, $orderId, 'Pending');
        reverse_order_points($pdo, $orderId);
        restore_order_stock($pdo, $orderId);
        $pdo->commit();
        return $order['token_code'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// Simulated payment: marks the order as paid without taking money. $reference must not hold full card details.
function record_demo_payment(PDO $pdo, int $orderId, int $customerId, string $provider, string $reference): void {
    if (!DEMO_PAYMENTS) throw new CustomerError('Online payment is not available. Please pay at pickup.');
    $like = $provider === 'Card' ? '%' : '%' . substr($provider, 0, 4) . '%';
    $st = $pdo->prepare('SELECT id FROM payment_accounts WHERE is_active = 1 ORDER BY provider_name LIKE ? DESC, id LIMIT 1');
    $st->execute([$like]);
    $accountId = $st->fetchColumn() ?: null;

    $pdo->beginTransaction();
    try {
        // Checked with the order locked: it may have been paid or cancelled since the page loaded
        $st = $pdo->prepare("SELECT total_amount FROM customer_orders WHERE id = ? AND customer_reward_id = ? AND payment_method = 'Online'
                             AND order_status <> 'Cancelled' AND payment_status IN ('Pending','Failed') FOR UPDATE");
        $st->execute([$orderId, $customerId]);
        $total = $st->fetchColumn();
        if ($total === false) throw new CustomerError('Payment failed. Please refresh the page to see the latest order status.');
        $pdo->prepare("INSERT INTO payments (order_id, account_id, amount, transaction_ref, proof_path, status, verified_at, verified_by)
                       VALUES (?,?,?,?,?, 'Verified', NOW(), 'Demo Gateway')")
            ->execute([$orderId, $accountId, $total, 'DEMO' . strtoupper(bin2hex(random_bytes(5))), $reference]);
        $pdo->prepare("UPDATE customer_orders SET payment_status = 'Paid' WHERE id = ?")->execute([$orderId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// Returns e.g. "JazzCash 0300*****67"
function wallet_reference(string $provider, string $mobile): string {
    $mobile = preg_replace('/\D/', '', $mobile);
    if (!preg_match('/^03\d{9}$/', $mobile)) throw new CustomerError('Enter a valid mobile number (03XXXXXXXXX).');
    return $provider . ' ' . substr($mobile, 0, 4) . '*****' . substr($mobile, -2);
}

// ---------------- REVIEWS ----------------
// Only completed orders can be reviewed, once each
function reviewable_orders(PDO $pdo, int $customerId): array {
    $st = $pdo->prepare("SELECT o.id, o.token_code, o.created_at FROM customer_orders o
                         WHERE o.customer_reward_id = ? AND o.order_status = 'Completed'
                           AND NOT EXISTS (SELECT 1 FROM feedback f WHERE f.order_id = o.id)
                         ORDER BY o.id DESC LIMIT 50");
    $st->execute([$customerId]);
    return $st->fetchAll();
}

function save_review(PDO $pdo, int $customerId, string $name, int $orderId, string $category, int $rating, string $comments): void {
    if (!in_array($orderId, array_map('intval', array_column(reviewable_orders($pdo, $customerId), 'id')), true)) {
        throw new CustomerError('Please choose a completed order that you have not reviewed yet.');
    }
    if (!in_array($category, FEEDBACK_CATEGORIES, true)) throw new CustomerError('Please choose what your feedback is about.');
    if ($rating < 1 || $rating > 5) throw new CustomerError('Please select a star rating between 1 and 5.');
    if ($comments === '') throw new CustomerError('Please enter your detailed feedback.');
    $pdo->prepare('INSERT INTO feedback (customer_id, order_id, customer_name, rating, comments, likes, dislikes) VALUES (?, ?, ?, ?, ?, 0, 0)')
        ->execute([$customerId, $orderId, $name, $rating, "[$category] " . mb_substr($comments, 0, 300)]);
}
