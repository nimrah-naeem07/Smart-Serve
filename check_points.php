<?php
require __DIR__ . '/config.php';
header('Content-Type: application/json');
$email = trim((string)($_GET['email'] ?? ''));
$stmt = $pdo->prepare('SELECT rewards_points FROM customer_rewards WHERE email = ?');
$stmt->execute([$email]);
$row = $stmt->fetch();
echo json_encode(['points' => $row ? (int)$row['rewards_points'] : 0]);