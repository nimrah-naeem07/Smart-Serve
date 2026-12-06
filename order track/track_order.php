<?php
require dirname(__DIR__) . '/config.php';

$tracking_code = trim($_GET['code'] ?? ($_POST['tracking_code'] ?? ''));
$customer_name = trim($_POST['customer_name'] ?? '');
$customer_email = trim($_POST['customer_email'] ?? '');
$order = null;
$error = '';

$customerId = (int)($_SESSION['customer_id'] ?? 0);

// Order cancellation and inventory restore: only the logged-in owner can cancel
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_order') {
    csrf_check();
    $order_id = (int)($_POST['order_id'] ?? 0);
    $cancelled = false;

    if ($customerId) {
        try {
            $pdo->beginTransaction();

            // Lock the row so a repeated request cannot restore the stock twice
            $stmt_check = $pdo->prepare("SELECT order_status, token_code FROM customer_orders WHERE id = ? AND customer_reward_id = ? FOR UPDATE");
            $stmt_check->execute([$order_id, $customerId]);
            $current_order = $stmt_check->fetch();

            if ($current_order && $current_order['order_status'] === 'Pending') {
                $stmt_update = $pdo->prepare("UPDATE customer_orders SET order_status = 'Cancelled' WHERE id = ?");
                $stmt_update->execute([$order_id]);
                refund_order($pdo, $order_id, 'Pending');
                reverse_order_points($pdo, $order_id);
                restore_order_stock($pdo, $order_id);
                $cancelled = true;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $cancelled = false;
        }
    }

    if ($cancelled) {
        header("Location: track_order.php?code=" . urlencode($current_order['token_code']) . "&msg=cancelled");
        exit();
    }
    $error = 'This order could not be cancelled. Log in with the account that placed it; only pending orders can be cancelled.';
} elseif ($tracking_code !== '' && $customer_name !== '' && $customer_email !== '' && !login_attempt_allowed($pdo, 'track', $customer_email)) {
    $error = LOGIN_LOCKED_MESSAGE;
} elseif ($tracking_code !== '' && $customer_name !== '' && $customer_email !== '') {
    $stmt = $pdo->prepare("SELECT o.*, s.slot_label FROM customer_orders o LEFT JOIN pickup_slots s ON s.id=o.pickup_slot_id WHERE o.token_code = ? AND LOWER(o.customer_name) = LOWER(?) AND LOWER(o.customer_email) = LOWER(?)");
    $stmt->execute([$tracking_code, $customer_name, $customer_email]);
    $order = $stmt->fetch();
    if (!$order) {
        $error = "No matching order found. Please check your Token Code, Name, and Email.";
    } else {
        clear_login_attempts($pdo, 'track', $customer_email);
    }
} elseif ($tracking_code !== '' && $customerId) {
    // Direct links (?code=...) only work for the customer who placed the order
    $stmt = $pdo->prepare("SELECT o.*, s.slot_label FROM customer_orders o LEFT JOIN pickup_slots s ON s.id=o.pickup_slot_id WHERE o.token_code = ? AND o.customer_reward_id = ?");
    $stmt->execute([$tracking_code, $customerId]);
    $order = $stmt->fetch();
    if (!$order) {
        $error = "No order with that Token Code was found on your account.";
    }
} elseif ($tracking_code !== '' || $_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = "Please log in, or fill in all fields (Name, Email, and Tracking Code).";
}

$orderItems = $order ? (order_items($pdo, [(int)$order['id']])[(int)$order['id']] ?? []) : [];

$canCancel = $order && $customerId
    && (int)$order['customer_reward_id'] === $customerId
    && $order['order_status'] === 'Pending';

$loggedInName = $_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? '';
$isLoggedIn = isset($_SESSION['customer_id']);
$customerName = $_SESSION['customer_name'] ?? '';
$customerEmail = $_SESSION['customer_email'] ?? '';
$authRedirectUrl = BASE_URL . '/customer_auth.php?redirect=' . urlencode(BASE_URL . '/index.php#menu');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Track Order | Smart Serve</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/footer.css">
    <link rel="stylesheet" href="tracking.css">
</head>
<body class="interactive-track-body" style="font-family: 'DM Sans', sans-serif; background-color: #fffcf9; color: #2d3748; margin: 0; min-height: 100vh; display: flex; flex-direction: column; justify-content: space-between;">

