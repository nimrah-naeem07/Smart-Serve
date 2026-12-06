<?php
require __DIR__ . '/config.php';

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();
$items = $pdo->query("SELECT f.*, c.name AS category_name FROM food_items f LEFT JOIN categories c ON c.id=f.category_id WHERE f.is_available=1 ORDER BY f.id DESC")->fetchAll();
$slots = $pdo->query("SELECT s.id, s.slot_label, s.capacity <= (SELECT COUNT(*) FROM customer_orders o WHERE o.pickup_slot_id = s.id AND o.created_at >= CURDATE() AND o.order_status <> 'Cancelled') AS is_full FROM pickup_slots s WHERE s.is_active=1 ORDER BY s.id")->fetchAll();
$openSlots = 0;
foreach ($slots as &$slot) {
    $slot['closed'] = slot_has_started($slot['slot_label']) ? 'passed' : ($slot['is_full'] ? 'full today' : '');
    if ($slot['closed'] === '') $openSlots++;
}
unset($slot);
// Set by place_order.php: the saved cart has been ordered
$clearCart = !empty($_SESSION['clear_cart']);
unset($_SESSION['clear_cart']);
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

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
<title>Smart Serve | Campus food, made easy</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/footer.css">
</head>
<body>
<header class="site-header">
  <a class="brand" href="<?= BASE_URL ?>/index.php">
    <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="Smart Serve Logo" style="height: 60px; width: auto;">
  </a>
  <link rel="icon" href="<?= BASE_URL ?>/assets/images/logo.png">
  <!-- Hamburger Button Patch -->
  <button class="menu-toggle" id="menuToggle" aria-label="Toggle Menu">☰</button>
 <nav class="nav-links" id="navLinks">
    <a href="#home" class="nav-item active" data-target="home">Home</a>
    <a href="#menu" class="nav-item" data-target="menu">Menu</a>
    <a href="<?= BASE_URL ?>/order track/track_order.php" class="nav-item">Track Order</a>
    <a href="<?= BASE_URL ?>/feedback.php" class="nav-item">Feedback</a>
    <?php if ($isLoggedIn): ?>
      <a href="<?= BASE_URL ?>/customer_dashboard.php" class="nav-admin" style="background:var(--soft-orange); border-color:var(--orange);">
        👤 <?= e(explode(' ', $customerName)[0]) ?> <span>→</span>
      </a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/customer_auth.php" class="nav-admin">
        👤 Login / Sign Up <span>→</span>
      </a>
    <?php endif; ?>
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
                🚫 Account Restricted:You have not picked up {$strikes} orders. Under the food waste policy, your ordering access has been blocked.
              </div>";
    } elseif ($strikes === 3) {
        echo "<div class='alert error' style='max-width:1160px; margin:20px auto; background:#fff0e5; color:#a94308; border:1px solid #f5b17e; font-weight:bold;'>
                ⚠️ Final Warning (3/4 Strikes):You have not collected your order 3 times. If your order remains uncollected next time, your account will be restricted!
              </div>";
    }
}
?>

<main>
<section class="hero section-wrap" id="home">
  <div class="hero-copy reveal">
    <div class="eyebrow"><span class="pulse-dot"></span> YOUR CAMPUS CAFÉ, REIMAGINED</div>
    <h1>Skip the queue.<br><span class="orange">Savour the moment.</span></h1>
    <p class="hero-text">Your class break is short. Your lunch shouldn't be a race. Pre-order your favourites and pick them up when you're ready.</p>
    <div class="hero-actions"><a class="btn btn-primary" href="#menu">Explore the menu <span>↗</span></a><a class="text-link" href="#how">How it works <span>↓</span></a></div>
    <div class="hero-proof"><div class="avatar-stack"><span>H</span><span>A</span><span>S</span><span>+</span></div><div><strong>Made for busy students</strong><small>Less waiting. More living.</small></div></div>
  </div>
  <div class="hero-visual reveal">
    <div class="hero-glow"></div>
    <div class="hero-image"><img src="https://images.unsplash.com/photo-1550547660-d9450f859349?auto=format&fit=crop&w=1200&q=90" alt="Fresh burger and fries"></div>
    <div class="floating-card order-float"><span class="float-icon">✓</span><div><strong>Order confirmed!</strong><small>Your break, back on track.</small></div></div>
    <div class="floating-card time-float"><span class="time-icon">◷</span><div><strong>Ready on your time</strong><small>Choose a pickup slot</small></div></div>
    <div class="hero-sticker">FRESH<br><span>FAST</span><br>FOR YOU</div>
  </div>
