<?php
require __DIR__ . '/config.php';
header('Content-Type: application/json');
if (empty($_SESSION['customer_id'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'Please log in.']));
}
$stmt = $pdo->prepare('SELECT rewards_points FROM customer_rewards WHERE id = ?');
$stmt->execute([(int)$_SESSION['customer_id']]);
$row = $stmt->fetch();
echo json_encode(['points' => $row ? (int)$row['rewards_points'] : 0]);