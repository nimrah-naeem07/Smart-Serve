<?php
require_once __DIR__ . '/config.php';


if (!isset($_SESSION['customer_id'])) {
    header('Location: customer_auth.php');
    exit;
}

$email = $_SESSION['customer_email'];

$stmt = $pdo->prepare("SELECT * FROM customer_rewards WHERE id = ?");
$stmt->execute([$_SESSION['customer_id']]);
$customer = $stmt->fetch(PDO::FETCH_ASSOC);

$passwordError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $newPassword = (string)($_POST['new_password'] ?? '');
    if (strlen($newPassword) < 6) {
        $passwordError = 'The new password must be at least 6 characters.';
    } elseif (!login_attempt_allowed($pdo, 'customer', $email)) {
        $passwordError = LOGIN_LOCKED_MESSAGE;
    } elseif (!password_verify((string)($_POST['current_password'] ?? ''), (string)$customer['password'])) {
        $passwordError = 'Your current password is not correct.';
    } else {
        clear_login_attempts($pdo, 'customer', $email);
        $pdo->prepare("UPDATE customer_rewards SET password = ?, session_version = session_version + 1 WHERE id = ?")
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $_SESSION['customer_id']]);
        // Other devices are logged out; this one stays logged in
        session_regenerate_id(true);
        $_SESSION['customer_version'] = (int)$customer['session_version'] + 1;
        $_SESSION['toast_message'] = 'Password changed successfully!';
        $_SESSION['toast_type'] = 'success';
        header('Location: customer_dashboard.php');
        exit;
    }
}

