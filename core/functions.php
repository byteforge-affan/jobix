<?php
// ─── Bootstrap ───────────────────────────────────────────────────────────────
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

// Session cookie security configuration
// HttpOnly prevents JavaScript access to the cookie
// Secure is only active over HTTPS (allows HTTP dev in XAMPP)
// SameSite=Lax prevents CSRF while allowing top-level navigation
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Lax');
if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
    ini_set('session.cookie_secure', 1);
} else {
    ini_set('session.cookie_secure', 0);
}

ini_set('session.use_strict_mode', 1);
session_start();

// ─── CSRF ─────────────────────────────────────────────────────────────────────
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        // If not in POST (e.g., JSON AJAX request), read from request body
        if (!is_string($token) || $token === '') {
            $input = json_decode(file_get_contents('php://input'), true);
            $token = is_array($input) ? ($input['csrf'] ?? $input['csrf_token'] ?? '') : '';
        }

        if (!is_string($token) || $token === '' || !isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(403);
            die('CSRF token mismatch. Please go back and try again.');
        }
    }
}

// ─── Auth helpers ─────────────────────────────────────────────────────────────
function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

// Session marker tied to the password hash: changing the password ends every session holding the old marker
function sessionMarker(string $passwordHash): string {
    return hash('sha256', $passwordHash);
}

// Returns the logged-in user only if still active; otherwise clears the login. Never redirects (safe for APIs).
function activeUser(): ?array {
    if (!isLoggedIn()) return null;
    $user = Database::fetch("SELECT * FROM users WHERE id = ? AND is_active = 1", [$_SESSION['user_id']]);
    $message = null;
    if (!$user) {
        $message = 'Your account has been deactivated or deleted.';
    } elseif (!is_string($_SESSION['auth_marker'] ?? null)
        || !hash_equals(sessionMarker($user['password']), $_SESSION['auth_marker'])) {
        $message = 'Your session has ended. Please sign in again.';
        $user = null;
    }
    if ($message !== null) {
        // Clear the login
        unset($_SESSION['user_id']);
        unset($_SESSION['user_role']);
        unset($_SESSION['user_name']);
        unset($_SESSION['auth_marker']);
        $_SESSION['flash'] = ['type' => 'danger', 'message' => $message];
    }
    return $user;
}

function currentUser(): ?array {
    if (!isLoggedIn()) return null;
    $user = activeUser();
    if (!$user) redirect('/auth/login.php');
    return $user;
}

function requireAuth(string $role = ''): void {
    if (!isLoggedIn()) {
        redirect('/auth/login.php');
    }
    if ($role && $_SESSION['user_role'] !== $role) {
        redirect('/auth/login.php');
    }
    // Verify account is still active
    currentUser();
}

function requireAnyAuth(): void {
    if (!isLoggedIn()) {
        redirect('/auth/login.php');
    }
    currentUser();
}

// ─── Redirect ─────────────────────────────────────────────────────────────────
function redirect(string $path): never {
    header('Location: ' . BASE_URL . $path);
    exit;
}

// ─── Flash messages ───────────────────────────────────────────────────────────
function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function renderFlash(): string {
    $flash = getFlash();
    if (!$flash) return '';
    $icons = ['success' => 'check-circle', 'danger' => 'x-circle', 'warning' => 'exclamation-triangle', 'info' => 'info-circle'];
    $icon = $icons[$flash['type'] ?? 'info-circle'] ?? 'info-circle';
    return '<div class="alert alert-' . $flash['type'] . ' alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-' . $icon . '"></i>
        <span>' . e($flash['message']) . '</span>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>';
}

// ─── XSS ──────────────────────────────────────────────────────────────────────
function e(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

// ─── URL Validation ────────────────────────────────────────────────────────────
function isValidUrl(?string $url, bool $allowEmpty = true): bool {
    if (empty($url)) {
        return $allowEmpty;
    }
    $url = trim($url);
    if (empty($url)) {
        return $allowEmpty;
    }
    // Validate that it is a proper URL with http or https scheme only
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'])) {
        return false;
    }
    return true;
}

// ─── File upload ──────────────────────────────────────────────────────────────
function uploadFile(array $file, string $subdir, array $allowedTypes, int $maxSize = 5242880): string|false {
    if ($file['error'] !== UPLOAD_ERR_OK) return false;
    if ($file['size'] > $maxSize) return false;

    // Validate extension
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedTypes)) return false;

    // Validate MIME type
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    $mimeMap = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    $isValid = false;
    if (isset($mimeMap[$ext])) {
        if ($mimeType === $mimeMap[$ext]) {
            $isValid = true;
        } elseif ($ext === 'docx' && $mimeType === 'application/octet-stream') {
            // DOCX fallback validation using ZipArchive
            $zip = new ZipArchive();
            if ($zip->open($file['tmp_name']) === true) {
                if ($zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false) {
                    $isValid = true;
                }
                $zip->close();
            }
        }
    }

    if (!$isValid) {
        return false;
    }

    $filename = uniqid() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dir = UPLOAD_PATH . $subdir . '/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    if (move_uploaded_file($file['tmp_name'], $dir . $filename)) {
        return $subdir . '/' . $filename;
    }
    return false;
}

