<?php
require dirname(__DIR__) . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];
session_destroy();

session_start();
$_SESSION['toast_message'] = 'Logged out successfully!';
$_SESSION['toast_type'] = 'info';

header('Location: ' . BASE_URL . '/admin/login.php');
exit;
