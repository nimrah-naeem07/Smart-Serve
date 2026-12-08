<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/includes/customer_actions.php';

// Add at the top of smart_serve/place_order.php right after require_once 'config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_email = trim($_SESSION['customer_email'] ?? '');

    if (!empty($customer_email)) {
        $uncollectedCount = uncollected_orders($pdo, $customer_email);

        if ($uncollectedCount >= MAX_UNCOLLECTED) {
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

$slotId = filter_input(INPUT_POST, 'pickup_slot_id', FILTER_VALIDATE_INT) ?: 0;
$method = (($_POST['payment_method'] ?? 'Cash') === 'Online') ? 'Online' : 'Cash';
$cart = json_decode((string)($_POST['cart_json'] ?? ''), true);

try {
    $order = create_order($pdo, (int)$_SESSION['customer_id'], $slotId, $method, is_array($cart) ? $cart : [], ($_POST['use_rewards'] ?? '') === '1');
} catch (Throwable $e) {
    // Only messages written for customers are shown
    if (!$e instanceof CustomerError) error_log((string)$e);
    $_SESSION['order_error'] = $e instanceof CustomerError ? $e->getMessage() : 'Your order could not be placed. Please try again.';
    header('Location: index.php?open_modal=1');
    exit;
}

$_SESSION['clear_cart'] = true;
$_SESSION['order_receipt'] = $order;
header('Location: ' . BASE_URL . ($method === 'Online' ? '/pay_online.php?token=' . urlencode($order['token']) : '/order_success.php'));
exit;
