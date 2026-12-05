<?php
require dirname(__DIR__) . '/config.php';

if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . BASE_URL . '/admin/login.php'); exit; }



// Handle Form Submissions (Order Status Updates & Food Item Add/Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['order_id'])) {
        $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
        $status = (string)($_POST['order_status'] ?? '');
        $allowed = ['Pending', 'Preparing', 'Ready', 'Completed', 'Uncollected', 'Cancelled'];
        
        if ($orderId && in_array($status, $allowed, true)) {
            $prev = $pdo->prepare("SELECT order_status FROM customer_orders WHERE id=?");
$prev->execute([$orderId]);
$prevStatus = (string)$prev->fetchColumn();
$refundMsg = '';
            // 1. Update order status and handle automatic payment update if Completed
           if ($status === 'Completed') {
    $chk = $pdo->prepare("SELECT payment_method, payment_status FROM customer_orders WHERE id=?");
    $chk->execute([$orderId]);
    $o = $chk->fetch();

    if ($o && $o['payment_method'] === 'Online' && $o['payment_status'] !== 'Paid') {
        $_SESSION['admin_error'] = 'Online payment is not verified yet. Verify it in the Payments page first.';
        header('Location: ' . BASE_URL . '/admin/index.php');
        exit;
    }
}
            if ($status === 'Completed') {
                $stmt = $pdo->prepare('UPDATE customer_orders SET order_status=?, payment_status = CASE WHEN payment_status = "Pending" THEN "Paid" ELSE payment_status END WHERE id=?');
                $stmt->execute([$status, $orderId]);
            } else {
                $stmt = $pdo->prepare('UPDATE customer_orders SET order_status=? WHERE id=?');
                $stmt->execute([$status, $orderId]);
            }
            
            // 2. Handle Food Waste Log based on status
            if ($status === 'Uncollected') {
                $staff_user = 'Admin Staff';
                $itemStmt = $pdo->prepare("SELECT food_item_id, quantity FROM order_details WHERE order_id = ?");
                $itemStmt->execute([$orderId]);
                $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

                foreach ($items as $item) {
                    $food_item_id = $item['food_item_id'];
                    $quantity = $item['quantity'];

                    // Check if already logged to prevent duplicates
                    $checkLog = $pdo->prepare("SELECT COUNT(*) FROM food_waste WHERE order_id = ? AND food_item_id = ?");
                    $checkLog->execute([$orderId, $food_item_id]);
                    if ($checkLog->fetchColumn() == 0) {
                        $wasteStmt = $pdo->prepare("INSERT INTO food_waste (order_id, food_item_id, quantity, reason, recorded_by) VALUES (?, ?, ?, 'Uncollected', ?)");
                        $wasteStmt->execute([$orderId, $food_item_id, $quantity, $staff_user]);
                    }
                }
            } else {
                // If status is changed *away* from Uncollected, remove it from the food waste records table
                $delWaste = $pdo->prepare("DELETE FROM food_waste WHERE order_id = ?");
                $delWaste->execute([$orderId]);
            }
           if ($status === 'Cancelled' && $prevStatus !== 'Cancelled') {
    $refunded = refund_order($pdo, (int)$orderId, $prevStatus);
    if ($refunded > 0) $refundMsg = ' Rs. ' . number_format($refunded, 0) . ' refunded to the customer.';
}
$_SESSION['admin_message'] = 'Order status, payment, and food waste logs updated successfully.' . $refundMsg;
        }
    }
    elseif (isset($_POST['save_item'])) {
        $itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
        $name = trim($_POST['name'] ?? '');
        $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT) ?: null;
        $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
        $stockQty = filter_input(INPUT_POST, 'stock_qty', FILTER_VALIDATE_INT) ?? 0;
        $isAvailable = isset($_POST['is_available']) ? 1 : 0;
        
        $imageUrl = null;
        if ($itemId) {
            $stmt = $pdo->prepare('SELECT image_url FROM food_items WHERE id=?');
            $stmt->execute([$itemId]);
            $existing = $stmt->fetch();
            $imageUrl = $existing['image_url'] ?? null;
        }

        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['image']['tmp_name'];
            $fileName = $_FILES['image']['name'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            if (in_array($fileExtension, $allowedExtensions, true)) {
                $uploadFileDir = dirname(__DIR__) . '/assets/uploads/';
                if (!is_dir($uploadFileDir)) { mkdir($uploadFileDir, 0755, true); }
                $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
                $dest_path = $uploadFileDir . $newFileName;
                if (move_uploaded_file($fileTmpPath, $dest_path)) {
                    $imageUrl = 'assets/uploads/' . $newFileName;
                }
            }
        }
        
        if (!empty($name) && $price !== false) {
            if ($itemId) {
                $stmt = $pdo->prepare('UPDATE food_items SET name=?, category_id=?, price=?, stock_qty=?, is_available=?, image_url=? WHERE id=?');
                $stmt->execute([$name, $categoryId, $price, $stockQty, $isAvailable, $imageUrl, $itemId]);
                $_SESSION['admin_message'] = 'Food item updated successfully.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO food_items (name, category_id, price, stock_qty, is_available, image_url) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$name, $categoryId, $price, $stockQty, $isAvailable, $imageUrl]);
                $_SESSION['admin_message'] = 'New food item added successfully.';
            }
        } else {
            $_SESSION['admin_error'] = 'Please provide a valid item name and price.';
        }
    }
    header('Location: ' . BASE_URL . '/admin/index.php'); 
    exit;
}
// Handle Delete Food Item Action
if (isset($_GET['action']) && $_GET['action'] === 'delete_item' && isset($_GET['id'])) {
    $delId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($delId) {
        $stmt = $pdo->prepare('DELETE FROM food_items WHERE id=?');
        $stmt->execute([$delId]);
        $_SESSION['admin_message'] = 'Food item deleted successfully.';
    }
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit;
}

