<?php
require __DIR__ . '/config.php';

// Add at the top of smart_serve/place_order.php right after require_once 'config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_email = trim($_POST['customer_email'] ?? $_SESSION['customer_email'] ?? '');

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
                             color: #e53e3e;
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
                             background: linear-gradient(135deg, #ff6b00 0%, #ff8e3c 100%);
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

$name = trim((string)($_SESSION['customer_name'] ?? ''));
$email = trim((string)($_SESSION['customer_email'] ?? ''));
$slotId = filter_input(INPUT_POST, 'pickup_slot_id', FILTER_VALIDATE_INT);
$method = (($_POST['payment_method'] ?? 'Cash') === 'Online') ? 'Online' : 'Cash';
$cart = json_decode((string)($_POST['cart_json'] ?? ''), true);

try {
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$slotId || !is_array($cart) || !$cart) {
        throw new RuntimeException('Please select a valid pickup slot and add at least one item.');
    }
    $slotStmt = $pdo->prepare('SELECT id FROM pickup_slots WHERE id=? AND is_active=1');
    $slotStmt->execute([$slotId]);
    if (!$slotStmt->fetch()) throw new RuntimeException('Please choose a valid pickup slot.');

    $pdo->beginTransaction();
    $cleanItems = [];
    $total = 0;
    foreach ($cart as $line) {
        $id = (int)($line['id'] ?? 0);
        $qty = max(0, min(20, (int)($line['qty'] ?? 0)));
        if ($id < 1 || $qty < 1) continue;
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
    
    $token = 'SS' . strtoupper(bin2hex(random_bytes(3)));
    $paymentStatus = 'Pending';
    
    // --- CUSTOMER REWARDS TABLE INTEGRATION ---
    $useRewards = isset($_POST['use_rewards']) && $_POST['use_rewards'] == '1';

    $checkStmt = $pdo->prepare("SELECT id, rewards_points FROM customer_rewards WHERE id = ?");
    $checkStmt->execute([(int)$_SESSION['customer_id']]);
    $customerReward = $checkStmt->fetch();

    if (!$customerReward) {
        throw new RuntimeException('Customer account not found. Please log in again.');
    }

    $customerRewardId = (int)$customerReward['id'];

    if ($useRewards) {
        if ($customerReward['rewards_points'] < 50) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['order_error'] = 'You do not have enough reward points (minimum 50 required).';
            header('Location: index.php');
            exit;
        }
        
        // Deduct points
        $deductStmt = $pdo->prepare("UPDATE customer_rewards SET rewards_points = rewards_points - 50 WHERE id = ?");
        $deductStmt->execute([$customerRewardId]);
    } else {
        // Earn points on regular order
        $rewardStmt = $pdo->prepare("UPDATE customer_rewards SET rewards_points = rewards_points + 10 WHERE id = ?");
        $rewardStmt->execute([$customerRewardId]);
    }

    // Insert order linking customer_reward_id
    $stmt = $pdo->prepare('INSERT INTO customer_orders (customer_reward_id, customer_name, customer_email, token_code, pickup_slot_id, total_amount, payment_method, payment_status) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([$customerRewardId, $name, $email, $token, $slotId, $total, $method, $paymentStatus]);
    $orderId = (int)$pdo->lastInsertId();

    foreach ($cleanItems as $line) {
        $stmt = $pdo->prepare('INSERT INTO order_details (order_id,food_item_id,item_name,quantity,unit_price,subtotal) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$orderId,$line['id'],$line['name'],$line['qty'],$line['price'],$line['subtotal']]);
        
        $stmt = $pdo->prepare('UPDATE food_items SET stock_qty=stock_qty-? WHERE id=?');
        $stmt->execute([$line['qty'],$line['id']]);
    }

    $pdo->commit();
    
    $discount_val = $useRewards ? 50 : 0;
    $original_val = $total + $discount_val;

    $_SESSION['order_receipt'] = ['id'=>$orderId,'name'=>$name,'token'=>$token,'total'=>$total,'meth'=>$method];
   if ($method === 'Online') {
    header('Location: ' . BASE_URL . '/pay_online.php?token=' . urlencode($token));
    exit();
}
    header('Location: ' . BASE_URL . '/order_success.php?total=' . $total . '&original=' . $original_val . '&discount=' . $discount_val);
    exit();

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['order_error'] = $e->getMessage();
    header('Location: index.php');
    exit;
}