<!-- HEADER -->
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
  </nav>
</header>

<div class="main-content-wrapper" style="width: 100%; flex: 1; display: flex; align-items: center; justify-content: center; padding: 40px 20px;">
    <div class="track-container" style="width: 100%; max-width: 640px; background: #ffffff; border-radius: 20px; box-shadow: 0 20px 40px rgba(0,0,0,0.12); overflow: hidden; border: 1px solid rgba(255,107,0,0.08);">
        <div class="track-hero" style="background: linear-gradient(135deg, #1a1a1a 0%, #221711 50%, #1a1a1a 100%); color: #fff; padding: 40px 30px; text-align: center; border-bottom: 3px solid #ff6b00;">
            <div class="brand-tag" style="background: linear-gradient(135deg, #b84500 0%, #c74e00 100%); color: #fff; padding: 5px 14px; border-radius: 50px; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; display: inline-block; margin-bottom: 14px;">Smart Serve Live</div>
            <h1 style="margin: 0; font-family: 'Manrope', sans-serif; font-size: 2rem; font-weight: 800;">Track Your Order</h1>
            <p style="color: #a0aec0; font-size: 0.95rem; margin: 8px 0 0 0;">Real-time updates straight from the campus kitchen</p>
        </div>

        <div class="track-body-content" style="padding: 35px 30px;">
            <?php if ($error): ?>
                <div class="error-alert" style="background: #fff5f5; color: #c22727; padding: 14px 18px; border-radius: 10px; font-weight: 700; font-size: 0.9rem; border: 1px solid #fed7d7; margin-bottom: 20px; text-align: center;"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" action="track_order.php">
                <div class="form-grid" style="display: grid; gap: 20px; margin-bottom: 25px;">
                    <div class="input-group">
                        <label style="display: block; font-size: 0.78rem; font-weight: 800; color: #744210; text-transform: uppercase; margin-bottom: 8px;">Your Name</label>
                        <input type="text" name="customer_name" placeholder="e.g. Name" value="<?= htmlspecialchars($customer_name) ?>" required style="width: 100%; padding: 14px 16px; background: #fffaf4; border: 2px solid #fbd38d66; border-radius: 12px; font-size: 1rem; box-sizing: border-box;">
                    </div>
                    <div class="input-group">
                        <label style="display: block; font-size: 0.78rem; font-weight: 800; color: #744210; text-transform: uppercase; margin-bottom: 8px;">Your Email</label>
                        <input type="email" name="customer_email" placeholder="e.g. name@example.com" value="<?= htmlspecialchars($customer_email) ?>" required style="width: 100%; padding: 14px 16px; background: #fffaf4; border: 2px solid #fbd38d66; border-radius: 12px; font-size: 1rem; box-sizing: border-box;">
                    </div>
                    <div class="input-group">
                        <label style="display: block; font-size: 0.78rem; font-weight: 800; color: #744210; text-transform: uppercase; margin-bottom: 8px;">Token / Tracking Code</label>
                        <input type="text" name="tracking_code" placeholder="e.g. Enter your code" value="<?= htmlspecialchars($tracking_code) ?>" required style="width: 100%; padding: 14px 16px; background: #fffaf4; border: 2px solid #fbd38d66; border-radius: 12px; font-size: 1rem; box-sizing: border-box;">
                    </div>
                </div>
                <button type="submit" class="btn-submit" style="width: 100%; background: linear-gradient(135deg, #b84500 0%, #c74e00 100%); color: #fff; border: none; padding: 15px; border-radius: 12px; font-weight: 800; font-size: 1rem; cursor: pointer;">Check Live Status</button>
            </form>

            <?php if ($order): ?>
                <?php 
                $status = ucfirst(strtolower($order['order_status'] ?? 'Pending'));
                $activeSteps = ['Pending', 'Preparing', 'Ready', 'Completed'];
                $currentStepIndex = array_search($status, $activeSteps);
                ?>
                <div class="live-result-card" style="background: #fffaf4; border: 2px solid #fbd38d88; border-radius: 14px; padding: 25px; margin-top: 30px;">
                    <div class="result-header" style="display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; align-items: center; border-bottom: 1px solid #fbd38d55; padding-bottom: 15px; margin-bottom: 20px;">
                        <div class="token-display">
                            <span style="font-size: 0.75rem; color: #5a6779; text-transform: uppercase; font-weight: 700; display: block;">Active Token</span>
                            <strong style="font-size: 1.4rem; color: #b34200; font-weight: 800;"><?= htmlspecialchars($order['token_code']) ?></strong>
                        </div>
                        <div>
                            <span style="background: <?= $status === 'Ready' ? '#d4edda' : ($status === 'Cancelled' ? '#f8d7da' : '#fff3cd') ?>; color: <?= $status === 'Ready' ? '#155724' : ($status === 'Cancelled' ? '#721c24' : '#856404') ?>; display: inline-block; white-space: nowrap; padding: 6px 14px; border-radius: 50px; font-weight: 800; font-size: 0.8rem; text-transform: uppercase;">
                                ● <?= htmlspecialchars($status) ?>
                            </span>
                        </div>
                    </div>

                    <?php if ($status !== 'Cancelled'): ?>
                        <div class="progress-steps" style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 25px 0;">
                            <?php foreach ($activeSteps as $idx => $stepName): ?>
                                <div class="step-pill" style="text-align: center; padding: 10px 4px; background: <?= ($currentStepIndex !== false && $idx <= $currentStepIndex) ? '#c74e00' : '#edf2f7' ?>; color: <?= ($currentStepIndex !== false && $idx <= $currentStepIndex) ? '#fff' : '#5a6779' ?>; border-radius: 8px; font-size: 0.75rem; font-weight: 700;">
                                    <?= ($idx + 1) ?>. <?= $stepName ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="details-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; background: #ffffff; padding: 15px; border-radius: 10px; font-size: 0.9rem; border: 1px solid #fbd38d55;">
                        <div>
                            <span style="color: #5a6779; display: block; font-size: 0.75rem; text-transform: uppercase; font-weight: 700;">Customer</span>
                            <strong><?= htmlspecialchars($order['customer_name']) ?></strong>
                        </div>
                        <div>
                            <span style="color: #5a6779; display: block; font-size: 0.75rem; text-transform: uppercase; font-weight: 700;">Pickup Slot</span>
                            <strong><?= htmlspecialchars($order['slot_label'] ?? 'Standard') ?></strong>
                        </div>
                        <div style="grid-column: span 2;">
                            <span style="color: #5a6779; display: block; font-size: 0.75rem; text-transform: uppercase; font-weight: 700;">Items</span>
                            <strong><?= e(implode(', ', $orderItems) ?: '—') ?></strong>
                        </div>
                        <div>
                            <span style="color: #5a6779; display: block; font-size: 0.75rem; text-transform: uppercase; font-weight: 700;">Total Bill</span>
                            <strong>Rs. <?= number_format((float)$order['total_amount'], 0) ?></strong>
                        </div>
                        <div>
                            <span style="color: #5a6779; display: block; font-size: 0.75rem; text-transform: uppercase; font-weight: 700;">Payment</span>
                            <strong><?= htmlspecialchars($order['payment_status']) ?></strong>
                            <?php if ($order['payment_status'] === 'Refunded'): ?>
    <br><small style="color:#23723f;font-weight:700;">Rs. <?= number_format((float)$order['refund_amount'], 0) ?> refunded to your original payment method</small>