$msg = $_SESSION['admin_message'] ?? ''; unset($_SESSION['admin_message']);
$err = $_SESSION['admin_error'] ?? ''; unset($_SESSION['admin_error']);

$editItem = null;
if (isset($_GET['action']) && $_GET['action'] === 'edit_item' && isset($_GET['id'])) {
    $editId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($editId) {
        $stmt = $pdo->prepare('SELECT * FROM food_items WHERE id=?');
        $stmt->execute([$editId]);
        $editItem = $stmt->fetch();
    }
}

$stats = [
    'orders' => (int)$pdo->query("SELECT COUNT(*) FROM customer_orders WHERE DATE(created_at)=CURDATE()")->fetchColumn(),
    'sales' => (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM customer_orders WHERE DATE(created_at)=CURDATE() AND order_status <> 'Cancelled'")->fetchColumn(),
    'pending' => (int)$pdo->query("SELECT COUNT(*) FROM customer_orders WHERE order_status IN ('Pending','Preparing')")->fetchColumn(),
    'low' => (int)$pdo->query("SELECT COUNT(*) FROM food_items WHERE stock_qty <= 5 AND is_available=1")->fetchColumn()
];
$orders = $pdo->query("SELECT o.*, s.slot_label FROM customer_orders o LEFT JOIN pickup_slots s ON s.id=o.pickup_slot_id ORDER BY o.created_at DESC LIMIT 100")->fetchAll();
$orderItemsMap = [];

if (!empty($orders)) {
$orderIds = array_column($orders, 'id');
$placeholders = implode(',', array_fill(0, count($orderIds), '?'));
$itemsStmt = $pdo->prepare("
SELECT od.order_id, od.quantity, COALESCE(NULLIF(od.item_name, ''), fi.name, 'Item') AS food_name
FROM order_details od
LEFT JOIN food_items fi ON fi.id = od.food_item_id
WHERE od.order_id IN ($placeholders)
");
$itemsStmt->execute($orderIds);
foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
$orderItemsMap[(int)$row['order_id']][] = e($row['food_name']) . ' ×' . (int)$row['quantity'];
}

} 
$items = $pdo->query("SELECT f.*, c.name category_name FROM food_items f LEFT JOIN categories c ON c.id=f.category_id ORDER BY f.name")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();

// SECURE CUSTOMERS FETCH
$studentsList = [];
try {
    $stmt = $pdo->query("SELECT customer_name AS full_name, email, rewards_points FROM customer_rewards ORDER BY rewards_points DESC");
    $studentsList = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $studentsList = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Dashboard | Smart Serve</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/footer.css">
    <style>
        :root {
            --primary: #ff6b00;
            --primary-hover: #e05e00;
            --dark: #1a1a1a;
            --bg-light: #fffcf9;
            --peach-bg: #fffaf4; 
            --peach-card: #fff2e6; 
            --card-bg: #ffffff;
            --text: #2d3748;
            --border: #fbd38d55;
            --radius: 16px;
            --shadow: 0 10px 25px rgba(255, 107, 0, 0.05);
        }
        body.admin-dashboard-page {
            font-family: 'DM Sans', sans-serif;
            background-color: var(--bg-light);
            color: var(--text);
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        
        /* Admin Header with Gradient Border Bar */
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
        .admin-header .brand { color: var(--dark); text-decoration: none; font-weight: 800; display: flex; align-items: center; gap: 12px; font-size: 1.1rem; }
        .admin-header .brand .orange { color: var(--primary); }
        
        .admin-main-wrap { max-width: 1280px; margin: 40px auto; padding: 0 24px; flex: 1; width: 100%; }
        .dashboard-title-row { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 30px; flex-wrap: wrap; gap: 20px; }
        .dashboard-title-row h1 { font-size: 2.2rem; font-weight: 800; color: var(--dark); margin: 5px 0 0 0; letter-spacing: -0.5px; }
        .dashboard-title-row .eyebrow { font-size: 0.75rem; font-weight: 800; color: var(--primary); letter-spacing: 1.5px; text-transform: uppercase; }
        
        /* Stats Grid */
        .admin-stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 35px; }
        .admin-stat-card { background: var(--card-bg); border: 1px solid #fbd38d88; border-radius: var(--radius); padding: 25px; box-shadow: 0 4px 15px rgba(255,107,0,0.03); position: relative; overflow: hidden; transition: transform 0.2s; }
        .admin-stat-card:hover { transform: translateY(-3px); }
        .admin-stat-card::before { content: ''; position: absolute; top: 0; left: 0; width: 5px; height: 100%; background: var(--primary); }
        .admin-stat-card span { font-size: 0.8rem; font-weight: 800; color: #718096; text-transform: uppercase; letter-spacing: 0.5px; }
        .admin-stat-card strong { display: block; font-size: 2rem; font-weight: 800; color: var(--dark); margin: 8px 0 4px 0; letter-spacing: -0.5px; }
        .admin-stat-card small { font-size: 0.85rem; color: #a0aec0; }
        .admin-section-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 24px;
}
.admin-sec-tab {
    border: 1px solid #fbd38d;
    background: #fffaf4;
    color: #744210;
    padding: 10px 18px;
    border-radius: 999px;
    font-family: 'DM Sans', sans-serif;
    font-size: 0.88rem;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.2s ease;
}
.admin-sec-tab:hover {
    background: #ffe8cc;
    border-color: #ff6b00;
    color: #ff6b00;
}
.admin-sec-tab.active {
    background: #ff6b00;
    border-color: #ff6b00;
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(255, 107, 0, 0.25);
}
.admin-tab-panel {
    display: none !important;
}
.admin-tab-panel.active {
    display: block !important;
}

        /* Panels with Light Peach Background */
        .admin-panel { background: var(--peach-bg); border: 1px solid #fbd38d88; border-radius: var(--radius); box-shadow: var(--shadow); margin-bottom: 35px; overflow: hidden; }
        .admin-panel-heading { padding: 25px 30px; border-bottom: 1px solid #fbd38d66; display: flex; justify-content: space-between; align-items: center; background: var(--peach-head); }
        .admin-panel-heading h2 { margin: 0; font-size: 1.35rem; font-weight: 800; color: var(--dark); }
        .admin-panel-heading p { margin: 6px 0 0 0; font-size: 0.9rem; color: #718096; }
        
        /* Stylish Peach Form Card */
        .form-card { background: #ffffff; padding: 30px; border: 1px solid #fbd38daa; border-radius: 14px; margin: 25px 30px; box-shadow: 0 4px 15px rgba(255, 107, 0, 0.04); }
        .form-card h3 { margin-top: 0; font-size: 1.2rem; color: var(--dark); margin-bottom: 22px; font-weight: 800; display: flex; align-items: center; gap: 8px; }
        .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 800; margin-bottom: 8px; font-size: 0.8rem; color: #744210; text-transform: uppercase; letter-spacing: 0.5px; }
        .form-group input, .form-group select { width: 100%; padding: 13px 16px; border: 2px solid #fbd38d66; border-radius: 10px; font-size: 0.95rem; font-family: inherit; box-sizing: border-box; background: #fffaf4; color: var(--text); transition: all 0.2s; }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 4px rgba(255, 107, 0, 0.1); background: #fff; }
        
        /* Tables */
        .table-scroll { overflow-x: auto; }
        .admin-table { width: 100%; border-collapse: collapse; text-align: left; background: var(--peach-bg); }
        .admin-table th { background: #fff0d4; padding: 16px 24px; font-size: 0.75rem; font-weight: 800; color: #744210; text-transform: uppercase; letter-spacing: 1px; border-bottom: 2px solid #fbd38d; }
        .admin-table td { padding: 18px 24px; border-top: 1px solid #fbd38d55; font-size: 0.95rem; vertical-align: middle; color: #2d3748; background: #fffaf4; }
        .admin-table tr:hover td { background: #ffe8cc; }
        
        .item-thumb { width: 48px; height: 48px; object-fit: cover; border-radius: 10px; vertical-align: middle; margin-right: 14px; border: 2px solid #fbd38d; box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
        
        /* Modern Buttons & Badges */
        .btn-primary-admin { background: linear-gradient(135deg, #ff6b00 0%, #ff8e3c 100%); color: #fff; border: none; padding: 13px 26px; border-radius: 10px; font-weight: 800; font-size: 0.95rem; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 15px rgba(255, 107, 0, 0.3); transition: transform 0.2s, box-shadow 0.2s; }
        .btn-primary-admin:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(255, 107, 0, 0.4); }
        
        .btn-secondary-admin { background: #fff1e6; color: #744210; border: 1px solid #fbd38d; padding: 10px 20px; border-radius: 50px; font-weight: 700; font-size: 0.85rem; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s ease; }
        .btn-secondary-admin:hover { background: #ffe8cc; border-color: var(--primary); color: var(--primary); box-shadow: 0 4px 12px rgba(255,107,0,0.15); }
        
        .btn-danger-admin { background: #fff5f5; color: #e53e3e; border: 1px solid #fed7d7; padding: 9px 16px; border-radius: 8px; font-weight: 700; font-size: 0.85rem; text-decoration: none; display: inline-block; transition: background 0.2s; }
        .btn-danger-admin:hover { background: #e53e3e; color: #fff; }

        .status-form { display: flex; align-items: center; gap: 8px; }
        .status-form select { padding: 8px 12px; border: 2px solid #fbd38d; border-radius: 8px; font-size: 0.85rem; background: #fff; font-weight: 600; }
        .small-update { background: var(--primary); color: #fff; border: none; padding: 9px 16px; border-radius: 8px; font-weight: 800; font-size: 0.85rem; cursor: pointer; box-shadow: 0 2px 8px rgba(255,107,0,0.2); transition: transform 0.1s; }
        .small-update:hover { background: var(--primary-hover); transform: translateY(-1px); }

        .status-pill { padding: 6px 14px; border-radius: 50px; font-size: 0.75rem; font-weight: 800; display: inline-block; text-transform: uppercase; letter-spacing: 0.5px; }
        .status-pending { background: #fffaf0; color: #dd6b20; border: 1px solid #feebc8; }
        .status-preparing { background: #ebf8ff; color: #3182ce; border: 1px solid #bee3f8; }
        .status-ready { background: #f0fff4; color: #38a169; border: 1px solid #c6f6d5; }
        .status-completed { background: #f7fafc; color: #4a5568; border: 1px solid #e2e8f0; }
        .status-cancelled { background: #fff5f5; color: #e53e3e; border: 1px solid #fed7d7; }

        .alert { padding: 16px 22px; border-radius: 12px; margin-bottom: 25px; font-weight: 700; font-size: 0.95rem; box-shadow: 0 4px 12px rgba(0,0,0,0.03); }
        .alert.success { background: #f0fff4; color: #276749; border: 1px solid #c6f6d5; }
        .alert.error { background: #fff5f5; color: #9b2c2c; border: 1px solid #fed7d7; }
        .low-stock { color: #e53e3e; font-weight: 800; background: #fff5f5; padding: 4px 10px; border-radius: 6px; border: 1px solid #fed7d7; }
        .empty-state { text-align: center; padding: 50px; color: #718096; font-style: italic; font-weight: 500; background: #fffaf4; }

        /* Harmonized Warm Footer with Top Gradient Border Bar */
        .admin-footer { 
            background: linear-gradient(135deg, #2a1b14 0%, #17100c 100%); 
            color: #e2d9d2; 
            padding: 35px 24px; 
            text-align: center; 
            border-top: 3px solid transparent;
            border-image: linear-gradient(to right, #ff6b00, #ff8e3c, #f59e0b) 1;
            font-size: 0.88rem; 
            margin-top: auto; 
            box-shadow: 0 -4px 20px rgba(255,107,0,0.1); 
        }
        .admin-footer p { margin: 0; font-weight: 500; letter-spacing: 0.3px; }
        .admin-footer span { color: var(--primary); font-weight: 800; }
        #sec-orders .admin-table th,
#sec-orders .admin-table td {
    padding: 12px 14px;
    font-size: 0.88rem;
}
#sec-orders .col-items-ordered {
    max-width: 230px;
    white-space: normal;
    word-break: break-word;
}
#sec-orders .status-form select {
    padding: 6px 8px;
    font-size: 0.8rem;
}
#sec-orders .small-update {
    padding: 7px 11px;
    font-size: 0.8rem;
}
    </style>
</head>
<body class="admin-dashboard-page">

<header class="admin-header">
    <a class="brand" href="<?= BASE_URL ?>/admin/index.php">
        <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="Smart Serve Logo" style="height: 60px; width: auto;">
    </a>
    <div style="display: flex; align-items: center; gap: 20px;">
        <span style="font-size: 0.85rem; color: #38a169; font-weight: 800; display: flex; align-items: center; gap: 6px;">
            <span style="width: 8px; height: 8px; background: #38a169; border-radius: 50%; display: inline-block; box-shadow: 0 0 8px #38a169;"></span> System Online
        </span>
        <a class="btn-secondary-admin" href="<?= BASE_URL ?>/admin/logout.php">Log out ↗</a>
    </div>
</header>

<main class="admin-main-wrap">
    <div class="dashboard-title-row">
        <div>
            <div class="eyebrow">OVERVIEW / TODAY</div>
            <h1>Good day, <span class="orange">Admin.</span></h1>
            <p style="color: #718096; margin: 6px 0 0 0; font-weight: 500;">Here's what's happening in your campus cafeteria today.</p>
        </div>
        <div style="display: flex; gap: 12px; align-items: center;">
            <a class="btn-primary-admin" href="<?= BASE_URL ?>/admin/analytics.php">📊 Analytics</a>
            <a class="btn-primary-admin" href="<?= BASE_URL ?>/admin/payments.php">💳 Payments</a>
            <a class="btn-primary-admin" href="<?= BASE_URL ?>/index.php" target="_blank">View website ↗</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert success"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert error"><?= e($err) ?></div><?php endif; ?>

    <div class="admin-stats-grid">
        <article class="admin-stat-card"><span>Today's orders</span><strong><?= $stats['orders'] ?></strong><small>Orders placed today</small></article>
        <article class="admin-stat-card"><span>Today's sales</span><strong>Rs. <?= number_format($stats['sales'],0) ?></strong><small>Excludes cancelled orders</small></article>
        <article class="admin-stat-card"><span>In progress</span><strong><?= $stats['pending'] ?></strong><small>Pending or preparing</small></article>
        <article class="admin-stat-card"><span>Low stock items</span><strong><?= $stats['low'] ?></strong><small>5 or fewer units left</small></article>
    </div>
   <div class="admin-section-tabs" id="adminSectionTabs" role="tablist" aria-label="Dashboard sections">
    <button type="button" class="admin-sec-tab active" data-section="sec-orders">Recent Orders</button>
    <button type="button" class="admin-sec-tab" data-section="sec-inventory">Menu &amp; Inventory</button>
    <button type="button" class="admin-sec-tab" data-section="sec-waste">Food Waste Records</button>
    <button type="button" class="admin-sec-tab" data-section="sec-rewards">Customer Reward Points</button>
</div>
   <!-- RECENT ORDERS SECTION -->
    <section class="admin-panel admin-tab-panel active" id="sec-orders">
        <div class="admin-panel-heading">
            <div>
                <h2>Recent orders</h2>
                <p>Update order statuses as kitchen staff process each pickup token.</p>
            </div>
            <span style="font-weight: 800; color: #744210; font-size: 0.85rem; background: #ffe8cc; padding: 6px 14px; border-radius: 50px;"><?= count($orders) ?> records</span>
        </div>
        <div class="table-scroll">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Token / Order</th>
                        <th>Customer</th>
                        <th class="col-items-ordered">Items Ordered</th>
                        <th>Pickup slot</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Update</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o): ?>
                    <?php $lineItems = $orderItemsMap[(int)$o['id']] ?? []; ?>
                    <tr>
                        <td>
                            <strong style="color: var(--primary); font-size: 1.05rem;"><?= e($o['token_code']) ?></strong><br>
                            <small style="color: #a0aec0; font-weight: 600;">#<?= (int)$o['id'] ?> · <?= e($o['created_at']) ?></small>
                        </td>
                        <td>
                            <strong style="color: var(--dark);"><?= e($o['customer_name']) ?></strong><br>
                            <small style="color: #a0aec0;"><?= e($o['customer_email']) ?></small>
                        </td>
                        <td class="col-items-ordered">
                            <?php if (!empty($lineItems)): ?>
                                <div style="font-weight: 700; color: var(--dark); font-size: 0.86rem; line-height: 1.35;">
                                    <?= implode('<br>', $lineItems) ?>
                                </div>
                            <?php else: ?>
                                <span style="color: #a0aec0; font-style: italic; font-size: 0.82rem;">No items listed</span>
                            <?php endif; ?>
                        </td>
                        <td><span style="font-weight: 600; color: #4a5568;"><?= e($o['slot_label'] ?? '—') ?></span></td>
                        <td><strong style="color: var(--dark);">Rs. <?= number_format((float)$o['total_amount'], 0) ?></strong></td>
                        <td>
                            <span style="font-weight: 600;"><?= e($o['payment_status']) ?></span><br>
                            <small style="color: #a0aec0; text-transform: uppercase;"><?= e($o['payment_method']) ?></small>
                        </td>
                        <td><span class="status-pill status-<?= strtolower($o['order_status']) ?>"><?= e($o['order_status']) ?></span></td>
                        <td>
                            <form method="post" class="status-form">
                                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                <select name="order_status" aria-label="Order status">
                                    <?php foreach (['Pending', 'Preparing', 'Ready', 'Completed', 'Uncollected', 'Cancelled'] as $st): ?>
                                        <option <?= $st === $o['order_status'] ? 'selected' : '' ?>><?= $st ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="small-update">Save</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$orders): ?><div class="empty-state">No orders yet. Place a test order from the website.</div><?php endif; ?>
        </div>
    </section>

    <!-- MENU & INVENTORY / ADD & EDIT SECTION -->
 <section class="admin-panel admin-tab-panel" id="sec-inventory">
        <div class="admin-panel-heading">
            <div>
                <h2>Menu & inventory management</h2>
                <p>Add new food items, upload product photos, update pricing & stock, or remove items.</p>
            </div>
        </div>

        <!-- Add / Edit Form Card -->
        <div class="form-card">
            <h3><?= $editItem ? '✏️ Edit Food Item #' . (int)$editItem['id'] : '+ Add New Food Item' ?></h3>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="save_item" value="1">
                <?php if ($editItem): ?>
                    <input type="hidden" name="item_id" value="<?= (int)$editItem['id'] ?>">
                <?php endif; ?>
                <div class="form-row">
                    <div class="form-group">
                        <label>Item Name *</label>
                        <input type="text" name="name" value="<?= e($editItem['name'] ?? '') ?>" placeholder="e.g. Crispy Zinger Burger" required>
                    </div>
                    <div class="form-group">
                        <label>Category</label>
                        <select name="category_id">
                            <option value="">Uncategorized</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= ($editItem && $editItem['category_id'] == $cat['id']) ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Price (Rs.) *</label>
                        <input type="number" step="0.01" name="price" value="<?= e($editItem['price'] ?? '') ?>" placeholder="e.g. 350" required>
                    </div>
                    <div class="form-group">
                        <label>Stock Quantity</label>
                        <input type="number" name="stock_qty" value="<?= e($editItem['stock_qty'] ?? '15') ?>" placeholder="e.g. 20">
                    </div>
                    <div class="form-group">
                        <label>Item Image</label>
                        <input type="file" name="image" accept="image/*">
                        <?php if (!empty($editItem['image_url'])): ?>
                            <small style="display:block; margin-top:6px; color: #718096; font-weight: 600;">Current: <?= e(basename($editItem['image_url'])) ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end; padding-bottom: 5px;">
                        <label style="cursor: pointer; display: flex; align-items: center; gap: 10px; text-transform: none; font-size: 0.95rem; font-weight: 700; color: var(--dark);">
                            <input type="checkbox" name="is_available" value="1" <?= (!$editItem || !empty($editItem['is_available'])) ? 'checked' : '' ?> style="width: 20px; height: 20px; accent-color: var(--primary);"> Available on live menu
                        </label>
                    </div>
                </div>
                <div style="margin-top: 15px; display: flex; gap: 12px;">
                    <button type="submit" class="btn-primary-admin"><?= $editItem ? 'Update Item' : 'Add Item' ?> <span>↗</span></button>
                    <?php if ($editItem): ?>
                        <a href="<?= BASE_URL ?>/admin/index.php" class="btn-secondary-admin" style="padding: 10px 20px; display: inline-flex; align-items: center;">Cancel Edit</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="table-scroll">
            <table class="admin-table">
                <thead>
                    <tr><th>Item</th><th>Category</th><th>Price</th><th>Stock remaining</th><th>Availability</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center;">
                                <?php if (!empty($it['image_url'])): ?>
                                    <img src="<?= BASE_URL . '/' . e($it['image_url']) ?>" alt="" class="item-thumb">
                                <?php else: ?>
                                    <div class="item-thumb" style="background: #fbd38d; display: flex; align-items: center; justify-content: center; font-size: 0.7rem; color: #744210; font-weight: 700;">No img</div>
                                <?php endif; ?>
                                <strong style="color: var(--dark); font-size: 1rem;"><?= e($it['name']) ?></strong>
                            </div>
                        </td>
                        <td><span style="font-weight: 600; color: #4a5568;"><?= e($it['category_name'] ?? 'Uncategorized') ?></span></td>
                        <td><strong style="color: var(--dark);">Rs. <?= number_format((float)$it['price'],0) ?></strong></td>
                        <td><span class="<?= (int)$it['stock_qty']<=5?'low-stock':'' ?>" style="font-weight: 700;"><?= (int)$it['stock_qty'] ?> units</span></td>
                        <td>
                            <span style="font-weight: 800; font-size: 0.85rem; color: <?= (int)$it['is_available'] ? '#38a169' : '#e53e3e' ?>;">
                                <?= (int)$it['is_available'] ? '● Available' : '○ Hidden' ?>
                            </span>
                        </td>
                        <td>
                            <a href="index.php?action=edit_item&id=<?= (int)$it['id'] ?>" class="btn-secondary-admin" style="background: #fffaf0; color: #dd6b20; border: 1px solid #feebc8; margin-right: 6px; padding: 8px 14px;">Edit</a>
                            <a href="index.php?action=delete_item&id=<?= (int)$it['id'] ?>" class="btn-danger-admin" onclick="return confirm('Are you sure you want to delete this food item?');">Delete</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$items): ?><div class="empty-state">No menu items added yet.</div><?php endif; ?>
        </div>
    </section>
    <!-- Food Waste Records Panel -->
       <div class="admin-panel admin-tab-panel" id="sec-waste" style="margin-top: 30px;">
            <div class="panel-heading">
                <div>
                    <h2>Food Waste Records</h2>
                    <p>Automated logs of uncollected or spoiled food items.</p>
                </div>
                <?php
                $wasteCount = $pdo->query("SELECT COUNT(*) FROM food_waste")->fetchColumn();
                ?>
                <div class="panel-count">Total Waste Logs: <?= $wasteCount ?></div>
            </div>
            <div class="table-scroll">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Waste ID</th>
                            <th>Order ID</th>
                            <th>Food Item</th>
                            <th>Quantity Wasted</th>
                            <th>Reason</th>
                            <th>Recorded Date</th>
                            <th>Recorded By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $wasteQuery = $pdo->query("SELECT fw.*, fi.name as item_name FROM food_waste fw LEFT JOIN food_items fi ON fw.food_item_id = fi.id ORDER BY fw.waste_date DESC");
                        while ($waste = $wasteQuery->fetch(PDO::FETCH_ASSOC)) {
                            echo "<tr>";
                            echo "<td><strong>#{$waste['waste_id']}</strong></td>";
                            echo "<td>#{$waste['order_id']}</td>";
                            echo "<td>" . htmlspecialchars($waste['item_name'] ?? 'Item #' . $waste['food_item_id']) . "</td>";
                            echo "<td><strong>{$waste['quantity']}</strong></td>";
                            echo "<td><span class='status-pill status-cancelled'>{$waste['reason']}</span></td>";
                            echo "<td><small>{$waste['waste_date']}</small></td>";
                            echo "<td>{$waste['recorded_by']}</td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

  <!-- CUSTOMER REWARD POINTS SECTION -->
    <section class="admin-panel admin-tab-panel" id="sec-rewards">
        <div class="admin-panel-heading">
            <div>
                <h2>Customer Reward Points</h2>
                <p>Track loyalty points earned by customers using Smart Serve.</p>
            </div>
            <span style="font-weight: 800; color: #744210; font-size: 0.85rem; background: #ffe8cc; padding: 6px 14px; border-radius: 50px;">
                <?= count($studentsList) ?> Customers
            </span>
        </div>
        <div class="table-scroll">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Customer Name</th>
                        <th>Email</th>
                        <th>Available Points</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($studentsList)): ?>
                        <?php foreach ($studentsList as $student): ?>
                        <tr>
                            <td><strong style="color: var(--dark);"><?= htmlspecialchars($student['full_name'] ?? '') ?></strong></td>
                            <td><span style="color: #718096; font-weight: 600;"><?= htmlspecialchars($student['email'] ?? '') ?></span></td>
                            <td><span style="font-weight: 800; color: var(--primary); background: #ffe8cc; padding: 6px 12px; border-radius: 50px; display: inline-block;"><?= (int)($student['rewards_points'] ?? 0) ?> Points</span></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" class="empty-state">No student reward records found in the database.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<!-- Harmonized Themed Footer with Gradient Top Border -->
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
(function () {
    const tabs = document.querySelectorAll('.admin-sec-tab');
    const panels = document.querySelectorAll('.admin-tab-panel');
    if (!tabs.length || !panels.length) return;

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            const target = tab.dataset.section;
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');

            panels.forEach(panel => {
                if (target === 'sec-all' || panel.id === target) {
                    panel.classList.add('active');
                } else {
                    panel.classList.remove('active');
                }
            });
        });
    });
})();
</script>
<?php require_once dirname(__DIR__) . '/includes/toast.php'; ?>
</body>
</html>