</section>

<section class="ticker"><div class="ticker-track"><span>GOOD FOOD, ZERO QUEUES</span><i>✳</i><span>YOUR TIME MATTERS</span><i>✳</i><span>ORDER AHEAD, EAT HAPPY</span><i>✳</i><span>GOOD FOOD, ZERO QUEUES</span><i>✳</i><span>YOUR TIME MATTERS</span><i>✳</i></div></section>

<section class="menu-section section-wrap" id="menu">
  <div class="section-heading reveal"><div><div class="eyebrow">THE GOOD STUFF</div><h2>Cravings, <span class="orange">sorted.</span></h2></div><p>Fresh picks for your next class break.<br>Choose your favourite and we'll handle the rest.</p></div>
  <?php if ($success): ?><div class="alert success"><?= e($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
  <div class="menu-toolbar reveal">
    <div class="category-tabs" id="categoryTabs"><button class="category-tab active" data-category="all">All items</button><?php foreach ($categories as $cat): ?><button class="category-tab" data-category="<?= e(strtolower($cat['name'])) ?>"><?= e($cat['name']) ?></button><?php endforeach; ?></div>
    <label class="search-box"><span>⌕</span><input id="menuSearch" type="search" placeholder="Find something delicious..." aria-label="Search menu"></label>
  </div>
  <div class="food-grid" id="foodGrid">
  <?php foreach ($items as $item): ?>
    <article class="food-card reveal" data-category="<?= e(strtolower($item['category_name'] ?? 'other')) ?>" data-name="<?= e(strtolower($item['name'])) ?>">
      <div class="food-photo">
        <img loading="lazy" src="<?= e($item['image_url'] ?: 'https://images.unsplash.com/photo-1546549032-9571cd6b27df?auto=format&fit=crop&w=900&q=80') ?>" alt="<?= e($item['name']) ?>" onerror="this.src='https://images.unsplash.com/photo-1546549032-9571cd6b27df?auto=format&fit=crop&w=900&q=80'">
        <span class="food-tag"><?= e($item['category_name'] ?? 'Fresh pick') ?></span>
        <?php if ((int)$item['stock_qty'] <= 5): ?><span class="stock-tag">Only <?= (int)$item['stock_qty'] ?> left</span><?php endif; ?>
      </div>
      <div class="food-info">
        <div class="food-title-row"><h3><?= e($item['name']) ?></h3><strong class="price">Rs. <?= number_format((float)$item['price'], 0) ?></strong></div>
        <p><?= e($item['description']) ?></p>
        <div class="food-card-bottom">
          <span class="availability"><i class="<?= (int)$item['stock_qty'] > 0 ? 'available-dot' : 'unavailable-dot' ?>"></i><?= (int)$item['stock_qty'] > 0 ? 'Available now' : 'Sold out' ?></span>
          <?php if ((int)$item['stock_qty'] <= 0): ?>
            <button class="add-btn" disabled>Sold out</button>
          <?php elseif (!$isLoggedIn): ?>
            <a href="<?= e($authRedirectUrl) ?>" class="add-btn" style="text-decoration:none; display:inline-flex; align-items:center; justify-content:center;">Add <span>+</span></a>
          <?php else: ?>
            <button class="add-btn" data-id="<?= (int)$item['id'] ?>" data-name="<?= e($item['name']) ?>" data-price="<?= e((string)$item['price']) ?>" data-stock="<?= min(MAX_OPEN_ITEMS, (int)$item['stock_qty']) ?>">Add <span>+</span></button>
          <?php endif; ?>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
  <?php if (!$items): ?><div class="empty-state">No menu items yet. Add food items from the admin portal.</div><?php endif; ?>
</section>

<section class="how-section" id="how"><div class="section-wrap">
  <div class="section-heading centered reveal"><div class="eyebrow">EASY AS 1, 2, EAT</div><h2>Your lunch, <span class="orange">on autopilot.</span></h2><p>Three simple steps from craving to collection.</p></div>
  <div class="steps-grid">
    <article class="step-card reveal"><span class="step-number">01</span><div class="step-icon">⌕</div><h3>Browse & choose</h3><p>Explore the menu, check availability, and add your favourites to the order.</p></article>
    <article class="step-card reveal"><span class="step-number">02</span><div class="step-icon">◷</div><h3>Pick your time</h3><p>Choose a pickup slot that fits between classes. No guessing, no queue.</p></article>
    <article class="step-card reveal"><span class="step-number">03</span><div class="step-icon">✓</div><h3>Collect & enjoy</h3><p>Get a unique order token, show it at the counter, and get back to your day.</p></article>
  </div>
</div></section>

<section class="benefits-section section-wrap" id="benefits"><div class="benefits-copy reveal"><div class="eyebrow">BUILT FOR CAMPUS LIFE</div><h2>More lunch.<br><span class="orange">Less logistics.</span></h2><p>Smart Serve keeps students moving and helps cafeteria teams stay one step ahead.</p><a class="btn btn-primary" href="#menu">Find your next favourite <span>↗</span></a></div>
<div class="benefit-list reveal"><div class="benefit-item"><span>01</span><div><h3>Less time in line</h3><p>Order before the break rush and spend more time on what matters.</p></div><b>↗</b></div><div class="benefit-item"><span>02</span><div><h3>Live stock awareness</h3><p>See what's available before ordering, helping avoid last-minute surprises.</p></div><b>↗</b></div><div class="benefit-item"><span>03</span><div><h3>Smarter café operations</h3><p>Organized orders, stock updates, and useful sales insights for staff.</p></div><b>↗</b></div></div></section>

<section class="cta-section"><div class="cta-inner section-wrap reveal"><div><div class="eyebrow">YOUR BREAK IS CALLING</div><h2>Make every minute<br><span>taste better.</span></h2></div><a href="#menu" class="btn btn-dark">Order something good <span>↗</span></a><div class="cta-orbit orbit-one"></div><div class="cta-orbit orbit-two"></div></div></section>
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
            <a href="#home">Home</a>
            <a href="#menu">Explore Menu</a>
            <a href="#benefits">About Us</a>
            <a href="#how">How It Works</a>
            
        </nav>

        <nav class="footer-column" aria-label="Student services">
            <h3>Customer Services</h3>
            <a href="#menu">Order Food</a>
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
            <a href="#menu" class="footer-order-btn">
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
        <a href="#home" class="footer-top" aria-label="Back to top">↑</a>
    </div>
</footer>

<?php if ($isLoggedIn): ?>
<div class="cart-dock" id="cartDock" aria-live="polite">
    <div>
        <div class="cart-count" id="cartCount">0</div>
        <div>
            <strong id="cartSummary">Your order</strong>
            <small id="cartSub">Nothing added yet</small>
        </div>
    </div>
    <button type="button" class="btn btn-primary" id="openCart" disabled>Review order <span>↗</span></button>
</div>

<div class="modal-backdrop" id="orderModal" aria-hidden="true">
    <div class="order-modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <button class="modal-close" id="closeCart" aria-label="Close">×</button>
        <div class="eyebrow">ONE LAST THING</div>
        <h2 id="modalTitle">Let's get you fed.</h2>
        
        <?php if (!empty($_SESSION['order_error'])): ?>
            <div style="background: #fef2f2; border: 1px solid #f87171; color: #dc2626; padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; font-size: 0.9rem; font-weight: 600; width: 100%; box-sizing: border-box;">
                <?= htmlspecialchars($_SESSION['order_error'], ENT_QUOTES, 'UTF-8') ?>
                <?php unset($_SESSION['order_error']); ?>
            </div>
        <?php endif; ?>

        <form action="<?= BASE_URL ?>/place_order.php" method="post" id="orderForm">
            <?= csrf_field() ?>
            <div id="cartLines" class="cart-lines"></div>
            <div class="cart-total"><span>Total</span><strong id="cartTotal">Rs. 0</strong></div>
            <input type="hidden" name="cart_json" id="cartJson">
            
            <div style="background:#fffaf4; border:1px solid #f2c6a5; padding:10px 14px; border-radius:12px; margin-bottom:14px; font-size:12px; color:#5e5a54;">
                Ordering as <strong style="color:#171717;"><?= e($customerName) ?></strong> (<?= e($customerEmail) ?>)
            </div>
            
            <?php if (!$openSlots): ?>
            <div style="background:#fff0e5; color:#a94308; padding:10px 14px; border-radius:12px; margin-bottom:14px; font-size:12px; font-weight:700;">No pickup times are left today. Please order again tomorrow.</div>
            <?php endif; ?>
            <div class="form-grid">
                <label>Pickup time 
                    <select name="pickup_slot_id" required>
                        <option value="">Choose a slot</option>
                        <?php foreach ($slots as $slot): ?>
                            <option value="<?= $slot['id'] ?>" <?= $slot['closed'] ? 'disabled' : '' ?>><?= htmlspecialchars($slot['slot_label']) ?><?= $slot['closed'] ? ' (' . $slot['closed'] . ')' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Payment method 
                    <select name="payment_method">
                        <option value="Cash">Cash at pickup</option>
                        <?php if (DEMO_PAYMENTS): ?><option value="Online">Online payment (Bank / Wallet)</option><?php endif; ?>
                    </select>
                </label>
            </div>
            
            <label style="display: flex; align-items: center; gap: 8px; margin: 12px 0; font-size: 11px; font-weight: 700;">
                <input type="checkbox" name="use_rewards" value="1" data-discount="<?= REWARD_DISCOUNT ?>" style="width: 16px; height: 16px;"> Use <?= REWARD_POINTS_COST ?> reward points for Rs. <?= REWARD_DISCOUNT ?> off
            </label>

            <div id="rewardMsg" style="display:none; background:#fff0e5; color:#a94308; padding:10px 12px; border-radius:10px; font-size:12px; font-weight:700; margin-bottom:10px; width: 100%; box-sizing: border-box;"></div>
            <button type="submit" class="btn btn-primary submit-order" <?= $openSlots ? '' : 'disabled' ?>>Place pre-order <span>↗</span></button>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
    window.IS_LOGGED_IN = <?= json_encode($isLoggedIn) ?>;
    window.CUSTOMER_ID = <?= (int)($_SESSION['customer_id'] ?? 0) ?>;
    window.CLEAR_CART = <?= json_encode($clearCart) ?>;
    window.CUSTOMER_EMAIL = <?= json_encode($customerEmail) ?>;
    window.AUTH_URL = <?= json_encode($authRedirectUrl) ?>;
</script>

<?php if ($isLoggedIn && !empty($_SESSION['order_error'])): ?>

<?php endif; ?>

<script src="<?= BASE_URL ?>/assets/js/app.js?v=7"></script>
<script>
   window.addEventListener('DOMContentLoaded', () => {
    // Check if the URL specifically requests the modal to open (e.g., after an order action)
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('open_modal') === '1') {
        const modal = document.getElementById('orderModal');
        if (modal) {
            modal.classList.add('open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('modal-open');
        }
    }
});
   // Smooth Scroll Active Link Highlighter with Glow
    document.addEventListener('DOMContentLoaded', () => {
        const sections = document.querySelectorAll('section[id], div[id]');
        const navLinks = document.querySelectorAll('.nav-links .nav-item[data-target]');

        function updateActiveNavOnScroll() {
            const scrollPosition = window.scrollY + 250; // Offset threshold

            sections.forEach(section => {
                const sectionTop = section.offsetTop;
                const sectionHeight = section.offsetHeight;
                const sectionId = section.getAttribute('id');

                if (scrollPosition >= sectionTop && scrollPosition < sectionTop + sectionHeight) {
                    navLinks.forEach(link => {
                        link.classList.remove('active');
                        if (link.getAttribute('data-target') === sectionId) {
                            link.classList.add('active');
                        }
                    });
                }
            });
        }

        window.addEventListener('scroll', updateActiveNavOnScroll);
    });
</script>
<?php require_once __DIR__ . '/includes/toast.php'; ?>
</body>
</html>

