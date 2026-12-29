<?php
require_once __DIR__ . '/../core/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

verify_csrf();

// Clear all session data
$_SESSION = [];

// Expire the session cookie using the actual parameters from session_get_cookie_params()
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    // Read the secure flag that was set during session bootstrap
    $secure = ini_get('session.cookie_secure');
    // Use the configured SameSite value
    $samesite = $params['samesite'] ?? 'lax';

    setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $params['path'],
    'domain' => $params['domain'],
    'secure' => (bool) $params['secure'],
    'httponly' => (bool) $params['httponly'],
    'samesite' => $params['samesite'] ?? 'Lax',
]);
}

session_destroy();
header('Location: ' . BASE_URL . '/auth/login.php');
exit;