function uploadResume(array $file, int $maxSize = 5242880): string|false {
    if ($file['error'] !== UPLOAD_ERR_OK) return false;
    if ($file['size'] > $maxSize) return false;

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'doc', 'docx'])) return false;

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    $mimeMap = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    $isValid = false;
    if (isset($mimeMap[$ext])) {
        if ($mimeType === $mimeMap[$ext]) {
            $isValid = true;
        } elseif ($ext === 'docx' && $mimeType === 'application/octet-stream') {
            $zip = new ZipArchive();
            if ($zip->open($file['tmp_name']) === true) {
                if ($zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false) {
                    $isValid = true;
                }
                $zip->close();
            }
        }
    }

    if (!$isValid) return false;

    $filename = uniqid() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!is_dir(RESUME_STORAGE_PATH)) {
        if (!mkdir(RESUME_STORAGE_PATH, 0755, true)) return false;
    }
    if (!is_writable(RESUME_STORAGE_PATH)) return false;

    if (move_uploaded_file($file['tmp_name'], RESUME_STORAGE_PATH . $filename)) {
        return $filename;
    }
    return false;
}

// ─── Notifications ────────────────────────────────────────────────────────────
function createNotification(int $userId, string $type, string $title, string $message, string $link = ''): void {
    Database::query(
        "INSERT INTO notifications (user_id, type, title, message, link) VALUES (?,?,?,?,?)",
        [$userId, $type, $title, $message, $link]
    );
}

function getUnreadNotifications(int $userId): array {
    return Database::fetchAll(
        "SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 10",
        [$userId]
    );
}

function markNotificationsRead(int $userId): void {
    Database::query("UPDATE notifications SET is_read = 1 WHERE user_id = ?", [$userId]);
}

// ─── Formatting ───────────────────────────────────────────────────────────────
function formatSalary(?float $min, ?float $max, string $currency = 'PKR'): string {
    if (!$min && !$max) return 'Negotiable';
    if ($min && $max) return $currency . ' ' . number_format($min/1000) . 'k – ' . number_format($max/1000) . 'k';
    if ($min) return $currency . ' ' . number_format($min/1000) . 'k+';
    return $currency . ' Up to ' . number_format($max/1000) . 'k';
}

function timeAgo(string $datetime): string {
    $time = time() - strtotime($datetime);
    $units = [
        31536000 => 'year', 2592000 => 'month', 604800 => 'week',
        86400 => 'day', 3600 => 'hour', 60 => 'minute', 1 => 'second'
    ];
    foreach ($units as $secs => $label) {
        if ($time >= $secs) {
            $val = floor($time / $secs);
            return $val . ' ' . $label . ($val > 1 ? 's' : '') . ' ago';
        }
    }
    return 'just now';
}

function badgeStatus(string $status): string {
    $map = [
        'pending'     => 'warning',
        'reviewed'    => 'info',
        'shortlisted' => 'primary',
        'rejected'    => 'danger',
        'hired'       => 'success',
        'active'      => 'success',
        'inactive'    => 'secondary',
    ];
    $color = $map[$status] ?? 'secondary';
    return '<span class="badge bg-' . $color . ' text-capitalize">' . e($status) . '</span>';
}

function jobTypeBadge(string $type): string {
    $map = [
        'full-time'  => 'primary',
        'part-time'  => 'info',
        'remote'     => 'success',
        'internship' => 'warning',
        'contract'   => 'secondary',
    ];
    $color = $map[$type] ?? 'secondary';
    return '<span class="badge bg-' . $color . '-subtle text-' . $color . ' text-capitalize fw-medium">' . e($type) . '</span>';
}

function avatarUrl(?string $avatar, string $name = 'User'): string {
    if ($avatar && file_exists(UPLOAD_PATH . $avatar)) {
        return UPLOAD_URL . e($avatar);
    }
    $initials = implode('', array_map(fn($w) => strtoupper($w[0]), array_slice(explode(' ', $name), 0, 2)));
    return 'https://ui-avatars.com/api/?name=' . urlencode($name) . '&background=4f46e5&color=fff&size=100';
}

function logoUrl(?string $logo, string $name = 'C'): string {
    if ($logo && file_exists(UPLOAD_PATH . $logo)) {
        return UPLOAD_URL . e($logo);
    }
    return 'https://ui-avatars.com/api/?name=' . urlencode($name) . '&background=0f172a&color=fff&size=80&font-size=0.4&rounded=true';
}

// ─── Global Exception Handler ────────────────────────────────────────────────────
// Register a top-level exception handler to catch any unhandled exceptions.
// This is registered once at bootstrap to ensure all unexpected errors are handled consistently.
// Detects request format: returns HTML for normal browser pages, JSON for AJAX/API requests.
set_exception_handler(function ($e) {
    // Log exception details internally - avoid sensitive information
    // Messages can contain user data, so log only class, code, file and line (no message or stack trace)
    error_log('Unexpected application error: ' . get_class($e) . ' code=' . $e->getCode() . ' in ' . $e->getFile() . ':' . $e->getLine());

    // Determine request format
    $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $acceptsJson = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    $isJsonRequest = $isAjax || $acceptsJson;

    // Set HTTP 500 status
    header('HTTP/1.1 500 Internal Server Error');

    // Return appropriate format
    if ($isJsonRequest) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'An unexpected error occurred. Please try again later.']);
    } else {
        header('Content-Type: text/html');
        echo '<html><head><title>500 Internal Server Error</title></head><body>'
            . '<h1>500 Internal Server Error</h1>'
            . '<p>An unexpected error occurred. Please try again later.</p>'
            . '</body></html>';
    }
    exit;
});
