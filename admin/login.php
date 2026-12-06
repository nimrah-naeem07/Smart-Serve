<?php
require_once __DIR__ . '/../config.php';


if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // Admin accounts are created with: php tools/create_admin.php
    $allowed = login_attempt_allowed($pdo, 'admin', $username);
    $stmt = $pdo->prepare('SELECT username, password_hash, session_version FROM admins WHERE username = ?');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if (!$allowed) {
        $error = LOGIN_LOCKED_MESSAGE;
    } elseif ($admin && password_verify($password, $admin['password_hash'])) {
        clear_login_attempts($pdo, 'admin', $username);
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = $admin['username'];
        $_SESSION['admin_version'] = (int)$admin['session_version'];
        $_SESSION['toast_message'] = 'Admin logged in successfully!';
          $_SESSION['toast_type'] = 'success';
        header('Location: index.php');
        exit;
    } else {
        $error = 'Invalid admin username or password.';
    }
}

$isLoggedIn = isset($_SESSION['customer_id']);
$customerName = $_SESSION['customer_name'] ?? '';
$loggedInName = $_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Portal Login — Smart Serve</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/footer.css">
    <style>
        .portal-auth-wrap {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            background: radial-gradient(ellipse at 90% 10%, #ffe2cc 0%, transparent 40%),
                        radial-gradient(ellipse at 10% 90%, #fff0e5 0%, transparent 40%),
                        var(--bg);
        }
        .auth-box {
            width: min(440px, 100%);
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 26px;
            padding: 36px 32px;
            box-shadow: var(--shadow);
        }
        .auth-field { display: grid; gap: 6px; font-size: 11px; font-weight: 800; color: #5e5a54; margin-bottom: 14px; }
        .auth-field input {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #e3dfd8;
            border-radius: 12px;
            font-size: 13px;
        }
        .role-switcher {
            margin-top: 22px;
            padding-top: 18px;
            border-top: 1px solid var(--line);
            text-align: center;
        }
        .role-switcher p {
            font-size: 11px;
            font-weight: 700;
            color: #69655e;
            margin-bottom: 12px;
        }
        .role-buttons {
            display: flex;
            justify-content: center;
            gap: 24px;
        }
        .role-btn {
            background: transparent;
            border: 0;
            font-size: 12px;
            font-weight: 700;
            color: #171717;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 8px;
            text-decoration: none;
            transition: background 0.2s, color 0.2s;
        }
        .role-btn:hover {
            background: #f3f1ec;
            color: #b34200;
        }
        /* Navigation Links Hover Effect */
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
<body>
   
<div class="portal-auth-wrap">
    <div class="auth-box">
        <a href="../index.php" class="brand" style="margin-bottom: 24px; display:inline-flex;">
            <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="Smart Serve Logo" style="height: 36px; width: auto;">
        </a>

        <h2 style="font:800 20px 'Manrope',sans-serif; margin-bottom: 18px;">Admin Portal Login</h2>

        <?php if ($error): ?>
            <div class="alert error" style="margin: 0 0 16px;"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <?= csrf_field() ?>
            <label class="auth-field">
                Admin Username
                <input type="text" name="username" placeholder="admin" required>
            </label>
            <label class="auth-field">
                Password
                <input type="password" name="password" placeholder="••••••••" required>
            </label>
            <button type="submit" class="btn btn-primary" style="width:100%; margin-top:6px;">
                Access Admin Dashboard <span>→</span>
            </button>
        </form>

        <div class="role-switcher">
            <p>Switch portal or return home:</p>
            <div class="role-buttons">
                <span class="role-btn" style="color:#b34200; background:var(--soft-orange);">
                    🏛️ Admin
                </span>
                <a href="<?= BASE_URL ?>/customer_auth.php" class="role-btn">
                    👤 Customer
                </a>
            </div>
        </div>

        <div style="text-align:center; margin-top:16px;">
            <a href="../index.php" class="back-link" style="font-size:11px; color:#6b6861; text-decoration:none;">← Back to Cafeteria Menu</a>
        </div>
    </div>
</div>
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

<script> // Mobile Nav Toggle
    const toggle = document.getElementById('menuToggle');
    const nav = document.getElementById('navLinks');
    if (toggle && nav) {
        toggle.addEventListener('click', () => {
            nav.classList.toggle('nav-open');
        });
        nav.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => {
                nav.classList.remove('nav-open');
            });
        });
    }
    </script>
    <?php require_once dirname(__DIR__) . '/includes/toast.php'; ?>
</body>
</html>