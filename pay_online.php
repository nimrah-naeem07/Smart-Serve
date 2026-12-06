<?php
// Smart Serve - DEMO Payment Gateway (simulated, no real money)
require_once __DIR__ . '/config.php';

if (!DEMO_PAYMENTS) {
    http_response_code(503);
    exit('Online payment is not available. Please pay at pickup.');
}

if (!isset($_SESSION['customer_id'])) {
    header('Location: ' . BASE_URL . '/customer_auth.php');
    exit;
}

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$stmt = $pdo->prepare("SELECT * FROM customer_orders WHERE token_code = ? AND customer_reward_id = ? AND payment_method = 'Online'");
$stmt->execute([$token, (int)$_SESSION['customer_id']]);
$order = $stmt->fetch();
if (!$order) { http_response_code(404); exit('Online order not found.'); }

$isPaid      = ($order['payment_status'] === 'Paid');
$isCancelled = ($order['order_status'] === 'Cancelled');
$canPay      = !$isPaid && !$isCancelled;

$error = '';
$step  = 'pay';               // pay -> otp -> done
$pendingKey = 'demo_pay_' . $order['id'];
if (isset($_SESSION[$pendingKey]) && $canPay) $step = 'otp';

const DEMO_OTP = '123456';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canPay) {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'pay') {
        $method = $_POST['method'] ?? '';
        $ok = true;
        if (!in_array($method, ['JazzCash', 'Easypaisa', 'Card'], true)) {
            $ok = false; $error = 'Please select a payment method.';
        } elseif ($method === 'Card') {
            $num = preg_replace('/\D/', '', $_POST['card_number'] ?? '');
            $exp = trim($_POST['card_exp'] ?? '');
            $cvv = trim($_POST['card_cvv'] ?? '');
            if (strlen($num) !== 16)                   { $ok = false; $error = 'Card number must be 16 digits.'; }
            elseif (!preg_match('#^(0[1-9]|1[0-2])/\d{2}$#', $exp)) { $ok = false; $error = 'Expiry must be MM/YY.'; }
            elseif (!preg_match('/^\d{3}$/', $cvv))    { $ok = false; $error = 'CVV must be 3 digits.'; }
            $ref = $ok ? 'Card ending ' . substr($num, -4) : '';   // full card number is never stored
        } else {
            $mob = preg_replace('/\D/', '', $_POST['mobile'] ?? '');
            if (!preg_match('/^03\d{9}$/', $mob)) { $ok = false; $error = 'Enter a valid mobile number (03XXXXXXXXX).'; }
            $ref = $ok ? $method . ' ' . substr($mob, 0, 4) . '*****' . substr($mob, -2) : '';
        }
        if ($ok) {
            $_SESSION[$pendingKey] = ['method' => $method, 'ref' => $ref];
            $step = 'otp';
        }
    }

    if ($action === 'otp' && isset($_SESSION[$pendingKey])) {
        $step = 'otp';
        if (trim($_POST['otp'] ?? '') !== DEMO_OTP) {
            $error = 'Wrong OTP. Please try again.';
        } else {
            $pend = $_SESSION[$pendingKey];
            try {
                $like = $pend['method'] === 'Card' ? '%' : '%' . substr($pend['method'], 0, 4) . '%';
                $a = $pdo->prepare("SELECT id FROM payment_accounts WHERE is_active = 1 AND provider_name LIKE ? ORDER BY id LIMIT 1");
                $a->execute([$like]);
                $accId = $a->fetchColumn();
                if (!$accId) $accId = $pdo->query("SELECT id FROM payment_accounts WHERE is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();

                $tid = 'DEMO' . strtoupper(bin2hex(random_bytes(5)));
                $pdo->beginTransaction();
                // Check again with the order locked: it may have been paid or cancelled since the page loaded
                $lock = $pdo->prepare("SELECT payment_method, payment_status, order_status FROM customer_orders WHERE id = ? FOR UPDATE");
                $lock->execute([(int)$order['id']]);
                $current = $lock->fetch();
                if (!$current || $current['payment_method'] !== 'Online' || $current['order_status'] === 'Cancelled'
                    || !in_array($current['payment_status'], ['Pending', 'Failed'], true)) {
                    throw new RuntimeException('Order can no longer be paid.');
                }
                $pdo->prepare("INSERT INTO payments (order_id, account_id, amount, transaction_ref, proof_path, status, verified_at, verified_by)
                               VALUES (?,?,?,?,?, 'Verified', NOW(), 'Demo Gateway')")
                    ->execute([(int)$order['id'], $accId ?: null, $order['total_amount'], $tid, $pend['ref']]);
                $pdo->prepare("UPDATE customer_orders SET payment_status = 'Paid' WHERE id = ?")->execute([(int)$order['id']]);
                $pdo->commit();
                unset($_SESSION[$pendingKey]);
                header('Location: ' . BASE_URL . '/pay_online.php?token=' . urlencode($token));
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Payment failed. Please refresh the page to see the latest order status.';
            }
        }
    }

    if ($action === 'cancel') {
        unset($_SESSION[$pendingKey]);
        header('Location: ' . BASE_URL . '/pay_online.php?token=' . urlencode($token));
        exit;
    }
}

if ($isPaid) $step = 'done';
$payRow = null;
if ($isPaid) {
    $q = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
    $q->execute([(int)$order['id']]);
    $payRow = $q->fetch();
}
// Check if customer is logged in via session
$isLoggedIn = !empty($_SESSION['customer_id']) || !empty($_SESSION['customer_email']) || !empty($_SESSION['user_id']);
$loggedInName = $_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? '';
$loggedInEmail = $_SESSION['customer_email'] ?? $_SESSION['user_email'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
  <head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Secure Payment | <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/footer.css">
<style>
*{box-sizing:border-box}
body.pay-online-page{
    font-family:'DM Sans',sans-serif;
    background:radial-gradient(ellipse at 90% 10%,#ffe2cc 0%,transparent 40%),
               radial-gradient(ellipse at 10% 90%,#fff0e5 0%,transparent 40%),
               var(--bg,#fffcf9);
    margin:0;
    padding:0;
    color:#1a1a1a;
    min-height:100vh;
    display:flex;
    flex-direction:column;
}
.pay-wrap{
    flex:1;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:40px 20px 64px;
}
.card{
    width:100%;
    max-width:450px;
    margin:auto;
    background:#ffffff;
    border:1px solid #fbd38d88;
    border-radius:24px;
    padding:28px 26px;
    box-shadow:0 14px 34px rgba(255,107,0,0.08);
}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.top strong{font-family:'Manrope',sans-serif;font-size:1.1rem;font-weight:800;color:#1a1a1a}
.badge{
    background:#fff0e5;
    color:#b34200;
    border:1px solid #fbd38d;
    font-size:.72rem;
    font-weight:800;
    letter-spacing:.6px;
    padding:4px 11px;
    border-radius:50px;
}
.amount{font-family:'Manrope',sans-serif;font-size:2.1rem;font-weight:800;color:#b34200;margin:4px 0;letter-spacing:-0.6px}
.token-line{color:#6b6861;font-size:.9rem;font-weight:500}
.token-line strong{color:#1a1a1a}
.tabs{display:flex;gap:8px;margin:18px 0}
.tab{
    flex:1;
    text-align:center;
    padding:10px 6px;
    border:2px solid #f0e6dc;
    background:#fffaf4;
    color:#5e5a54;
    border-radius:12px;
    cursor:pointer;
    font-weight:800;
    font-size:.85rem;
    transition:all .2s ease;
}
.tab:hover{border-color:#fbd38d;color:#b34200}
.tab.on{border-color:#ff6b00;background:#fff0e5;color:#b34200}
input[type=text],input[type=tel]{
    width:100%;
    padding:12px 14px;
    margin:6px 0 14px;
    border:1px solid #e3dfd8;
    background:#fffaf4;
    border-radius:12px;
    font-family:'DM Sans',sans-serif;
    font-size:.96rem;
    color:#1a1a1a;
    transition:border-color .2s,box-shadow .2s,background .2s;
}
input[type=text]:focus,input[type=tel]:focus{
    outline:none;
    border-color:#ff6b00;
    background:#ffffff;
    box-shadow:0 0 0 4px rgba(255,107,0,0.12);
}
.row{display:flex;gap:10px}.row>div{flex:1}
label{display:block;font-size:.78rem;font-weight:800;color:#5e5a54;letter-spacing:.2px}
.btn{
    background:linear-gradient(135deg, #b84500 0%, #c74e00 100%);
    color:#fff;
    border:0;
    padding:13px 18px;
    border-radius:12px;
    font-family:'DM Sans',sans-serif;
    font-weight:800;
    cursor:pointer;
    width:100%;
    font-size:.98rem;
    box-shadow:0 6px 18px rgba(255,107,0,0.25);
    transition:transform .2s ease,box-shadow .2s ease;
}
.btn:hover{transform:translateY(-1px);box-shadow:0 8px 22px rgba(255,107,0,0.32)}
.btn.gray{
    background:#fffaf4;
    color:#5e5a54;
    border:1px solid #e3dfd8;
    box-shadow:none;
    margin-top:8px;
}
.btn.gray:hover{background:#fff0e5;color:#1a1a1a;box-shadow:none}
.msg{padding:12px 14px;border-radius:12px;margin:14px 0;font-weight:600}
.err{background:#fff5f5;color:#9b2c2c;border:1px solid #fed7d7}
.ok{background:#f0fff4;color:#276749;border:1px solid #c6f6d5}
.hint{background:#fffaf4;color:#744210;border:1px solid #fbd38d;font-size:.86rem}
.demo{font-size:.76rem;color:#5a6779;text-align:center;margin-top:14px}
.check{font-size:3rem;text-align:center;margin-top:6px}
.track-link{display:inline-block;margin-top:6px;color:#b34200;font-weight:800;text-decoration:none}
.track-link:hover{text-decoration:underline}
.hide{display:none}
#overlay{
    position:fixed;
    inset:0;
    background:rgba(255,252,249,0.92);
    z-index:2000;
    display:none;
    align-items:center;
    justify-content:center;
    flex-direction:column;
    font-family:'DM Sans',sans-serif;
    font-weight:800;
    color:#1a1a1a;
}
.spin{width:44px;height:44px;border:5px solid #ffe2cc;border-top-color:#ff6b00;border-radius:50%;animation:s 1s linear infinite;margin-bottom:12px}
@keyframes s{to{transform:rotate(360deg)}}
.nav-links a:not(.btn-primary):hover{color:#b34200 !important;transform:translateY(-1px);transition:color .25s ease,transform .25s ease}
.nav-links a.btn-primary:hover{color:#ffffff !important;opacity:.9;transform:translateY(-1px);transition:opacity .25s ease,transform .25s ease}
</style></head>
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
</header><body class="pay-online-page">
<div class="pay-wrap">
<div class="card">
  <div class="top"><strong>Smart Serve Pay</strong><span class="badge">DEMO MODE</span></div>
  <div class="amount">Rs. <?= number_format((float)$order['total_amount'], 0) ?></div>
  <div class="token-line">Order token: <strong><?= e($order['token_code']) ?></strong></div>

<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>

<?php if ($step === 'done'): ?>
  <div class="check">✅</div>
  <div class="msg ok"><strong>Payment successful!</strong><br>Your order is confirmed and being prepared.<br>
  <small>Txn: <?= e($payRow['transaction_ref'] ?? '') ?></small></div>
  <p><a class="track-link" href="<?= BASE_URL ?>/order track/track_order.php?code=<?= urlencode($order['token_code']) ?>">Track order ↗</a></p>

<?php elseif ($isCancelled): ?>
  <div class="msg err">This order was cancelled.</div>

<?php elseif ($step === 'otp'): ?>
  <div class="msg hint">An OTP has been sent to your number.<br><strong>Demo OTP: <?= DEMO_OTP ?></strong></div>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input type="hidden" name="action" value="otp">
    <label>Enter OTP</label>
    <input type="text" name="otp" maxlength="6" inputmode="numeric" placeholder="6-digit OTP" required autofocus>
    <button class="btn" type="submit">Confirm Payment</button>
  </form>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>"><input type="hidden" name="action" value="cancel">
    <button class="btn gray" type="submit">Go back</button></form>

<?php else: ?>
  <form method="post" id="payForm">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input type="hidden" name="action" value="pay">
    <input type="hidden" name="method" id="method" value="JazzCash">
    <div class="tabs">
      <div class="tab on" data-m="JazzCash">JazzCash</div>
      <div class="tab" data-m="Easypaisa">Easypaisa</div>
      <div class="tab" data-m="Card">Card</div>
    </div>
    <div id="wallet">
      <label>Mobile account number</label>
      <input type="tel" name="mobile" id="mobile" maxlength="11" placeholder="03XXXXXXXXX">
    </div>
    <div id="card" class="hide">
      <label>Card number</label>
      <input type="text" name="card_number" id="cn" maxlength="19" placeholder="4242 4242 4242 4242">
      <div class="row">
        <div><label>Expiry</label><input type="text" name="card_exp" maxlength="5" placeholder="MM/YY"></div>
        <div><label>CVV</label><input type="text" name="card_cvv" maxlength="3" placeholder="123"></div>
      </div>
    </div>
    <button class="btn" type="submit">Pay Rs. <?= number_format((float)$order['total_amount'], 0) ?></button>
  </form>
  <div class="demo">🔒 Demo gateway: no real money is charged. Use any valid-looking number.</div>
<?php endif; ?>
</div>
</div>
<!-- FOOTER -->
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

<div id="overlay"><div class="spin"></div>Connecting to payment gateway...</div>
<script>
const tabs=document.querySelectorAll('.tab');
tabs.forEach(t=>t.onclick=()=>{
  tabs.forEach(x=>x.classList.remove('on')); t.classList.add('on');
  const m=t.dataset.m; document.getElementById('method').value=m;
  document.getElementById('wallet').classList.toggle('hide', m==='Card');
  document.getElementById('card').classList.toggle('hide', m!=='Card');
});
const cn=document.getElementById('cn');
if(cn) cn.oninput=()=>{cn.value=cn.value.replace(/\D/g,'').slice(0,16).replace(/(.{4})/g,'$1 ').trim();};
const f=document.getElementById('payForm');
if(f) f.addEventListener('submit',e=>{
  if(f.dataset.go) return;
  e.preventDefault();
  document.getElementById('overlay').style.display='flex';
  setTimeout(()=>{f.dataset.go=1;f.submit();},1500);
});
// Mobile Nav Toggle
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
</body></html>