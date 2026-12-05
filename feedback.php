<?php
session_start();
require_once 'config.php';

// Check if customer is logged in via session
$isLoggedIn = !empty($_SESSION['customer_id']) || !empty($_SESSION['customer_email']) || !empty($_SESSION['user_id']);
$loggedInName = $_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? '';
$loggedInEmail = $_SESSION['customer_email'] ?? $_SESSION['user_email'] ?? '';

$submittedSuccess = false;
$serverError = '';
$showLoginPopup = false;

// Handle Feedback Deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    header('Content-Type: application/json');
    $feedbackId = (int)($_POST['feedback_id'] ?? 0);

    if (!$isLoggedIn || empty($loggedInName)) {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }

    try {
        // Verify ownership before deleting
        $checkStmt = $pdo->prepare("SELECT customer_name FROM feedback WHERE id = ?");
        $checkStmt->execute([$feedbackId]);
        $reviewOwner = $checkStmt->fetchColumn();

        if ($reviewOwner && trim($reviewOwner) === trim($loggedInName)) {
            $delStmt = $pdo->prepare("DELETE FROM feedback WHERE id = ?");
            $delStmt->execute([$feedbackId]);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'You can only delete your own feedback.']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'Database error']);
    }
    exit;
}





// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    $submittedEmail = trim($_POST['customer_email'] ?? '');
    
    if (!$isLoggedIn || empty($submittedEmail)) {
        $serverError = 'You must be logged in to submit feedback. Please log in first!';
        $showLoginPopup = true;
    } else {
        $activeEmail = $loggedInEmail !== '' ? $loggedInEmail : $submittedEmail;
        $validCustomer = false;
        try {
            $checkStmt = $pdo->prepare("SELECT customer_name FROM customer_rewards WHERE email = ? UNION SELECT customer_name FROM customer_orders WHERE customer_email = ? LIMIT 1");
            $checkStmt->execute([$activeEmail, $activeEmail]);
            $dbCustomer = $checkStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($dbCustomer || ($isLoggedIn && $submittedEmail === $loggedInEmail)) {
                $validCustomer = true;
                if (empty($loggedInName) && !empty($dbCustomer['customer_name'])) {
                    $loggedInName = $dbCustomer['customer_name'];
                }
            }
        } catch (PDOException $e) {
            if ($isLoggedIn && $submittedEmail === $loggedInEmail) {
                $validCustomer = true;
            }
        }

        if (!$validCustomer) {
            $serverError = 'This email does not match your active login session. Please log in!';
            $showLoginPopup = true;
        } else {
            $customerName = trim($_POST['customer_name'] ?? $loggedInName);
            if ($customerName === '') {
                $customerName = 'Verified Student';
            }
            $category = trim($_POST['category'] ?? 'Food Quality');
            $tokenCode = trim($_POST['token_code'] ?? '');
            $rating = (int)($_POST['rating'] ?? 0);
            $rawComments = trim($_POST['comments'] ?? '');

            if ($rating < 1 || $rating > 5) {
                $serverError = 'Please select a star rating between 1 and 5.';
            } elseif ($rawComments === '') {
                $serverError = 'Please enter your detailed feedback.';
            } else {
                $metaParts = ["[$category]"];
                if ($tokenCode !== '') {
                    $metaParts[] = "(Token: $tokenCode)";
                }
                $finalComment = implode(' ', $metaParts) . ' ' . mb_substr($rawComments, 0, 300);

                try {
                    $stmt = $pdo->prepare("INSERT INTO feedback (customer_name, rating, comments, likes, dislikes) VALUES (?, ?, ?, 0, 0)");
                    $stmt->execute([$customerName, $rating, $finalComment]);
                    $submittedSuccess = true;
                } catch (PDOException $e) {
                    $serverError = 'Could not save feedback. Please try again.';
                }
            }
        }
    }
}