$orderStmt = $pdo->prepare("
    SELECT o.*, p.slot_label 
    FROM customer_orders o 
    LEFT JOIN pickup_slots p ON o.pickup_slot_id = p.id 
    WHERE o.customer_email = ? 
    ORDER BY o.created_at DESC
");
$orderStmt->execute([$email]);
$orders = $orderStmt->fetchAll(PDO::FETCH_ASSOC);

$orderItems = order_items($pdo, array_column($orders, 'id'));

$activeOrders = array_filter($orders, fn($o) => $o['order_status'] !== 'Cancelled');
$totalSpent = array_sum(array_column($activeOrders, 'total_amount'));
$isLoggedIn = isset($_SESSION['customer_id']);
$customerName = $_SESSION['customer_name'] ?? '';
$loggedInName = $_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account — Smart Serve</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/footer.css">
    <style>
        .portal-wrap {
            width: min(1100px, calc(100% - 36px));
            margin: 40px auto 80px;
        }
        .welcome-banner {
            background: linear-gradient(125deg, #171717 0%, #261d17 100%);
            color: #fff;
            border-radius: 26px;
            padding: 36px 40px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            position: relative;
            overflow: hidden;
            animation: slideUp 0.5s ease both;
        }
        .welcome-banner::after {
            content: "";
            position: absolute;
            right: -60px;
            top: -60px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(244,119,33,0.35), transparent 70%);
        }
        .welcome-banner h1 {
            font: 800 clamp(28px, 4vw, 40px)/1.1 'Manrope', sans-serif;
            letter-spacing: -1.5px;
            margin: 8px 0;
        }
        .welcome-banner p { color: #b8b4ad; font-size: 13px; margin: 0; }
        .portal-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin: 24px 0 34px;
        }
        .p-stat-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 24px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            animation: slideUp 0.5s ease both;
        }
        .p-stat-card:nth-child(2) { animation-delay: 0.1s; }
        .p-stat-card:nth-child(3) { animation-delay: 0.2s; }
        .p-stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 16px 35px rgba(23,23,23,0.06);
        }
        .p-stat-card span { font-size: 11px; font-weight: 700; color: #69655e; text-transform: uppercase; letter-spacing: 1px; }
        .p-stat-card strong { display: block; font: 800 32px 'Manrope', sans-serif; margin: 10px 0 4px; letter-spacing: -1px; }
        .p-stat-card small { font-size: 11px; color: #b34200; font-weight: 700; }

        .orders-grid { display: grid; gap: 14px; }
        .order-row-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 20px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            transition: border-color 0.25s, transform 0.25s;
            animation: slideUp 0.55s ease both;
        }
        .order-row-card:hover {
            border-color: #f2c6a5;
            transform: translateX(4px);
        }
        .token-badge {
            background: #171717;
            color:var(--orange);
            font: 800 15px 'Manrope', sans-serif;
            letter-spacing: 1.5px;
            padding: 10px 14px;
            border-radius: 12px;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(18px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @media (max-width: 720px) {
            .welcome-banner { flex-direction: column; align-items: flex-start; padding: 28px 24px; }
            .portal-stats { grid-template-columns: 1fr; }
            .order-row-card { flex-direction: column; align-items: flex-start; }
        }
        .nav-links a:not(.btn-primary):hover {
    color: #b34200 !important;
    transform: translateY(-1px);
    transition: color 0.25s ease, transform 0.25s ease;
}

/* Keep the primary button text clean and readable on hover */
.nav-links a.btn-primary:hover {
    color: #ffffff !important;
    opacity: 0.9;
    transform: translateY(-1px);
    transition: opacity 0.25s ease, transform 0.25s ease;
}
    </style>
</head>
<body>

<header class="site-header" style="background: #fff8f2 !important; border-bottom: 1px solid rgba(0, 0, 0, 0.05) !important; padding: 18px 40px !important; display: flex !important; justify-content: space-between !important; align-items: center !important; position: sticky !important; top: 0 !important; z-index: 1000 !important; box-shadow: 0 2px 10px rgba(0,0,0,0.02) !important;">
  <a class="brand" href="<?= BASE_URL ?>/index.php" style="display: flex !important; align-items: center !important; text-decoration: none !important;">
    <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="Smart Serve Logo" style="height: 60px; width: auto;">
  </a>
  <link rel="icon" href="<?= BASE_URL ?>/assets/images/logo.png">
  <button class="menu-toggle" id="menuToggle" aria-label="Toggle Menu">☰</button>
  <nav class="nav-links" id="navLinks" style="align-items: left !important; gap: 28px !important;">
   <a href="<?= BASE_URL ?>/index.php" class="nav-item">Home</a>
   <a href="<?= BASE_URL ?>/index.php#menu" class="nav-item" data-target="menu">Menu</a>
    <a href="<?= BASE_URL ?>/order track/track_order.php" class="nav-item">Track Order</a>
    <a href="<?= BASE_URL ?>/feedback.php" class="nav-item">Feedback</a>
    <?php if ($isLoggedIn): ?>
      <a href="<?= BASE_URL ?>/customer_dashboard.php" class="btn btn-primary" style="padding: 8px 16px; font-size: 0.85rem; border-radius: 999px; text-decoration: none;">
        👤 <?= htmlspecialchars(explode(' ', $loggedInName)[0] ?: 'Account') ?> <span>→</span>
      </a>
    <?php else: ?>
       <a href="<?= BASE_URL ?>/customer_auth.php" class="nav-admin">
        👤 Login / Sign Up <span>→</span>
      </a>
    <?php endif; ?>
     <a href="customer_logout.php" class="nav-admin">Logout <span>↗</span></a>

  </nav>
</header>
<?php
// Add inside smart_serve/index.php and smart_serve/customer_dashboard.php right below the navbar
if (isset($_SESSION['customer_email'])) {
    $email = $_SESSION['customer_email'];
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM customer_orders WHERE customer_email = ? AND order_status = 'Uncollected'");
    $checkStmt->execute([$email]);
    $strikes = (int)$checkStmt->fetchColumn();

    if ($strikes >= 4) {
        echo "<div class='alert error' style='max-width:1160px; margin:20px auto; background:#fde7e7; color:#a33; border:1px solid #f5c2c2; font-weight:bold;'>
                🚫 Account Restricted: You have not picked up {$strikes} orders. Under the food waste policy, your ordering access has been blocked.
              </div>";
    } elseif ($strikes === 3) {
        echo "<div class='alert error' style='max-width:1160px; margin:20px auto; background:#fff0e5; color:#a94308; border:1px solid #f5b17e; font-weight:bold;'>
                ⚠️ Final Warning (3/4 Strikes): You have not collected your order 3 times. If your order remains uncollected next time, your account will be restricted!
              </div>";
    }
}
?>


<main class="portal-wrap">
    <section class="welcome-banner">
        <div>
            <div class="eyebrow" style="color:#ffb37c;"><span class="pulse-dot"></span> ACTIVE ACCOUNT</div>
            <h1>Hello, <?= htmlspecialchars($customer['customer_name']) ?>!</h1>
            <p><?= htmlspecialchars($customer['email']) ?></p>
        </div>
        <a href="index.php#menu" class="btn btn-primary" style="position:relative; z-index:2;">
            Order Food Now <span>+</span>
        </a>
    </section>

    <section class="portal-stats">
        <div class="p-stat-card">
            <span>Reward Points</span>
            <strong style="color:#b34200;"><?= (int)$customer['rewards_points'] ?> pts</strong>
            <small><?= $customer['rewards_points'] >= 50 ? '✓ Ready to redeem on checkout!' : 'Earn 50 pts to unlock discounts' ?></small>
        </div>
        <div class="p-stat-card">
            <span>Total Orders</span>
            <strong><?= count($orders) ?></strong>
            <small>Campus cafeteria pre-orders</small>
        </div>
        <div class="p-stat-card">
            <span>Total Spent</span>
            <strong>Rs. <?= number_format($totalSpent) ?></strong>
            <small>Lifetime dining summary</small>
        </div>
    </section>

    <h2 style="font:800 22px 'Manrope',sans-serif; margin-bottom:16px;">Your Order History</h2>

    <?php if (empty($orders)): ?>
        <div class="p-stat-card" style="text-align:center; padding:45px;">
            <p style="color:#666; margin-bottom:16px;">You haven't placed any orders yet.</p>
            <a href="index.php#menu" class="btn btn-primary">Explore Menu</a>
        </div>
    <?php else: ?>
        <div class="orders-grid">
            <?php foreach ($orders as $ord): 
                $statusClass = 'status-' . strtolower($ord['order_status']);
            ?>
                <div class="order-row-card">
                    <div style="display:flex; align-items:center; gap:16px;">
                        <div class="token-badge"><?= htmlspecialchars($ord['token_code']) ?></div>
                        <div>
                            <strong style="font-size:14px; display:block;">
                                Rs. <?= number_format($ord['total_amount']) ?> 
                                <span style="font-weight:400; color:#666; font-size:12px;">• <?= htmlspecialchars($ord['payment_method']) ?></span>
                            </strong>
                            <span style="display:block; font-size:12px; margin:2px 0;"><?= e(implode(', ', $orderItems[(int)$ord['id']] ?? [])) ?></span>
                            <small style="color:#666; font-size:11px;">
                                Slot: <?= htmlspecialchars($ord['slot_label'] ?? 'Standard') ?> • <?= date('d M Y, h:i A', strtotime($ord['created_at'])) ?>
                            </small>
                        </div>
                    </div>
                    <div style="display:flex; align-items:center; gap:12px;">
                        <span class="status-pill <?= $statusClass ?>"><?= htmlspecialchars($ord['order_status']) ?></span>
                        <a href="<?= BASE_URL ?>/order track/track_order.php?code=<?= urlencode($ord['token_code']) ?>" style="font-size:11px; font-weight:800; color:#b34200;">Track →</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2 id="password" style="font:800 22px 'Manrope',sans-serif; margin:34px 0 16px;">Change Password</h2>
    <form method="post" action="customer_dashboard.php#password" class="p-stat-card" style="display:grid; gap:14px; max-width:440px;">
        <?= csrf_field() ?>
        <?php if ($passwordError): ?><div class="alert error" style="margin:0;"><?= e($passwordError) ?></div><?php endif; ?>
        <label style="font-size:12px; font-weight:700;">Current password
            <input type="password" name="current_password" autocomplete="current-password" required style="width:100%; box-sizing:border-box; margin-top:6px; padding:12px 14px; border:1px solid #e3dfd8; border-radius:12px;">
        </label>
        <label style="font-size:12px; font-weight:700;">New password
            <input type="password" name="new_password" autocomplete="new-password" minlength="6" required style="width:100%; box-sizing:border-box; margin-top:6px; padding:12px 14px; border:1px solid #e3dfd8; border-radius:12px;">
        </label>
        <button type="submit" class="btn btn-primary">Change password</button>
    </form>
</main>
<footer class="smart-footer" id="footer">
    <div class="footer-glow footer-glow-top"></div>
    <div class="footer-glow footer-glow-bottom"></div>

    <div class="footer-container">
        <div class="footer-brand">
            <div style="display: flex !important; flex-direction: column !important; gap: 16px !important;">
                <a href="index.php" style="display: flex !important; align-items: center !important; text-decoration: none !important;">
                    <img src="assets/images/logo2.png" alt="Smart Serve Logo" style="height: 140px !important; width: auto !important;">
                </a>
            </div>
            <p>
                Your campus cafeteria, made smarter. Order ahead, skip the queue,
                and enjoy your favourite meals without wasting your valuable time.
            </p>
            <div class="footer-status">
                <span class="footer-status-dot"></span>
                Smart Ordering. Faster Serving.
            </div>
        </div>

       <nav class="footer-column" aria-label="Quick links">
            <h3>Quick Links</h3>
            <a href="index.php#home">Home</a>
            <a href="index.php#menu">Explore Menu</a>
            <a href="index.php#benefits">About Us</a>
            <a href="index.php#how">How It Works</a>
            
        </nav>

        <nav class="footer-column" aria-label="Customer services">
            <h3>Customer Services</h3>
            <a href="index.php#menu">Order Food</a>
            <a href="<?= BASE_URL ?>/order track/track_order.php">Track Your Order</a>
            <a href="<?= BASE_URL ?>/feedback.php">Customer Feedback</a>
        </nav>

        <div class="footer-column footer-how">
            <h3>How It Works</h3>
            <div class="footer-step">
                <span class="footer-step-number">01</span>
                <p>Browse your favourite meals</p>
            </div>
            <div class="footer-step">
                <span class="footer-step-number">02</span>
                <p>Place your order online</p>
            </div>
            <div class="footer-step">
                <span class="footer-step-number">03</span>
                <p>Collect your order on time</p>
            </div>
            <a href="<?= BASE_URL ?>/index.php#menu" class="footer-order-btn">
                Order Now <span aria-hidden="true">↗</span>
            </a>
        </div>
    </div>

    <div class="footer-bottom">
        <p class="footer-copyright">
            &copy; <?php echo date('Y'); ?>
            <strong>Smart<span>Serve</span></strong>. All rights reserved.
        </p>
        <p class="footer-tagline">
            <span class="footer-tagline-icon" aria-hidden="true">◇</span>
            Designed for smarter campus dining.
        </p>
        <a href="#top" class="footer-top" aria-label="Back to top">↑</a>
    </div>
</footer>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const menuToggle = document.getElementById('menuToggle');
        const navLinks = document.getElementById('navLinks');

        if (menuToggle && navLinks) {
            menuToggle.addEventListener('click', function(e) {
                e.stopPropagation();
                navLinks.classList.toggle('nav-open');
            });

            navLinks.querySelectorAll('a').forEach(link => {
                link.addEventListener('click', () => {
                    navLinks.classList.remove('nav-open');
                });
            });

            document.addEventListener('click', function(event) {
                if (!navLinks.contains(event.target) && !menuToggle.contains(event.target)) {
                    navLinks.classList.remove('nav-open');
                }
            });
        }
    });
</script>
<?php require_once __DIR__ . '/includes/toast.php'; ?>
</body>
</html>
