<?php
require_once 'config.php';

// Grab token from URL query string or session receipt
$token_code = $_GET['token'] ?? ($_SESSION['order_receipt']['token'] ?? '');
$total = isset($_GET['total']) ? $_GET['total'] : (isset($_SESSION['order_receipt']['total']) ? $_SESSION['order_receipt']['total'] : 0);
$original = isset($_GET['original']) ? $_GET['original'] : null;
$discount = isset($_GET['discount']) ? $_GET['discount'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order Success | <?= APP_NAME ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <style>
        :root {
            --primary: #ff6b00;
            --primary-hover: #e56000;
            --bg-page: #f8fafc;
            --card-bg: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
        }

        body.dashboard-page {
            background-color: var(--bg-page);
            font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            color: var(--text-main);
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Clean Modern Card with Top & Bottom Orange Border Lines */
        .success-wrap {
            max-width: 460px;
            width: 90%;
            background: var(--card-bg);
            padding: 40px 32px;
            border-radius: 20px;
            text-align: center;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
            border: 1px solid var(--border-color);
            position: relative;
            overflow: hidden; /* Keeps the top and bottom lines neatly framed inside the card */
            animation: fadeInScale 0.5s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }

        /* Top Orange Gradient Border Line */
        .success-wrap::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, #ff8c00, #ff6b00, #ff4500);
        }

        /* Bottom Orange Gradient Border Line */
        .success-wrap::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, #ff8c00, #ff6b00, #ff4500);
        }

        @keyframes fadeInScale {
            0% { opacity: 0; transform: translateY(15px) scale(0.98); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* Success Icon Badge */
        .success-icon-badge {
            width: 64px;
            height: 64px;
            background: #fff7ed;
            color: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 18px auto;
            box-shadow: 0 0 0 6px #ffedd5;
        }

        .success-wrap h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-main);
            margin: 0 0 6px 0;
            letter-spacing: -0.02em;
        }

        .success-wrap > p {
            color: var(--text-muted);
            font-size: 0.95rem;
            margin: 0 0 24px 0;
        }

        /* Modern Token Box */
        .token-box {
            background: #fffbf5;
            border: 2px dashed #fed7aa;
            padding: 20px;
            border-radius: 14px;
            margin-bottom: 24px;
            transition: all 0.2s ease;
        }

        .token-box:hover {
            border-color: var(--primary);
        }

        .token-title {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #9a3412;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .token-code {
            font-size: 1.9rem;
            font-weight: 800;
            color: var(--primary);
            letter-spacing: 0.05em;
        }

        /* Clean Receipt Panel */
        .receipt-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 22px;
            text-align: left;
            border: 1px solid var(--border-color);
        }

        .receipt-row {
            display: flex;
            justify-content: space-between;
            font-size: 0.92rem;
            color: var(--text-muted);
            margin-bottom: 8px;
        }

        .receipt-row.discount-row {
            color: #16a34a;
            font-weight: 600;
        }

        .receipt-row.total-row {
            border-top: 1px solid var(--border-color);
            padding-top: 10px;
            margin-top: 8px;
            font-weight: 700;
            color: var(--text-main);
            font-size: 1.05rem;
        }

        .helper-text {
            font-size: 0.85rem;
            color: var(--text-muted);
            margin-bottom: 24px;
            line-height: 1.4;
        }

        /* Sleek Action Buttons */
        .action-buttons {
            display: flex;
            gap: 12px;
        }

        .btn-stylish {
            flex: 1;
            padding: 12px 16px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.92rem;
            text-decoration: none;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .btn-outline {
            background: #ffffff;
            color: var(--text-main);
            border: 1px solid var(--border-color);
        }

        .btn-outline:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }

        .btn-solid {
            background: var(--primary);
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(255, 107, 0, 0.25);
        }

        .btn-solid:hover {
            background: var(--primary-hover);
            box-shadow: 0 6px 15px rgba(255, 107, 0, 0.35);
        }

        .warning-msg {
            color: #dc2626;
            font-size: 0.9rem;
            background: #fef2f2;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #fee2e2;
        }
    </style>
</head>
<body class="dashboard-page">
<div class="success-wrap">
    <div class="success-icon-badge">🎉</div>
    <h2>Order Placed!</h2>
    <p>Your order has been successfully sent to the kitchen.</p>

    <?php if (!empty($token_code)): ?>
        <div class="token-box">
            <div class="token-title">Your Pickup Token Code</div>
            <div class="token-code"><?= htmlspecialchars($token_code, ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    <?php else: ?>
        <div class="warning-msg">Warning: Token code not detected in session or URL.</div>
    <?php endif; ?>

    <div class="receipt-card">
        <?php if ($discount > 0 && $original): ?>
            <div class="receipt-row">
                <span>Original Total</span>
                <span style="text-decoration: line-through;">Rs. <?= number_format((float)$original, 0) ?></span>
            </div>
            <div class="receipt-row discount-row">
                <span>Reward Discount</span>
                <span>- Rs. <?= number_format((float)$discount, 0) ?></span>
            </div>
            <div class="receipt-row total-row">
                <span>Final Payable</span>
                <span>Rs. <?= number_format((float)$total, 0) ?></span>
            </div>
        <?php else: ?>
            <div class="receipt-row total-row" style="border-top: none; margin-top: 0; padding-top: 0;">
                <span>Total Amount</span>
                <span>Rs. <?= number_format((float)$total, 0) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <div class="helper-text">
        Keep your token handy to track your food preparation progress in real-time.
    </div>

    <div class="action-buttons">
        <a href="<?= BASE_URL ?>/index.php" class="btn-stylish btn-outline">Menu</a>
        <a href="<?= BASE_URL ?>/order track/track_order.php<?= !empty($token_code) ? '?code=' . urlencode($token_code) : '' ?>" class="btn-stylish btn-solid">Track Order ↗</a>
    </div>
</div>
</body>
</html>