<?php
require_once __DIR__ . '/config.php';

$loggedInName = $_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? '';

$redirect = $_GET['redirect'] ?? $_POST['redirect'] ?? 'customer_dashboard.php';
// Only allow pages of this site, e.g. feedback.php or /smart_serve/index.php#menu
if (!is_string($redirect) || !preg_match('~^(?:' . preg_quote(BASE_URL, '~') . '/)?[A-Za-z0-9_-]+\.php(?:[?#][^\\\\\r\n]*)?$~D', $redirect)) {
    $redirect = 'customer_dashboard.php';
}

if (isset($_SESSION['customer_id'])) {
    header('Location: ' . $redirect);
    exit;
}

$error = '';
$mode = $_POST['action'] ?? 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($mode === 'signup') {
        $name = trim($_POST['name'] ?? '');
        if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            $error = 'Please enter your name, valid email, and a password (min 6 chars).';
        } elseif (mb_strlen($name) > 100 || mb_strlen($email) > 120) {
            $error = 'Please use a name of up to 100 characters and an email of up to 120.';
        } elseif (!login_attempt_allowed($pdo, 'signup', $email)) {
            $error = 'Too many sign-up attempts. Please wait ' . LOGIN_WINDOW_MINUTES . ' minutes and try again.';
        } else {
            $stmt = $pdo->prepare("SELECT id, password FROM customer_rewards WHERE email = ?");
            $stmt->execute([$email]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            $hashed = password_hash($password, PASSWORD_DEFAULT);

            if ($existing) {
                // Never let a sign-up take over an existing account, even one without a password
                $error = 'An account with this email already exists. Please log in, or ask cafeteria staff to reset your password.';
            } else {
                $ins = $pdo->prepare("INSERT INTO customer_rewards (customer_name, email, password, rewards_points) VALUES (?, ?, ?, 10)");
                $ins->execute([$name, $email, $hashed]);
                $newCustomerId = $pdo->lastInsertId();
                session_regenerate_id(true);
                $_SESSION['customer_id'] = $newCustomerId;
                $_SESSION['customer_version'] = 0;
                $_SESSION['customer_name'] = $name;
                $_SESSION['customer_email'] = $email;
               $_SESSION['toast_message'] = 'Account created successfully!';
            $_SESSION['toast_type'] = 'success';
                header('Location: ' . $redirect);
                exit;
            }
        }
    } elseif ($mode === 'login' && !login_attempt_allowed($pdo, 'customer', $email)) {
        $error = LOGIN_LOCKED_MESSAGE;
    } elseif ($mode === 'login') {
        $stmt = $pdo->prepare("SELECT * FROM customer_rewards WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && !empty($user['password']) && password_verify($password, $user['password'])) {
            clear_login_attempts($pdo, 'customer', $email);
            session_regenerate_id(true);
            $_SESSION['customer_id'] = $user['id'];
            $_SESSION['customer_version'] = (int)$user['session_version'];
            $_SESSION['customer_name'] = $user['customer_name'];
            $_SESSION['customer_email'] = $user['email'];
            $_SESSION['toast_message'] = 'Logged in successfully!';
            $_SESSION['toast_type'] = 'success';
            header('Location: ' . $redirect);
            exit;
        } else {
            $error = 'Invalid email or password. If you cannot get in, ask cafeteria staff to reset your password.';
        }
    }
}

