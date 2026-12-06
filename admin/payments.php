<?php
require dirname(__DIR__) . '/config.php';
if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . BASE_URL . '/admin/login.php'); exit; }

$rows = $pdo->query("SELECT p.*, o.token_code, o.customer_name, o.customer_email, o.order_status, o.payment_status, o.refund_amount, a.provider_name
                     FROM payments p
                     JOIN customer_orders o ON o.id = p.order_id
                     LEFT JOIN payment_accounts a ON a.id = p.account_id
                     ORDER BY p.submitted_at DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Payments | <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/footer.css">
<style>
:root {
    --primary: #ff6b00;
    --primary-hover: #e05e00;
    --dark: #1a1a1a;
    --bg-light: #fffcf9;
    --peach-bg: #fffaf4;
    --text: #2d3748;
    --radius: 16px;
    --shadow: 0 10px 25px rgba(255, 107, 0, 0.05);
}
body.admin-payments-page {
    font-family: 'DM Sans', sans-serif;
    background-color: var(--bg-light);
    color: var(--text);
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    min-height: 100vh;
}
.admin-header {
    background: #fff8f2;
    color: var(--dark);
    padding: 18px 36px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 3px solid transparent;
    border-image: linear-gradient(to right, #ff6b00, #ff8e3c, #f59e0b) 1;
    box-shadow: 0 4px 15px rgba(255,107,0,0.06);
    position: sticky;
    top: 0;
    z-index: 100;
}
.admin-header .brand {
    text-decoration: none;
    display: flex;
    align-items: center;
}
.btn-secondary-admin {
    background: #fff1e6;
    color: #744210;
    border: 1px solid #fbd38d;
    padding: 10px 20px;
    border-radius: 50px;
    font-weight: 700;
    font-size: 0.85rem;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.2s ease;
}
.btn-secondary-admin:hover {
    background: #ffe8cc;
    border-color: var(--primary);
    color: #b34200;
}
.admin-main-wrap {
    max-width: 1280px;
    margin: 40px auto;
    padding: 0 24px;
    flex: 1;
    width: 100%;
    box-sizing: border-box;
}
.dashboard-title-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-bottom: 28px;
    flex-wrap: wrap;
    gap: 16px;
}
.dashboard-title-row .eyebrow {
    font-size: 0.75rem;
    font-weight: 800;
    color: #b34200;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}
.dashboard-title-row h1 {
    font-size: 2.1rem;
    font-weight: 800;
    color: var(--dark);
    margin: 5px 0 0 0;
    letter-spacing: -0.5px;
}
.dashboard-title-row h1 span {
    color: #b34200;
}
.admin-panel {
    background: var(--peach-bg);
    border: 1px solid #fbd38d88;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    overflow: hidden;
    margin-bottom: 35px;
}
.admin-panel-heading {
    padding: 22px 28px;
    border-bottom: 1px solid #fbd38d66;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
.admin-panel-heading h2 {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 800;
    color: var(--dark);
}
.admin-panel-heading p {
    margin: 4px 0 0 0;
    font-size: 0.88rem;
    color: #5a6779;
}
.record-pill {
    font-weight: 800;
    color: #744210;
    font-size: 0.85rem;
    background: #ffe8cc;
    padding: 6px 14px;
    border-radius: 50px;
}
.wrap {
    overflow-x: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
    background: var(--peach-bg);
}
th {
    background: #fff0d4;
    padding: 15px 22px;
    font-size: 0.75rem;
    font-weight: 800;
    color: #744210;
    text-transform: uppercase;
    letter-spacing: 1px;
    border-bottom: 2px solid #fbd38d;
}
td {
    padding: 16px 22px;
    border-top: 1px solid #fbd38d55;
    font-size: 0.92rem;
    vertical-align: top;
    color: #2d3748;
    background: #fffaf4;
}
tr:hover td {
    background: #ffe8cc;
}
.token-code {
    color: #b34200;
    font-size: 1rem;
    font-weight: 800;
}
.txn-ref {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.84rem;
    background: #fff1e6;
    border: 1px solid #fbd38d88;
    padding: 4px 8px;
    border-radius: 6px;
    color: #1a1a1a;
    display: inline-block;
}
.pill {
    padding: 6px 14px;
    border-radius: 50px;
    font-size: 0.75rem;
    font-weight: 800;
    display: inline-block;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}
.paid {
    background: #f0fff4;
    color: #276749;
    border: 1px solid #c6f6d5;
}
.cancel {
    background: #fff5f5;
    color: #9b2c2c;
    border: 1px solid #fed7d7;
}
.refund {
    background: #fff7ed;
    color: #c2410c;
    border: 1px solid #fed7aa;
}
.empty-state {
    text-align: center;
    padding: 45px 24px;
    color: #5a6779;
    font-weight: 600;
    background: #fffaf4;
}
</style>
    <link rel="icon" href="<?= BASE_URL ?>/assets/images/logo.png">
</head>
<body class="admin-payments-page">

<header class="admin-header">
    <a class="brand" href="<?= BASE_URL ?>/admin/index.php">
        <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="Smart Serve Logo" style="height: 56px; width: auto;">
    </a>
    <a class="btn-secondary-admin" href="<?= BASE_URL ?>/admin/index.php">← Back to Dashboard</a>
</header>

<main class="admin-main-wrap">
    <div class="dashboard-title-row">
        <div>
            <div class="eyebrow">TRANSACTIONS / ONLINE GATEWAY</div>
            <h1>Payment <span>History.</span></h1>
        </div>
    </div>

    <section class="admin-panel">
        <div class="admin-panel-heading">
            <div>
                <h2>Recorded Payments</h2>
                <p>View customer payment methods, transaction references, and refund status.</p>
            </div>
            <span class="record-pill"><?= count($rows) ?> payments</span>
        </div>

        <div class="wrap">
            <table>
                <thead>
                    <tr><th>Order</th><th>Customer</th><th>Amount</th><th>Paid via</th><th>Transaction ID</th><th>Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r):
                    // New demo-gateway payments keep their detail text (e.g. "Card ending 4242") in proof_path
                    $via = (strpos($r['proof_path'], 'assets/') === 0) ? ($r['provider_name'] ?? '—') : $r['proof_path'];
                ?>
                <tr>
                  <td>
                    <strong class="token-code"><?= e($r['token_code']) ?></strong><br>
                    <small style="color: #5a6779; font-weight: 600;"><?= e($r['submitted_at']) ?></small>
                  </td>
                  <td>
                    <strong style="color: #1a1a1a;"><?= e($r['customer_name']) ?></strong><br>
                    <small style="color: #5a6779;"><?= e($r['customer_email']) ?></small>
                  </td>
                  <td><strong style="color: #1a1a1a;">Rs. <?= number_format((float)$r['amount'], 0) ?></strong></td>
                  <td><span style="font-weight: 600; color: #2d3748;"><?= e($via) ?></span></td>
                  <td><span class="txn-ref"><?= e($r['transaction_ref']) ?></span></td>
                  <td>
                   <?php if ($r['payment_status'] === 'Refunded'): ?>
                      <span class="pill refund">Refunded Rs. <?= number_format((float)$r['refund_amount'], 0) ?></span>
                      <?php if ((float)$r['refund_amount'] < (float)$r['amount']): ?>
                        <br><small style="color: #5a6779; font-weight: 600;">Cancellation fee: Rs. <?= number_format((float)$r['amount'] - (float)$r['refund_amount'], 0) ?></small>
                      <?php endif; ?>
                    <?php elseif ($r['order_status'] === 'Cancelled'): ?>
                      <span class="pill cancel">Order cancelled</span>
                    <?php else: ?>
                      <span class="pill paid">Paid</span>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$rows): ?><div class="empty-state">No payments yet.</div><?php endif; ?>
        </div>
    </section>
</main>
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

</body></html>