<?php endif; ?>
                            <?php if (DEMO_PAYMENTS && $order['order_status'] !== 'Cancelled' && $order['payment_method'] === 'Online' && in_array($order['payment_status'], ['Pending','Failed'], true)): ?>
    <br><a href="<?= BASE_URL ?>/pay_online.php?token=<?= urlencode($order['token_code']) ?>" style="color:#b34200;font-weight:700;">Pay now ↗</a>
<?php endif; ?>
                        </div>
                        <div style="grid-column: span 2; margin-top: 10px;">
                            <span style="color: #5a6779; display: block; font-size: 0.75rem; text-transform: uppercase; font-weight: 700;">Order Status</span>
                            <div style="margin-top: 4px;">
                                <strong><?= htmlspecialchars($order['order_status']) ?></strong>
                            </div>
                            
                            <?php if ($canCancel): ?>
                                <div style="margin-top: 12px;">
                                    <form id="cancelOrderForm" action="track_order.php?code=<?= htmlspecialchars($order['token_code'] ?? $_GET['code'] ?? '') ?>" method="POST">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel_order">
                                        <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                        <input type="hidden" name="tracking_code" value="<?= htmlspecialchars($order['token_code'] ?? $_GET['code'] ?? '') ?>">
                                        <button type="button" onclick="openCancelModal()" class="btn btn-danger btn-sm" style="background-color: #dc3545; color: white; border: none; padding: 10px 16px; border-radius: 10px; cursor: pointer; font-weight: 700; font-size: 0.85rem; width: 100%;">Cancel Order</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="back-nav" style="text-align: center; margin-top: 25px;">
                <a href="<?= BASE_URL ?>/index.php" style="color: #5a6779; text-decoration: none; font-weight: 700; font-size: 0.9rem;">← Back to Campus Cafe Home</a>
            </div>
        </div>
    </div>
