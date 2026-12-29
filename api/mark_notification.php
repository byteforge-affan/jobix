<?php
require_once __DIR__ . '/../core/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

header('Content-Type: application/json');

if (!activeUser()) { echo json_encode(['ok' => false]); exit; }

verify_csrf();

$input = json_decode(file_get_contents('php://input'), true);
$id = (int)($input['id'] ?? 0);
if ($id) {
    Database::query(
        "UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?",
        [$id, $_SESSION['user_id']]
    );
}

echo json_encode(['ok' => true]);
