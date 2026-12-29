<?php
require_once __DIR__ . '/core/functions.php';

// Authentication: Require any active logged in user
requireAnyAuth();

$user = currentUser();
$type = $_GET['type'] ?? '';
$id   = (int)($_GET['id'] ?? 0);

if (!$id || !in_array($type, ['profile', 'application'], true)) {
    http_response_code(400);
    die('Invalid request.');
}

$resumeRelPath = null;
$downloadFilename = 'resume';

if ($type === 'profile') {
    // Only candidates can access profile resumes, and only their own
    if ($user['role'] !== 'candidate') {
        http_response_code(403);
        die('Forbidden.');
    }

    $candidate = Database::fetch("SELECT * FROM candidates WHERE id = ?", [$id]);
    if (!$candidate || (int)$candidate['user_id'] !== (int)$user['id']) {
        http_response_code(403);
        die('Access denied.');
    }

    $resumeRelPath = $candidate['resume'];
    $downloadFilename = 'resume_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $user['name']);

} elseif ($type === 'application') {
    // Candidates can download their own application resume.
    // Companies can download resumes for applications to their own jobs.
    $app = Database::fetch(
        "SELECT a.*, j.company_id, cd.user_id AS candidate_user_id, u.name AS candidate_name
         FROM applications a
         JOIN jobs j ON a.job_id = j.id
         JOIN candidates cd ON a.candidate_id = cd.id
         JOIN users u ON cd.user_id = u.id
         WHERE a.id = ?",
        [$id]
    );

    if (!$app) {
        http_response_code(404);
        die('Application not found.');
    }

    $authorized = false;

    if ($user['role'] === 'candidate') {
        if ((int)$app['candidate_user_id'] === (int)$user['id']) {
            $authorized = true;
        }
    } elseif ($user['role'] === 'company') {
        $company = Database::fetch("SELECT id FROM companies WHERE user_id = ?", [$user['id']]);
        if ($company && (int)$app['company_id'] === (int)$company['id']) {
            $authorized = true;
        }
    }

    if (!$authorized) {
        http_response_code(403);
        die('Access denied.');
    }

    $resumeRelPath = $app['resume'];
    $downloadFilename = 'application_' . $app['id'] . '_resume_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $app['candidate_name']);
}

if (empty($resumeRelPath)) {
    http_response_code(404);
    die('No resume on file.');
}

// Security: Filename sanitization
$cleanFilename = basename($resumeRelPath);

// Target file in secure storage
$filePath = RESUME_STORAGE_PATH . $cleanFilename;

// Determine absolute paths for canonical validation
$realStorageDir = realpath(RESUME_STORAGE_PATH);
$realFilePath = realpath($filePath);

// Check if file exists and is within RESUME_STORAGE_PATH
$isAuthorizedFile = false;
if ($realStorageDir && $realFilePath && strpos($realFilePath, $realStorageDir . DIRECTORY_SEPARATOR) === 0 && is_file($realFilePath)) {
    $isAuthorizedFile = true;
}

// Fallback to legacy path if not found in new storage
if (!$isAuthorizedFile) {
    $legacyStorageDir = realpath(UPLOAD_PATH . 'resumes/');
    $legacyFilePath = realpath(UPLOAD_PATH . 'resumes/' . $cleanFilename);

    if ($legacyStorageDir && $legacyFilePath && strpos($legacyFilePath, $legacyStorageDir . DIRECTORY_SEPARATOR) === 0 && is_file($legacyFilePath)) {
        $realFilePath = $legacyFilePath;
        $isAuthorizedFile = true;
    }
}

if (!$isAuthorizedFile || !is_readable($realFilePath)) {
    http_response_code(404);
    die('File not found or not readable.');
}

$ext = strtolower(pathinfo($realFilePath, PATHINFO_EXTENSION));
$allowedExtensions = ['pdf', 'doc', 'docx'];
if (!in_array($ext, $allowedExtensions)) {
    http_response_code(403);
    die('Forbidden: Invalid file type.');
}

$mimeMap = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];
$contentType = $mimeMap[$ext];

// Output Headers
header('Content-Description: File Transfer');
header('Content-Type: ' . $contentType);
header('Content-Disposition: attachment; filename="' . $downloadFilename . '.' . $ext . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Content-Length: ' . filesize($realFilePath));
header('X-Content-Type-Options: nosniff');

// Clear output buffers
while (ob_get_level()) {
    ob_end_clean();
}

readfile($realFilePath);
exit;