// Fetch reviews dynamically from the database
$reviews = [];
try {
   $result = $pdo->query("SELECT id, customer_name, rating, comments, created_at FROM feedback ORDER BY id DESC LIMIT 5");
    if ($result) {
        $reviews = $result->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    // Keep empty if query fails
}

// Default reviews if the database is empty
if (empty($reviews)) {
    $reviews = [
        [
            'id' => 1,
            'rating' => 5,
            'customer_name' => 'Nimrah Naeem',
            'comments' => '[Food Quality] Fresh & Delicious!',
            'likes' => 12,
            'dislikes' => 1,
            'created_at' => '2026-11-14 10:30:00'
        ],
        [
            'id' => 2,
            'rating' => 5,
            'customer_name' => 'Nimrah Naeem',
            'comments' => '[Order Speed] Average experience...',
            'likes' => 8,
            'dislikes' => 0,
            'created_at' => '2026-11-12 14:15:00'
        ],
        [
            'id' => 3,
            'rating' => 4,
            'customer_name' => 'Alina',
            'comments' => '[Food Quality] Fresh & Delicious! Super Fast Service!',
            'likes' => 15,
            'dislikes' => 2,
            'created_at' => '2026-11-12 09:00:00'
        ]
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback — Smart Serve Campus Café</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/footer.css">
    <style>
        .fb-page { min-height: 100vh; background: var(--bg, #fbf9f5); }
        .fb-container { width: min(860px, calc(100% - 36px)); margin: 0 auto 85px; position: relative; z-index: 20; }
        
        /* Hero Section with Café Image Background */
        .fb-hero-wrap {
            position: relative;
            background: linear-gradient(to bottom, rgba(23, 16, 12, 0.75), rgba(23, 16, 12, 0.95)), #1a1a1a;
            padding: 90px 20px 140px;
            text-align: center;
            overflow: hidden;
            border-bottom: 1px solid #222;
        }
        .fb-hero-bg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            opacity: 0.30;
            z-index: 1;
        }
        .fb-hero-content {
            position: relative;
            z-index: 10;
            max-width: 760px;
            margin: 0 auto;
        }
        .fb-hero-content .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(230, 92, 0, 0.2);
            border: 1px solid rgba(230, 92, 0, 0.4);
            color: #ff8e3c;
            font-weight: 800;
            font-size: 11px;
            padding: 6px 16px;
            border-radius: 999px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 16px;
            backdrop-filter: blur(4px);
        }
        .fb-hero-content h1 {
            font: 800 clamp(30px, 4.5vw, 48px)/1.15 'Manrope', sans-serif;
            color: #ffffff;
            letter-spacing: -1px;
            margin: 0 0 14px;
        }
        .fb-hero-content h1 span { color: #ff6b00; }
        .fb-hero-content p { color: #d1d5db; font-size: 15px; line-height: 1.7; margin: 0; }

        /* Form Card */
        .fb-card { 
            background: #fff; 
            border: 1px solid var(--line, #e3dfd8); 
            border-radius: 24px; 
            padding: 40px; 
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.12); 
            margin-top: -70px;
        }
        .fb-group { margin-bottom: 22px; }
        .fb-label { display: block; font-size: 12px; font-weight: 800; color: #5e5a54; margin-bottom: 8px; }
        
        .star-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .star-btn { width: 44px; height: 44px; border-radius: 12px; border: 1px solid #e3dfd8; background: #faf9f6; font-size: 21px; color: #c9c4bc; cursor: pointer; transition: .2s; }
        .star-btn.active, .star-btn:hover { background: var(--soft-orange, #fff0e5); border-color: var(--orange, #ff6b00); color: var(--orange, #ff6b00); transform: translateY(-2px); }
        .rating-hint { font-size: 12px; color: #ff6b00; font-weight: 700; margin-left: 4px; }
        
        .cat-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .cat-pill { padding: 9px 16px; border-radius: 999px; border: 1px solid #e3dfd8; background: #fff; font-size: 12px; font-weight: 700; color: #555; cursor: pointer; transition: .2s; }
        .cat-pill.active { background: #171717; border-color: #171717; color: #fff; }
        
        .fb-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .fb-input, .fb-textarea { width: 100%; padding: 13px 16px; border: 1px solid #e3dfd8; border-radius: 12px; font-family: inherit; font-size: 13px; color: #171717; background: #faf9f6; transition: border-color 0.2s, box-shadow 0.2s; }
        .fb-input:focus, .fb-textarea:focus { border-color: #ff6b00; box-shadow: 0 0 0 4px rgba(255, 107, 0, 0.12); outline: none; background: #fff; }
        
        .char-row { display: flex; justify-content: flex-end; font-size: 11px; color: #8b867d; margin-top: 6px; font-weight: 600; }
        .quick-tags { display: flex; flex-wrap: wrap; gap: 8px; }
        .quick-tag { border: 0; background: #fff0e5; color: #a94308; border-radius: 999px; padding: 7px 14px; font-size: 11px; font-weight: 700; cursor: pointer; transition: .2s; }
        .quick-tag:hover { background: #ff6b00; color: #fff; }

        /* Modal Overlays */
        .fb-modal-overlay { position: fixed; inset: 0; background: rgba(16, 16, 16, 0.65); backdrop-filter: blur(6px); display: none; place-items: center; z-index: 1000; padding: 20px; }
        .fb-modal-overlay.show { display: grid; }
        .fb-modal-box { background: #fff; border-radius: 24px; max-width: 420px; width: 100%; padding: 36px 30px; text-align: center; box-shadow: 0 24px 60px rgba(0, 0, 0, 0.25); animation: fbPopIn 0.25s ease; }
        .fb-modal-icon { width: 60px; height: 60px; border-radius: 18px; margin: 0 auto 16px; display: grid; place-items: center; font-size: 28px; }
        .fb-modal-icon.success { background: #e5f5e8; color: #298347; }
        .fb-modal-icon.warn { background: #fff0e5; color: #ff6b00; }
        .fb-modal-box h3 { font: 800 22px 'Manrope', sans-serif; margin: 0 0 8px; color: #171717; }
        .fb-modal-box p { font-size: 13px; color: #666; line-height: 1.7; margin: 0 0 24px; }
        .fb-modal-actions { display: flex; gap: 12px; justify-content: center; }
        .btn-outline-pill { padding: 12px 20px; border-radius: 999px; border: 1px solid #dcd8d0; background: #fff; font-size: 12px; font-weight: 800; cursor: pointer; color: #333; }
        @keyframes fbPopIn { from { opacity: 0; transform: translateY(14px) scale(0.97); } to { opacity: 1; transform: translateY(0) scale(1); } }

        /* DRAFT STYLING: Reviews directly on page background (No card wrapper) */
        .testimonials-sec { margin-top: 60px; padding: 20px 10px; background: transparent; border: none; box-shadow: none; }
        .testimonials-head { text-align: center; margin-bottom: 35px; }
        .testimonials-head h2 { font: 800 32px 'Manrope', sans-serif; letter-spacing: -1.2px; margin: 6px 0 6px; color: #171717; }
        .testimonials-head p { font-size: 13px; color: #77736c; margin: 0; }
        
        .review-item { padding: 22px 0; border-bottom: 1px solid #e8e3dc; }
        .review-item:last-child { border-bottom: none; }
        
        .review-header { display: flex; align-items: center; gap: 14px; margin-bottom: 8px; }
        .review-avatar { width: 42px; height: 42px; border-radius: 50%; background: #fde8d7; color: #d95c00; font-weight: 800; font-size: 14px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .review-meta { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; width: 100%; }
        .review-name { font-weight: 800; font-size: 14px; color: #171717; }
        .review-badge { background: #fef3c7; color: #92400e; font-size: 10px; font-weight: 800; padding: 3px 8px; border-radius: 999px; }
        .review-rating { color: #f59e0b; font-size: 13px; font-weight: 700; }
        .review-date { font-size: 11px; color: #888; margin-left: auto; }
        
        .review-body { font-size: 13.5px; color: #444; line-height: 1.6; margin: 0 0 10px 56px; }
        /* Navigation Links Hover Effect */
.nav-links a:not(.btn-primary):hover {
    color: #ff6b00 !important;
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
        
        

        /* Mobile Responsive Header Styles */
        .menu-toggle { display: none; }
        @media (max-width: 768px) {
            .site-header { padding: 14px 20px !important; }
            .nav-links {
                display: none !important;
                position: absolute;
                top: 100%;
                left: 0;
                width: 100%;
                background: #fff8f2;
                flex-direction: column !important;
                padding: 20px;
                box-shadow: 0 10px 20px rgba(0,0,0,0.08);
                border-bottom: 1px solid rgba(0,0,0,0.05);
                gap: 16px !important;
            }
            .nav-links.nav-open { display: flex !important; }
            .menu-toggle {
                display: block !important;
                background: none;
                border: 0;
                font-size: 24px;
                cursor: pointer;
                color: #171717;
            }
            .fb-grid-2 { grid-template-columns: 1fr; }
            .review-body, .review-actions { margin-left: 0; }
        }
        .nav-links a[href*="feedback.php"] {
    color: #ff6b00 !important;
    font-weight: 700 !important;
}

        /* Meatball Menu Styles */
        .review-item { position: relative; }
        .meatball-container { position: relative; margin-left: auto; }
        .meatball-btn { background: none; border: 0; font-size: 18px; font-weight: 800; cursor: pointer; color: #777; padding: 4px 8px; border-radius: 6px; }
        .meatball-btn:hover { background: #f3f1ec; color: #171717; }
        .meatball-dropdown { display: none; position: absolute; right: 0; top: 100%; background: #fff; border: 1px solid #e3dfd8; border-radius: 10px; box-shadow: 0 8px 20px rgba(0,0,0,0.1); padding: 6px; z-index: 50; min-width: 110px; }
        .meatball-dropdown.show { display: block; }
        .delete-option-btn { background: none; border: 0; width: 100%; text-align: left; padding: 8px 12px; font-size: 12px; font-weight: 700; color: #ff6b00; border-radius: 6px; cursor: pointer; display: flex; align-items: center; gap: 6px; }
        .delete-option-btn:hover { background: #fef2f2; }
    </style>
</head>
<body class="fb-page">

<!-- NAVBAR -->
<header class="site-header" style="background: #fff8f2 !important; border-bottom: 1px solid rgba(0, 0, 0, 0.05) !important; padding: 18px 40px !important; display: flex !important; justify-content: space-between !important; align-items: center !important; position: sticky !important; top: 0 !important; z-index: 1000 !important; box-shadow: 0 2px 10px rgba(0,0,0,0.02) !important;">
  <a class="brand" href="<?= BASE_URL ?>/index.php" style="display: flex !important; align-items: center !important; text-decoration: none !important;">
    <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="Smart Serve Logo" style="height: 60px; width: auto;">
  </a>
  <link rel="icon" href="logo.png">
  <button class="menu-toggle" id="menuToggle" aria-label="Toggle Menu">☰</button>
  <nav class="nav-links" id="navLinks" style="display: flex !important; align-items: left !important; gap: 28px !important;">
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

<!-- HERO SECTION -->
<div class="fb-hero-wrap">
    <img src="https://images.unsplash.com/photo-1554118811-1e0d58224f24?q=80&w=2000&auto=format&fit=crop" alt="Café Ambience" class="fb-hero-bg">
    <div class="fb-hero-content">
        <div class="eyebrow"><span class="pulse-dot" style="width:6px;height:6px;background:#ff6b00;border-radius:50%;display:inline-block;"></span> We Value Your Voice</div>
        <h1>Help Us Make <span>Smart Serve</span> Better!</h1>
        <p>Had a great meal or noticed something we can improve? Share your feedback with us and help elevate your campus dining experience.</p>
    </div>
</div>

<main class="fb-container">
    <section class="fb-card">
        <?php if ($serverError !== '' && !$showLoginPopup): ?>
            <div class="alert error" style="margin-bottom: 20px; background: #fef2f2; border: 1px solid #f87171; color: #dc2626; padding: 12px 16px; border-radius: 12px; font-size: 13px; font-weight: 600;">
                ⚠ <?= htmlspecialchars($serverError) ?>
            </div>
        <?php endif; ?>

        <form id="feedbackForm" method="POST" action="feedback.php">
            <input type="hidden" name="rating" id="ratingInput" value="5">
            <input type="hidden" name="category" id="categoryInput" value="Food Quality">

            <div class="fb-group text-center bg-gradient-to-b from-gray-50/80 to-white p-6 rounded-2xl border border-gray-100" style="background:#faf9f6; padding:24px; border-radius:16px; border:1px solid #eee;">
                <label class="fb-label" style="font-size:15px; color:#171717; margin-bottom:12px;">How was your experience overall? *</label>
                <div class="star-row justify-center" id="starPicker" style="justify-content:center;">
                    <button type="button" class="star-btn active" data-val="1">★</button>
                    <button type="button" class="star-btn active" data-val="2">★</button>
                    <button type="button" class="star-btn active" data-val="3">★</button>
                    <button type="button" class="star-btn active" data-val="4">★</button>
                    <button type="button" class="star-btn active" data-val="5">★</button>
                </div>
                <span class="rating-hint inline-block mt-2" id="ratingHint">🤩 Outstanding - Absolutely loved it!</span>
            </div>

            <div class="fb-group">
                <label class="fb-label">What is this regarding?</label>
                <div class="cat-row" id="catPills">
                    <button type="button" class="cat-pill active" data-cat="Food Quality">🍔 Food Quality</button>
                    <button type="button" class="cat-pill" data-cat="Order Speed">⚡ Order Speed</button>
                    <button type="button" class="cat-pill" data-cat="Cleanliness">✨ Cleanliness</button>
                    <button type="button" class="cat-pill" data-cat="Staff Behavior">😊 Staff Behavior</button>
                    <button type="button" class="cat-pill" data-cat="App Portal">📱 App Portal</button>
                </div>
            </div>

            <div class="fb-grid-2 fb-group">
                <div>
                    <label class="fb-label" for="token_code">Order Token / ID (Optional)</label>
                    <input class="fb-input" type="text" id="token_code" name="token_code" placeholder="e.g. SS1042">
                </div>
                <div>
                    <label class="fb-label" for="customer_email">Your Email </label>
                    <input class="fb-input" type="email" id="customer_email" name="customer_email"
                           value="<?= htmlspecialchars($loggedInEmail) ?>"
                           placeholder="Enter your login email" required <?= $isLoggedIn && $loggedInEmail ? 'readonly' : '' ?>>
                </div>
            </div>

            <div class="fb-group">
                <label class="fb-label" for="customer_name">Your Name *</label>
                <input class="fb-input" type="text" id="customer_name" name="customer_name"
                       value="<?= htmlspecialchars($loggedInName) ?>"
                       placeholder="Your Name" required>
            </div>

            <div class="fb-group">
                <label class="fb-label" for="comments">Your Detailed Feedback *</label>
                <textarea class="fb-textarea" id="comments" name="comments" rows="4" maxlength="300" required
                          placeholder="Share your thoughts about your order or experience..."></textarea>
                <div class="char-row"><span id="charCount">0</span> / 300</div>
            </div>

            <div class="fb-group">
                <label class="fb-label">Quick Tags (Click to add to comments)</label>
                <div class="quick-tags">
                    <button type="button" class="quick-tag" data-tag="Fresh & Delicious!">+ Fresh & Delicious!</button>
                    <button type="button" class="quick-tag" data-tag="Super Fast Service!">+ Super Fast Service!</button>
                    <button type="button" class="quick-tag" data-tag="Great Portion">+ Great Portion</button>
                    <button type="button" class="quick-tag" data-tag="Long Wait Time">+ Long Wait Time</button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%; padding:14px; font-size:15px; border-radius:12px;">
                Submit Feedback <span>→</span>
            </button>
        </form>
    </section>

    <!-- DRAFT STYLE REVIEWS SECTION (Directly on Page Background) -->
    <section class="testimonials-sec">
        <div class="testimonials-head">
            <h2>What fellow Customers say.</h2>
            <p>Real reviews from campus foodies using Smart Serve.</p>
        </div>

        <div style="margin-top: 25px;">
            <?php foreach ($reviews as $rev): ?>
    <?php
        $name = $rev['customer_name'] ?? 'Student';
        $words = explode(' ', trim($name));
        $initials = strtoupper(mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : ''));
        if (!$initials) $initials = 'SS';
        
        $rating = (int)($rev['rating'] ?? 5);
        $revId = (int)($rev['id'] ?? 0);
        $timeAgo = isset($rev['created_at']) ? date('M j, Y', strtotime($rev['created_at'])) : 'Recently';
        
        // Check if current logged-in user owns this review
        $isOwner = $isLoggedIn && !empty($loggedInName) && (trim($loggedInName) === trim($name));
    ?>
    <div class="review-item" id="review-<?= $revId ?>">
        <div class="review-header">
            <div class="review-avatar"><?= htmlspecialchars($initials) ?></div>
            <div class="review-meta">
                <span class="review-name"><?= htmlspecialchars($name) ?></span>
                <span class="review-badge">Verified Customer</span>
                <span class="review-rating"><?= $rating ?> ★</span>
                <span class="review-date"><?= htmlspecialchars($timeAgo) ?></span>
                
                <?php if ($isOwner): ?>
                    <div class="meatball-container">
                        <button type="button" class="meatball-btn" onclick="toggleMeatball(event, <?= $revId ?>)" aria-label="Options">⋮</button>
                        <div class="meatball-dropdown" id="dropdown-<?= $revId ?>">
                            <button type="button" class="delete-option-btn" onclick="confirmDelete(<?= $revId ?>)">
                                🗑 Delete
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="review-body">
            <?= htmlspecialchars($rev['comments']) ?>
        </div>
    </div>
<?php endforeach; ?>
        </div>
    </section>
</main>

<!-- Login Required Popup Modal -->
<div class="fb-modal-overlay <?= $showLoginPopup ? 'show' : '' ?>" id="loginPopupModal" aria-hidden="<?= $showLoginPopup ? 'false' : 'true' ?>">
    <div class="fb-modal-box" role="dialog" aria-modal="true" aria-labelledby="loginPopupTitle">
        <div class="fb-modal-icon warn">🔒</div>
        <h3 id="loginPopupTitle">Login Required</h3>
        <p><?= htmlspecialchars($serverError !== '' ? $serverError : 'You must be logged in to submit feedback. Please log in or sign up first!') ?></p>
        <div class="fb-modal-actions">
            <button type="button" class="btn-outline-pill" id="closeLoginPopup">Cancel</button>
            <a href="customer_auth.php?redirect=feedback.php" class="btn btn-primary" style="text-decoration:none; padding:12px 20px; border-radius:999px;">Login Now <span>→</span></a>
        </div>
    </div>
</div>

<!-- Success Popup Modal -->
<div class="fb-modal-overlay <?= $submittedSuccess ? 'show' : '' ?>" id="successPopupModal" aria-hidden="<?= $submittedSuccess ? 'false' : 'true' ?>">
    <div class="fb-modal-box" role="dialog" aria-modal="true" aria-labelledby="successPopupTitle">
        <div class="fb-modal-icon success">✓</div>
        <h3 id="successPopupTitle">Feedback Submitted!</h3>
        <p>Thank you for helping us improve Smart Serve. Your response has been saved to our database.</p>
        <div class="fb-modal-actions">
            <button type="button" class="btn btn-primary" id="closeSuccessPopup" style="width:100%; padding:12px; border-radius:12px;">Continue to Page</button>
        </div>
    </div>
</div>
<!-- Delete Confirmation Modal -->
<div class="fb-modal-overlay" id="deleteConfirmModal" aria-hidden="true">
    <div class="fb-modal-box" role="dialog" aria-modal="true">
        <div class="fb-modal-icon warn">⚠</div>
        <h3>Delete Feedback</h3>
        <p>Do you want to delete this feedback?</p>
        <div class="fb-modal-actions">
            <button type="button" class="btn-outline-pill" id="cancelDeleteBtn">No</button>
            <button type="button" class="btn btn-primary" id="confirmDeleteBtn" style="background:#ff6b00; border-color:#dc2626;">Yes, Delete</button>
        </div>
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

<script>
    window.IS_LOGGED_IN = <?= $isLoggedIn ? 'true' : 'false' ?>;
    window.LOGGED_IN_EMAIL = "<?= htmlspecialchars($loggedInEmail) ?>";

    const feedbackForm = document.getElementById('feedbackForm');
    const loginPopup = document.getElementById('loginPopupModal');
    const closeLoginPopup = document.getElementById('closeLoginPopup');
    const successPopup = document.getElementById('successPopupModal');
    const closeSuccessPopup = document.getElementById('closeSuccessPopup');
    const emailInput = document.getElementById('customer_email');

    // Client-side verification before submit
    feedbackForm.addEventListener('submit', function (e) {
        const enteredEmail = emailInput.value.trim();
        
        if (!window.IS_LOGGED_IN || enteredEmail === "") {
            e.preventDefault();
            loginPopup.classList.add('show');
            loginPopup.setAttribute('aria-hidden', 'false');
            return;
        }
    });

    if (closeLoginPopup) {
        closeLoginPopup.addEventListener('click', () => {
            loginPopup.classList.remove('show');
            loginPopup.setAttribute('aria-hidden', 'true');
        });
    }

    if (closeSuccessPopup) {
        closeSuccessPopup.addEventListener('click', () => {
            successPopup.classList.remove('show');
            successPopup.setAttribute('aria-hidden', 'true');
        });
    }

    // Like / Dislike AJAX handler
   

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

    // Star Rating Picker
    const starBtns = document.querySelectorAll('.star-btn');
    const ratingInput = document.getElementById('ratingInput');
    const ratingHint = document.getElementById('ratingHint');
    const ratingTexts = {
        1: "😞 Poor - Needs major improvement",
        2: "😕 Fair - Room for improvement",
        3: "😊 Good - Met expectations",
        4: "😃 Great - Really enjoyed it!",
        5: "🤩 Outstanding - Absolutely loved it!"
    };

    starBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const val = Number(btn.dataset.val);
            ratingInput.value = val;
            ratingHint.textContent = ratingTexts[val] || '';
            starBtns.forEach(s => s.classList.toggle('active', Number(s.dataset.val) <= val));
        });
    });

    // Category Pills
    const catPills = document.querySelectorAll('.cat-pill');
    const categoryInput = document.getElementById('categoryInput');
    catPills.forEach(pill => {
        pill.addEventListener('click', () => {
            catPills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            categoryInput.value = pill.dataset.cat;
        });
    });

    // Character Counter & Quick Tags
    const commentsBox = document.getElementById('comments');
    const charCount = document.getElementById('charCount');
    commentsBox.addEventListener('input', () => {
        charCount.textContent = commentsBox.value.length;
    });

    document.querySelectorAll('.quick-tag').forEach(tag => {
        tag.addEventListener('click', () => {
            const text = tag.dataset.tag;
            const current = commentsBox.value.trim();
            const updated = current ? `${current} ${text}` : text;
            commentsBox.value = updated.slice(0, 300);
            charCount.textContent = commentsBox.value.length;
        });
    });

    // Meatball Menu & Delete Logic
    let feedbackToDelete = null;
    const deleteModal = document.getElementById('deleteConfirmModal');
    const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
    const cancelDeleteBtn = document.getElementById('cancelDeleteBtn');

    function toggleMeatball(event, id) {
        event.stopPropagation();
        document.querySelectorAll('.meatball-dropdown').forEach(d => {
            if (d.id !== 'dropdown-' + id) d.classList.remove('show');
        });
        const dropdown = document.getElementById('dropdown-' + id);
        if (dropdown) dropdown.classList.toggle('show');
    }

    window.addEventListener('click', () => {
        document.querySelectorAll('.meatball-dropdown').forEach(d => d.classList.remove('show'));
    });

    function confirmDelete(id) {
        feedbackToDelete = id;
        deleteModal.classList.add('show');
        deleteModal.setAttribute('aria-hidden', 'false');
    }

    if (cancelDeleteBtn) {
        cancelDeleteBtn.addEventListener('click', () => {
            deleteModal.classList.remove('show');
            deleteModal.setAttribute('aria-hidden', 'true');
            feedbackToDelete = null;
        });
    }

    if (confirmDeleteBtn) {
        confirmDeleteBtn.addEventListener('click', () => {
            if (!feedbackToDelete) return;

            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('feedback_id', feedbackToDelete);

            fetch('feedback.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const reviewElem = document.getElementById('review-' + feedbackToDelete);
                    if (reviewElem) {
                        reviewElem.style.transition = 'opacity 0.3s ease';
                        reviewElem.style.opacity = '0';
                        setTimeout(() => reviewElem.remove(), 300);
                    }
                } else {
                    alert(data.error || 'Failed to delete feedback.');
                }
                deleteModal.classList.remove('show');
                deleteModal.setAttribute('aria-hidden', 'true');
                feedbackToDelete = null;
            })
            .catch(err => {
                console.error('Delete error:', err);
                deleteModal.classList.remove('show');
                deleteModal.setAttribute('aria-hidden', 'true');
            });
        });
    }
</script>

</body>
</html>


