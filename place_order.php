<?php
require __DIR__ . '/config.php';

// Add at the top of smart_serve/place_order.php right after require_once 'config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_email = trim($_SESSION['customer_email'] ?? '');

    if (!empty($customer_email)) {
        $strikeStmt = $pdo->prepare("SELECT COUNT(*) FROM customer_orders WHERE customer_email = ? AND order_status = 'Uncollected'");
        $strikeStmt->execute([$customer_email]);
        $uncollectedCount = (int)$strikeStmt->fetchColumn();

        if ($uncollectedCount >= 4) {
            die("<!DOCTYPE html>
                 <html lang='en'>
                 <head>
                     <meta charset='UTF-8'>
                     <meta name='viewport' content='width=device-width, initial-scale=1'>
                     <title>Account Restricted | Smart Serve</title>
                     <link rel='preconnect' href='https://fonts.googleapis.com'>
                     <link href='https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap' rel='stylesheet'>
                     <style>
                         body {
                             font-family: 'DM Sans', sans-serif;
                             background-color: #fffcf9;
                             color: #2d3748;
                             display: flex;
                             align-items: center;
                             justify-content: center;
                             min-height: 100vh;
                             margin: 0;
                         }
                         .restriction-card {
                             background: #fffaf4;
                             border: 1px solid #fbd38daa;
                             border-radius: 16px;
                             padding: 40px 35px;
                             max-width: 480px;
                             width: 90%;
                             text-align: center;
                             box-shadow: 0 10px 25px rgba(255, 107, 0, 0.06);
                         }
                         .restriction-card h2 {
                             color: #c22727;
                             font-size: 1.6rem;
                             font-weight: 800;
                             margin-top: 0;
                             margin-bottom: 16px;
                             letter-spacing: -0.5px;
                         }
                         .restriction-card p {
                             color: #4a5568;
                             font-size: 0.95rem;
                             line-height: 1.6;
                             font-weight: 500;
                             margin-bottom: 25px;
                         }
                         .btn-home {
                             background: linear-gradient(135deg, #b84500 0%, #c74e00 100%);
                             color: #fff;
                             padding: 13px 28px;
                             border-radius: 10px;
                             font-weight: 800;
                             font-size: 0.95rem;
                             text-decoration: none;
                             display: inline-block;
                             box-shadow: 0 4px 15px rgba(255, 107, 0, 0.3);
                             transition: transform 0.2s, box-shadow 0.2s;
                         }
                         .btn-home:hover {
                             transform: translateY(-2px);
                             box-shadow: 0 6px 20px rgba(255, 107, 0, 0.4);
                         }
                     </style>
                 </head>
                 <body>
                     <div class='restriction-card'>
                         <h2>🚫 Account Restricted</h2>
                         <p>You have not picked up your order 4 times. Under the food waste policy, your ordering access has been blocked.</p>
                         <a href='index.php' class='btn-home'>Back to Home ↗</a>
                     </div>
                 </body>
                 </html>");
        }
    }
}


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// Enforce logged-in customer session
if (!isset($_SESSION['customer_id'])) {
    header('Location: ' . BASE_URL . '/customer_auth.php?redirect=' . urlencode(BASE_URL . '/index.php#menu'));
    exit;
}

csrf_check();

$name = trim((string)($_SESSION['customer_name'] ?? ''));
$email = trim((string)($_SESSION['customer_email'] ?? ''));
$slotId = filter_input(INPUT_POST, 'pickup_slot_id', FILTER_VALIDATE_INT);
$method = (($_POST['payment_method'] ?? 'Cash') === 'Online') ? 'Online' : 'Cash';
$cart = json_decode((string)($_POST['cart_json'] ?? ''), true);

try {
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$slotId || !is_array($cart) || !$cart) {
        throw new RuntimeException('Please select a valid pickup slot and add at least one item.');
    }
    if ($method === 'Online' && !DEMO_PAYMENTS) {
        throw new RuntimeException('Online payment is not available. Please choose cash at pickup.');
    }
    $pdo->beginTransaction();

    // Lock the customer and the slot before counting, so parallel orders cannot slip past the limits
    $checkStmt = $pdo->prepare("SELECT id, rewards_points FROM customer_rewards WHERE id = ? FOR UPDATE");
    $checkStmt->execute([(int)$_SESSION['customer_id']]);
    $customerReward = $checkStmt->fetch();
    if (!$customerReward) {
        throw new RuntimeException('Customer account not found. Please log in again.');
    }
    $customerRewardId = (int)$customerReward['id'];

    $slotStmt = $pdo->prepare('SELECT capacity, slot_label FROM pickup_slots WHERE id=? AND is_active=1 FOR UPDATE');
    $slotStmt->execute([$slotId]);
    $slot = $slotStmt->fetch();
    if (!$slot) throw new RuntimeException('Please choose a valid pickup slot.');
    if (slot_has_started($slot['slot_label'])) throw new RuntimeException('That pickup time has passed for today. Please choose a later one.');

    $slotCount = $pdo->prepare("SELECT COUNT(*) FROM customer_orders WHERE pickup_slot_id = ? AND created_at >= CURDATE() AND order_status <> 'Cancelled'");
    $slotCount->execute([$slotId]);
    if ((int)$slotCount->fetchColumn() >= (int)$slot['capacity']) {
        throw new RuntimeException('That pickup slot is full for today. Please choose another one.');
    }

    $openStmt = $pdo->prepare("SELECT COUNT(DISTINCT o.id) AS orders, COALESCE(SUM(d.quantity), 0) AS items
                               FROM customer_orders o LEFT JOIN order_details d ON d.order_id = o.id
                               WHERE o.customer_reward_id = ? AND o.order_status IN ('Pending','Preparing','Ready')");
    $openStmt->execute([$customerRewardId]);
    $open = $openStmt->fetch();
    if ((int)$open['orders'] >= MAX_OPEN_ORDERS) {
        throw new RuntimeException('You already have ' . MAX_OPEN_ORDERS . ' open orders. Please collect or cancel one first.');
    }

    $cleanItems = [];
    $total = 0;
    // Combine repeated lines first, so stock is checked against the full quantity of each item
    $quantities = [];
    foreach ($cart as $line) {
        if (!is_array($line)) continue;
        $id = (int)($line['id'] ?? 0);
        $qty = min(MAX_OPEN_ITEMS + 1, (int)($line['qty'] ?? 0));
        if ($id < 1 || $qty < 1) continue;
        $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
    }
    if (array_sum($quantities) + (int)$open['items'] > MAX_OPEN_ITEMS) {
        throw new RuntimeException('You can have up to ' . MAX_OPEN_ITEMS . ' items on order at a time, including orders you have not collected yet.');
    }
    ksort($quantities);
    foreach ($quantities as $id => $qty) {
        $stmt = $pdo->prepare('SELECT id,name,price,stock_qty,is_available FROM food_items WHERE id=? FOR UPDATE');
        $stmt->execute([$id]);
        $item = $stmt->fetch();
        if (!$item || !(int)$item['is_available']) throw new RuntimeException('An item is no longer available. Please refresh the menu.');
        if ((int)$item['stock_qty'] < $qty) throw new RuntimeException('Not enough stock for ' . $item['name'] . '. Please update your cart.');
        $subtotal = (float)$item['price'] * $qty;
        $total += $subtotal;
        $cleanItems[] = ['id'=>$id, 'name'=>$item['name'], 'qty'=>$qty, 'price'=>(float)$item['price'], 'subtotal'=>$subtotal];
    }
    if (!$cleanItems) throw new RuntimeException('Your cart is empty.');
    
    $token = 'SS' . strtoupper(bin2hex(random_bytes(5)));
    $paymentStatus = 'Pending';
    
    // --- CUSTOMER REWARDS TABLE INTEGRATION ---
    $useRewards = isset($_POST['use_rewards']) && $_POST['use_rewards'] == '1';

    $original = $total;
    $discount = 0;
    $pointsUsed = 0;
    if ($useRewards) {
        if ((int)$customerReward['rewards_points'] < REWARD_POINTS_COST) {
            throw new RuntimeException('You do not have enough reward points (minimum ' . REWARD_POINTS_COST . ' required).');
        }
        $pointsUsed = REWARD_POINTS_COST;
        $discount = min(REWARD_DISCOUNT, $total);
        $total -= $discount;

        $deductStmt = $pdo->prepare("UPDATE customer_rewards SET rewards_points = rewards_points - ? WHERE id = ?");
        $deductStmt->execute([$pointsUsed, $customerRewardId]);
    }
    // Points for regular orders are added when the order is completed (see award_order_points)

    // Insert order linking customer_reward_id
    $stmt = $pdo->prepare('INSERT INTO customer_orders (customer_reward_id, customer_name, customer_email, token_code, pickup_slot_id, total_amount, discount_amount, points_used, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$customerRewardId, $name, $email, $token, $slotId, $total, $discount, $pointsUsed, $method, $paymentStatus]);
    $orderId = (int)$pdo->lastInsertId();

    foreach ($cleanItems as $line) {
        $stmt = $pdo->prepare('INSERT INTO order_details (order_id,food_item_id,item_name,quantity,unit_price,subtotal) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$orderId,$line['id'],$line['name'],$line['qty'],$line['price'],$line['subtotal']]);
        
        $stmt = $pdo->prepare('UPDATE food_items SET stock_qty=stock_qty-? WHERE id=?');
        $stmt->execute([$line['qty'],$line['id']]);
    }

    $pdo->commit();
    
    $_SESSION['clear_cart'] = true;
    $_SESSION['order_receipt'] = ['id'=>$orderId,'name'=>$name,'token'=>$token,'total'=>$total,'original'=>$original,'discount'=>$discount,'meth'=>$method];
   if ($method === 'Online') {
    header('Location: ' . BASE_URL . '/pay_online.php?token=' . urlencode($token));
    exit();
}
    header('Location: ' . BASE_URL . '/order_success.php');
    exit();

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // Only messages written for customers are shown (PDOException is also a RuntimeException)
    if ($e instanceof RuntimeException && !($e instanceof PDOException)) {
        $_SESSION['order_error'] = $e->getMessage();
    } else {
        error_log((string)$e);
        $_SESSION['order_error'] = 'Your order could not be placed. Please try again.';
    }
    header('Location: index.php?open_modal=1');
    exit;
}