<?php
require_once __DIR__ . '/../core/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

if (!activeUser()) { redirect('/auth/login.php'); }

verify_csrf();

markNotificationsRead($_SESSION['user_id']);

$back = $_SERVER['HTTP_REFERER'] ?? BASE_URL . '/' . $_SESSION['user_role'] . '/dashboard.php';
header('Location: ' . $back);
exit;
