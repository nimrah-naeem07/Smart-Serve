<?php
// admin/analytics.php  —  Cafeteria Analytics Dashboard
require dirname(__DIR__) . '/config.php';
if (empty($_SESSION['admin_logged_in'])) { header('Location: ' . BASE_URL . '/admin/login.php'); exit; }

/* ---------- 5. DATE FILTER ---------- */
function validDate(?string $d): ?string {
    if (!$d || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return null;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return ($dt && $dt->format('Y-m-d') === $d) ? $d : null;
}
$to   = validDate($_GET['to'] ?? null)   ?? date('Y-m-d');
$from = validDate($_GET['from'] ?? null) ?? date('Y-m-d', strtotime('-29 days'));
if ($from > $to) { [$from, $to] = [$to, $from]; }
// At most one year at a time
$earliest = (new DateTime($to))->modify('-1 year')->format('Y-m-d');
if ($from < $earliest) { $from = $earliest; }
$range = [$from, $to];

/* ---------- 1. KPI CARDS ---------- */
$stmt = $pdo->prepare("
    SELECT COUNT(*) AS total_orders,
           COALESCE(SUM(CASE WHEN order_status <> 'Cancelled' THEN total_amount END),0) AS total_sales,
           COALESCE(SUM(order_status = 'Completed'),0) AS completed_orders,
           COALESCE(SUM(order_status = 'Cancelled'),0) AS cancelled_orders,
           COALESCE(AVG(CASE WHEN order_status <> 'Cancelled' THEN total_amount END),0) AS avg_order
    FROM customer_orders
    WHERE DATE(created_at) BETWEEN ? AND ?");
$stmt->execute($range);
$kpi = $stmt->fetch();

/* ---------- 2. DAILY SALES TREND ---------- */
$stmt = $pdo->prepare("
    SELECT DATE(created_at) AS d, SUM(total_amount) AS sales, COUNT(*) AS orders
    FROM customer_orders
    WHERE order_status <> 'Cancelled' AND DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at) ORDER BY d");
$stmt->execute($range);
$byDay = [];
foreach ($stmt->fetchAll() as $r) { $byDay[$r['d']] = $r; }
$trendLabels = []; $trendSales = []; $trendOrders = [];
$cur = new DateTime($from); $end = new DateTime($to);
while ($cur <= $end) {                 // days with no orders are filled with 0
    $k = $cur->format('Y-m-d');
    $trendLabels[] = $cur->format('d M');
    $trendSales[]  = (float)($byDay[$k]['sales'] ?? 0);
    $trendOrders[] = (int)($byDay[$k]['orders'] ?? 0);
    $cur->modify('+1 day');
}

/* ---------- 3. TOP-SELLING ITEMS ---------- */
$stmt = $pdo->prepare("
    SELECT od.item_name, SUM(od.quantity) AS qty, SUM(od.subtotal) AS revenue
    FROM order_details od
    JOIN customer_orders o ON o.id = od.order_id
    WHERE o.order_status <> 'Cancelled' AND DATE(o.created_at) BETWEEN ? AND ?
    GROUP BY od.item_name
    ORDER BY qty DESC, revenue DESC
    LIMIT 5");
$stmt->execute($range);
$topItems = $stmt->fetchAll();

/* ---------- 4. FEEDBACK ANALYTICS ---------- */
$fbTotal = 0; $fbAvg = 0.0; $fbDist = [1=>0,2=>0,3=>0,4=>0,5=>0]; $fbError = '';
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) c, COALESCE(AVG(rating),0) a FROM feedback WHERE DATE(created_at) BETWEEN ? AND ?");
    $stmt->execute($range);
    $row = $stmt->fetch();
    $fbTotal = (int)$row['c']; $fbAvg = (float)$row['a'];
    $stmt = $pdo->prepare("SELECT rating, COUNT(*) c FROM feedback WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY rating");
    $stmt->execute($range);
    foreach ($stmt->fetchAll() as $r) { $fbDist[(int)$r['rating']] = (int)$r['c']; }
} catch (Throwable $e) {
    $fbError = 'Feedback table not found.';
}

/* ---------- 6. PEAK HOURS ---------- */
$stmt = $pdo->prepare("
    SELECT HOUR(created_at) AS h, COUNT(*) AS orders
    FROM customer_orders
    WHERE order_status <> 'Cancelled' AND DATE(created_at) BETWEEN ? AND ?
    GROUP BY HOUR(created_at) ORDER BY h");
$stmt->execute($range);
$byHour = [];
foreach ($stmt->fetchAll() as $r) { $byHour[(int)$r['h']] = (int)$r['orders']; }
$minH = $byHour ? min(9,  min(array_keys($byHour))) : 9;
$maxH = $byHour ? max(18, max(array_keys($byHour))) : 18;
$hourLabels = []; $hourData = [];
for ($h = $minH; $h <= $maxH; $h++) {
    $hourLabels[] = date('g A', mktime($h, 0, 0));
    $hourData[]   = $byHour[$h] ?? 0;
}
$peakHour = $byHour ? array_search(max($byHour), $byHour) : null;

$activeDays = max(1, (int)((strtotime($to) - strtotime($from)) / 86400) + 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Analytics | Smart Serve</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js" integrity="sha384-dug+JxfBvklEQdJ4AYuBBAIScUz0bVN73xpy273gcAwHjb3qI0fXmuYNaNfdyYJG" crossorigin="anonymous"></script>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/footer.css">
    <style>
        :root { --primary:#ff6b00; --dark:#1a1a1a; --bg-light:#fffcf9; --peach-bg:#fffaf4; --peach-head:#fff2e6; --text:#2d3748; --radius:16px; }
        * { box-sizing: border-box; }
        body { font-family:'DM Sans',sans-serif; background:var(--bg-light); color:var(--text); margin:0; display:flex; flex-direction:column; min-height:100vh; }
        
        /* Updated Theme Navigation Header */
        .admin-header { background:#fff8f2; padding:18px 36px; display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid rgba(255,107,0,0.15); position:sticky; top:0; z-index:100; box-shadow:0 2px 10px rgba(255,107,0,0.03); }
        .brand { color:var(--dark); text-decoration:none; font-weight:800; display:flex; align-items:center; gap:12px; font-size:1.1rem; }
        .orange { color:#b34200; }
        
        /* Back to Admin Button with Theme Hover Effects */
        .btn-secondary { background:#fff1e6; color:#744210; padding:10px 20px; border-radius:50px; font-weight:700; font-size:.85rem; text-decoration:none; display:inline-flex; align-items:center; gap:6px; border:1px solid #fbd38d; transition:all 0.2s ease; }
        .btn-secondary:hover { background:#ffe8cc; border-color:var(--primary); color:#b34200; box-shadow:0 4px 12px rgba(255,107,0,0.15); }

        .wrap { max-width:1280px; margin:40px auto; padding:0 24px; flex:1; width:100%; }
        .title-row { display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:20px; margin-bottom:28px; }
        .eyebrow { font-size:.75rem; font-weight:800; color:#b34200; letter-spacing:1.5px; text-transform:uppercase; }
        h1 { font-size:2.2rem; font-weight:800; margin:5px 0 0; letter-spacing:-.5px; }

        /* Date filter */
        .filter { display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap; background:#fff; border:1px solid #fbd38d88; border-radius:14px; padding:14px 18px; box-shadow:0 4px 15px rgba(255,107,0,0.04); }
        .filter label { display:block; font-size:.7rem; font-weight:800; color:#744210; text-transform:uppercase; margin-bottom:5px; }
        .filter input[type=date] { padding:10px 12px; border:2px solid #fbd38d66; border-radius:10px; font-family:inherit; font-size:.9rem; background:#fffaf4; }
        .filter input[type=date]:focus { outline:none; border-color:var(--primary); background:#fff; }
        .btn-primary { background:linear-gradient(135deg, #b84500 0%, #c74e00 100%); color:#fff; border:none; padding:12px 22px; border-radius:10px; font-weight:800; cursor:pointer; font-family:inherit; box-shadow:0 4px 15px rgba(255,107,0,.3); }
        .quick a { font-size:.75rem; font-weight:700; color:#744210; background:#ffe8cc; padding:8px 12px; border-radius:50px; text-decoration:none; }
        .quick a:hover { background:#fbd38d; }

        /* KPI */
        .kpi-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:20px; margin-bottom:30px; }
        .kpi { background:#fff; border:1px solid #fbd38d88; border-radius:var(--radius); padding:24px; position:relative; overflow:hidden; box-shadow:0 4px 15px rgba(255,107,0,0.03); }
        .kpi::before { content:''; position:absolute; left:0; top:0; width:5px; height:100%; background:#c74e00; }
        .kpi span { font-size:.78rem; font-weight:800; color:#5a6779; text-transform:uppercase; letter-spacing:.5px; }
        .kpi strong { display:block; font-size:2rem; font-weight:800; color:var(--dark); margin:8px 0 4px; letter-spacing:-.5px; }
        .kpi small { font-size:.85rem; color:#5a6779; }

        /* Panels */
        .grid-2 { display:grid; grid-template-columns:repeat(auto-fit,minmax(480px,1fr)); gap:24px; margin-bottom:24px; }
        .panel { background:var(--peach-bg); border:1px solid #fbd38d88; border-radius:var(--radius); box-shadow:0 10px 25px rgba(255,107,0,.05); overflow:hidden; margin-bottom:24px; }
        .grid-2 .panel { margin-bottom:0; }
        .panel-head { padding:20px 26px; background:var(--peach-head); border-bottom:1px solid #fbd38d66; }
        .panel-head h2 { margin:0; font-size:1.2rem; font-weight:800; color:#2d3748; }
        .panel-head p { margin:5px 0 0; font-size:.85rem; color:#5a6779; }
        .panel-body { padding:22px 26px; background:#fff; }
        .chart-box { position:relative; height:300px; }

        table { width:100%; border-collapse:collapse; }
        th { background:#fff0d4; padding:13px 20px; font-size:.72rem; font-weight:800; color:#744210; text-transform:uppercase; letter-spacing:1px; text-align:left; }
        td { padding:14px 20px; border-top:1px solid #fbd38d55; font-size:.92rem; background:#fffaf0; }
        .rank { display:inline-grid; place-items:center; width:28px; height:28px; border-radius:50%; background:#c74e00; color:#fff; font-weight:800; font-size:.8rem; }

        .empty { text-align:center; padding:40px; color:#5a6779; font-style:italic; background:#fffaf0; }
        .insight { margin-top:14px; font-size:.9rem; font-weight:700; color:#744210; background:#ffe8cc; padding:10px 14px; border-radius:10px; display:inline-block; }
        
        /* Harmonized Warm Peach-Tinted Dark Footer Styling */
        .admin-footer { background: linear-gradient(135deg, #2a1b14 0%, #17100c 100%); color:#e2d9d2; padding:35px 24px; text-align:center; border-top:2px solid #ff6b00; font-size:0.88srem; margin-top:auto; box-shadow: 0 -4px 20px rgba(255,107,0,0.1); }
        .admin-footer p { margin: 0; font-weight: 500; letter-spacing: 0.3px; }
        .admin-footer span { color:#b34200; font-weight:800; }

        @media(max-width:560px){ .grid-2{grid-template-columns:1fr;} .admin-header{padding:14px 18px;} }
    </style>
    <link rel="icon" href="<?= BASE_URL ?>/assets/images/logo.png">
</head>
<body>

<header class="admin-header">
    <a class="brand" href="<?= BASE_URL ?>/admin/index.php">
        <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="Smart Serve Logo" style="height: 40px; width: auto;">
    </a>
    <a class="btn-secondary" href="<?= BASE_URL ?>/admin/index.php">← Back to Admin</a>
</header>

<main class="wrap">
    <div class="title-row">
        <div>
            <div class="eyebrow">Cafeteria Analytics</div>
            <h1>Sales <span class="orange">Insights</span></h1>
            <p style="color:#5a6779;margin:6px 0 0;font-weight:500;">
                <?= e(date('d M Y', strtotime($from))) ?> – <?= e(date('d M Y', strtotime($to))) ?> (<?= $activeDays ?> days)
            </p>
        </div>

        <!-- 5. Date filter -->
        <form method="get" class="filter">
            <div><label for="dateFrom">From</label><input type="date" id="dateFrom" name="from" value="<?= e($from) ?>" max="<?= date('Y-m-d') ?>"></div>
            <div><label for="dateTo">To</label><input type="date" id="dateTo" name="to" value="<?= e($to) ?>" max="<?= date('Y-m-d') ?>"></div>
            <button class="btn-primary" type="submit">Apply</button>
            <div class="quick">
                <a href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">Today</a>
                <a href="?from=<?= date('Y-m-d', strtotime('-6 days')) ?>&to=<?= date('Y-m-d') ?>">7 days</a>
                <a href="?from=<?= date('Y-m-d', strtotime('-29 days')) ?>&to=<?= date('Y-m-d') ?>">30 days</a>
            </div>
        </form>
    </div>

    <!-- 1. KPI cards -->
    <div class="kpi-grid">
        <div class="kpi"><span>Total sales</span><strong>Rs. <?= number_format((float)$kpi['total_sales'], 0) ?></strong><small>Excludes cancelled orders</small></div>
        <div class="kpi"><span>Total orders</span><strong><?= (int)$kpi['total_orders'] ?></strong><small><?= (int)$kpi['cancelled_orders'] ?> cancelled</small></div>
        <div class="kpi"><span>Completed orders</span><strong><?= (int)$kpi['completed_orders'] ?></strong><small>Picked up by students</small></div>
        <div class="kpi"><span>Avg order value</span><strong>Rs. <?= number_format((float)$kpi['avg_order'], 0) ?></strong><small>Per order</small></div>
    </div>

    <!-- 2. Daily sales trend -->
    <section class="panel">
        <div class="panel-head"><h2>Daily sales trend</h2><p>Daily revenue and number of orders.</p></div>
        <div class="panel-body"><div class="chart-box"><canvas id="trendChart"></canvas></div></div>
    </section>

    <div class="grid-2">
        <!-- 6. Peak hours -->
        <section class="panel">
            <div class="panel-head"><h2>Peak hours</h2><p>Number of orders received in each hour of the day.</p></div>
            <div class="panel-body">
                <div class="chart-box"><canvas id="hourChart"></canvas></div>
                <?php if ($peakHour !== null): ?>
                    <div class="insight">🔥 Busiest hour: <?= e(date('g A', mktime($peakHour, 0, 0))) ?> (<?= $byHour[$peakHour] ?> orders)</div>
                <?php endif; ?>
            </div>
        </section>

        <!-- 4. Feedback analytics -->
        <section class="panel">
            <div class="panel-head"><h2>Customer feedback</h2><p>Average rating and rating distribution.</p></div>
            <div class="panel-body">
                <?php if ($fbError): ?>
                    <div class="empty"><?= e($fbError) ?></div>
                <?php elseif ($fbTotal === 0): ?>
                    <div class="empty">No feedback in the selected date range.</div>
                <?php else: ?>
                    <div style="display:flex;gap:30px;margin-bottom:10px;">
                        <div><span style="font-size:.75rem;font-weight:800;color:#5a6779;text-transform:uppercase;">Average rating</span>
                            <div style="font-size:2rem;font-weight:800;">⭐ <?= number_format($fbAvg, 1) ?> <small style="font-size:1rem;color:#5a6779;">/ 5</small></div></div>
                        <div><span style="font-size:.75rem;font-weight:800;color:#5a6779;text-transform:uppercase;">Total feedback</span>
                            <div style="font-size:2rem;font-weight:800;"><?= $fbTotal ?></div></div>
                    </div>
                    <div class="chart-box" style="height:220px;"><canvas id="fbChart"></canvas></div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <!-- 3. Top selling items -->
    <section class="panel" style="margin-top:24px;">
        <div class="panel-head"><h2>Top-selling items</h2><p>Top 5 best-selling items by quantity sold and revenue.</p></div>
        <?php if ($topItems): ?>
        <table>
            <thead><tr><th>#</th><th>Item</th><th>Qty sold</th><th>Revenue</th></tr></thead>
            <tbody>
            <?php foreach ($topItems as $i => $it): ?>
                <tr>
                    <td><span class="rank"><?= $i + 1 ?></span></td>
                    <td><strong><?= e($it['item_name']) ?></strong></td>
                    <td><?= (int)$it['qty'] ?></td>
                    <td><strong>Rs. <?= number_format((float)$it['revenue'], 0) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><div class="empty">No sales in the selected date range.</div><?php endif; ?>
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
Chart.defaults.font.family = "'DM Sans', sans-serif";
const ORANGE = '#ff6b00', ORANGE_SOFT = 'rgba(255,107,0,.15)';

// 2. Daily sales trend
new Chart(document.getElementById('trendChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($trendLabels) ?>,
        datasets: [
            { type: 'line', label: 'Orders', data: <?= json_encode($trendOrders) ?>, borderColor: '#1a1a1a', backgroundColor: '#1a1a1a', yAxisID: 'y1', tension: .3, pointRadius: 3 },
            { label: 'Sales (Rs.)', data: <?= json_encode($trendSales) ?>, backgroundColor: ORANGE, borderRadius: 6, yAxisID: 'y' }
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
            y:  { beginAtZero: true, title: { display: true, text: 'Sales (Rs.)' } },
            y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, ticks: { precision: 0 }, title: { display: true, text: 'Orders' } }
        }
    }
});

// 6. Peak hours
new Chart(document.getElementById('hourChart'), {
    type: 'bar',
    data: { labels: <?= json_encode($hourLabels) ?>, datasets: [{ label: 'Orders', data: <?= json_encode($hourData) ?>, backgroundColor: ORANGE, borderRadius: 6 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});

<?php if (!$fbError && $fbTotal > 0): ?>
// 4. Feedback distribution
new Chart(document.getElementById('fbChart'), {
    type: 'bar',
    data: { labels: ['1 ⭐','2 ⭐','3 ⭐','4 ⭐','5 ⭐'], datasets: [{ label: 'Feedback', data: <?= json_encode(array_values($fbDist)) ?>, backgroundColor: ['#e53e3e','#dd6b20','#ecc94b','#68d391','#38a169'], borderRadius: 6 }] },
    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
});
<?php endif; ?>
</script>
</body>
</html>