$isLoggedIn = isset($_SESSION['customer_id']);
$customerName = $_SESSION['customer_name'] ?? '';
$customerEmail = $_SESSION['customer_email'] ?? '';
$authRedirectUrl = BASE_URL . '/customer_auth.php?redirect=' . urlencode(BASE_URL . '/index.php#menu');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Portal — Smart Serve</title>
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
            animation: cardEntrance 0.55s cubic-bezier(.2,.8,.2,1) both;
        }
        @keyframes cardEntrance {
            from { opacity: 0; transform: translateY(24px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .auth-tabs {
            position: relative;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: #f3f1ec;
            padding: 5px;
            border-radius: 999px;
            margin: 22px 0 24px;
        }
        .auth-tab-btn {
            position: relative;
            z-index: 2;
            border: 0;
            background: transparent;
            padding: 10px;
            font-size: 12px;
            font-weight: 800;
            color: #6b6861;
            cursor: pointer;
            transition: color 0.3s ease;
        }
        .auth-tab-btn.active { color: #fff; }
        .tab-glider {
            position: absolute;
            top: 5px;
            left: 5px;
            width: calc(50% - 5px);
            height: calc(100% - 10px);
            background: var(--ink);
            border-radius: 999px;
            transition: transform 0.35s cubic-bezier(.34, 1.56, .64, 1);
            z-index: 1;
        }
        .auth-tabs[data-active="signup"] .tab-glider {
            transform: translateX(100%);
        }
        .auth-form {
            display: none;
            animation: fadeSlide 0.35s ease both;
        }
        .auth-form.active { display: grid; gap: 14px; }
        @keyframes fadeSlide {
            from { opacity: 0; transform: translateX(10px); }
            to { opacity: 1; transform: translateX(0); }
        }
        .auth-field { display: grid; gap: 6px; font-size: 11px; font-weight: 800; color: #5e5a54; }
        .auth-field input {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #e3dfd8;
            border-radius: 12px;
            font-size: 13px;
            transition: border-color 0.25s, box-shadow 0.25s;
        }
        .auth-field input:focus {
            border-color: var(--orange);
            box-shadow: 0 0 0 4px rgba(244, 119, 33, 0.12);
            outline: none;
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
            transition: background 0.2s, color 0.2s;
            text-decoration: none;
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
<!-- NAVBAR -->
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
        <a href="index.php" class="brand">
            <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="Smart Serve Logo" style="height: 36px; width: auto;">
        </a>

        <div class="auth-tabs" id="authTabs" data-active="<?= $mode === 'signup' ? 'signup' : 'login' ?>">
            <div class="tab-glider"></div>
            <button type="button" class="auth-tab-btn <?= $mode !== 'signup' ? 'active' : '' ?>" data-target="login">Log In</button>
            <button type="button" class="auth-tab-btn <?= $mode === 'signup' ? 'active' : '' ?>" data-target="signup">Sign Up</button>
        </div>

        <?php if ($error): ?>
            <div class="alert error" style="margin: 0 0 16px;"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="auth-form <?= $mode !== 'signup' ? 'active' : '' ?>" id="loginForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
            <label class="auth-field">
                Email Address
                <input type="email" name="email" placeholder="name@gmail.com" required>
            </label>
            <label class="auth-field">
                Password
                <input type="password" name="password" placeholder="••••••••" required>
            </label>
            <button type="submit" class="btn btn-primary" style="width:100%; margin-top:6px;">
                Access My Account <span>→</span>
            </button>
        </form>

        <form method="POST" class="auth-form <?= $mode === 'signup' ? 'active' : '' ?>" id="signupForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="signup">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
            <label class="auth-field">
                Full Name
                <input type="text" name="name" maxlength="100" placeholder="Enter your Name" required>
            </label>
            <label class="auth-field">
                Email Address
                <input type="email" name="email" maxlength="120" placeholder="name@gmail.com" required>
            </label>
            <label class="auth-field">
                Create Password
                <input type="password" name="password" placeholder="Min 6 characters" minlength="6" required>
            </label>
            <button type="submit" class="btn btn-primary" style="width:100%; margin-top:6px;">
                Create Account <span>→</span>
            </button>
        </form>

        <div class="role-switcher">
            <p>Select your role or contact support:</p>
            <div class="role-buttons">
                <a href="<?= BASE_URL ?>/admin/login.php" class="role-btn">
                    🏛️ Admin
                </a>
                <span class="role-btn" style="color:#b34200; background:var(--soft-orange);">
                    👤 Customer
                </span>
            </div>
        </div>

        <div style="text-align:center; margin-top:16px;">
            <a href="index.php" class="back-link" style="font-size:11px; color:#6b6861; text-decoration:none;">← Back to Cafeteria Menu</a>
        </div>
    </div>
</div>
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

        <nav class="footer-column" aria-label="Student services">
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
    const tabsWrap = document.getElementById('authTabs');
    const btns = document.querySelectorAll('.auth-tab-btn');
    const loginForm = document.getElementById('loginForm');
    const signupForm = document.getElementById('signupForm');

    btns.forEach(btn => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.target;
            tabsWrap.dataset.active = target;
            btns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');

            loginForm.classList.toggle('active', target === 'login');
            signupForm.classList.toggle('active', target === 'signup');
        });
    });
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