</div>
<!-- Add inside tracking details view in smart_serve/order track/track_order.php -->
<div class="tracking-hint">
    <span>⏳</span>
    <div>
        <strong>Pickup Slot & Grace Period Policy</strong>
        <p>Please arrive during your selected time slot. A 15-minute grace period is applied. If an order remains uncollected past the grace period, it is marked uncollected and processed according to cafeteria waste guidelines.</p>
    </div>
</div>

<!-- FOOTER -->
<footer class="smart-footer" id="footer">
    <div class="footer-glow footer-glow-top"></div>
    <div class="footer-glow footer-glow-bottom"></div>

    <div class="footer-container">
        <div class="footer-brand">
            <div style="display: flex !important; flex-direction: column !important; gap: 16px !important;">
                           <a href="<?= BASE_URL ?>/index.php" style="display: flex !important; align-items: center !important; text-decoration: none !important;">
    <img src="<?= BASE_URL ?>/assets/images/logo2.png" alt="Smart Serve Logo" style="height: 140px !important; width: auto !important;">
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
           <a href="<?= BASE_URL ?>/index.php" class="nav-item">Home</a>
            <a href="<?= BASE_URL ?>/index.php#menu" class="nav-item">Explore Menu</a>
            <a href="<?= BASE_URL ?>/index.php#benefits" class="nav-item">About Us</a>
            <a href="<?= BASE_URL ?>/index.php#how" class="nav-item">How It Works</a>
            
        </nav>

        <nav class="footer-column" aria-label="Customer services">
            <h3>Customer Services</h3>
            <a href="<?= BASE_URL ?>/index.php#menu" class="nav-item">Order Food</a>
            <a href="<?= BASE_URL ?>/order track/track_order.php" class="nav-item">Track Your Order</a>
            <a href="<?= BASE_URL ?>/feedback.php" class="nav-item">Customer Feedback</a>
            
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

<!-- Cancel Order Confirmation Modal Overlay -->
<div class="track-modal-overlay" id="cancelOrderModal" aria-hidden="true">
    <div class="track-modal-box" role="dialog" aria-modal="true">
        <div class="track-modal-icon">⚠</div>
        <h3>Cancel Order?</h3>
        <p>Do you want to cancel this order? Your reserved items will be returned to the kitchen stock.</p>
        <div class="track-modal-actions">
            <button type="button" class="btn-modal-no" onclick="closeCancelModal()">No</button>
            <button type="button" class="btn-modal-yes" onclick="submitCancelOrder()">Yes, Cancel</button>
        </div>
    </div>
</div>




<script>
    const cancelModal = document.getElementById('cancelOrderModal');
    const cancelForm = document.getElementById('cancelOrderForm');

    function openCancelModal() {
        if (cancelModal) {
            cancelModal.classList.add('show');
            cancelModal.setAttribute('aria-hidden', 'false');
        }
    }

    function closeCancelModal() {
        if (cancelModal) {
            cancelModal.classList.remove('show');
            cancelModal.setAttribute('aria-hidden', 'true');
        }
    }

    function submitCancelOrder() {
        if (cancelForm) {
            cancelForm.submit();
        }
    }

    if (cancelModal) {
        cancelModal.addEventListener('click', function(e) {
            if (e.target === cancelModal) {
                closeCancelModal();
            }
        });
    }
    // Mobile Hamburger Toggle Script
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
</body>
</html>