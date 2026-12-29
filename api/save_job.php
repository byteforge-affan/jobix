<?php
require_once __DIR__ . '/../core/functions.php';

header('Content-Type: application/json');

if (!activeUser() || $_SESSION['user_role'] !== 'candidate') {
    echo json_encode(['error' => 'Unauthorized']); exit;
}

verify_csrf();

$input  = json_decode(file_get_contents('php://input'), true);
$jobId  = (int)($input['job_id'] ?? 0);

if (!$jobId) { echo json_encode(['error' => 'Invalid job']); exit; }

$candidate = Database::fetch("SELECT id FROM candidates WHERE user_id = ?", [$_SESSION['user_id']]);
if (!$candidate) { echo json_encode(['error' => 'Not a candidate']); exit; }

$pdo = Database::getInstance();

try {
    $pdo->beginTransaction();

    // Lock the candidate row to serialize concurrent save/unsave requests
    $lock = Database::query("SELECT id FROM candidates WHERE user_id = ? FOR UPDATE", [$_SESSION['user_id']]);
    if (!$lock) {
        $pdo->rollBack();
        echo json_encode(['error' => 'Candidate row not found']);
        exit;
    }

    // Check existence after acquiring lock
    $exists = Database::count(
        "SELECT COUNT(*) FROM saved_jobs WHERE candidate_id = ? AND job_id = ?",
        [$candidate['id'], $jobId]
    );

    if ($exists) {
        Database::query("DELETE FROM saved_jobs WHERE candidate_id = ? AND job_id = ?",
            [$candidate['id'], $jobId]);
        $saved = false; // deleted, job is now unsaved
    } else {
        // Only existing, active jobs can be saved (unsaving above is always allowed)
        if (!Database::fetch("SELECT id FROM jobs WHERE id = ? AND is_active = 1", [$jobId])) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['error' => 'This job was not found or is no longer active.']);
            exit;
        }
        Database::query("INSERT IGNORE INTO saved_jobs (candidate_id, job_id) VALUES (?,?)",
            [$candidate['id'], $jobId]);
        $saved = true; // inserted, job is now saved
    }

    $pdo->commit();
    echo json_encode(['saved' => $saved]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['error' => 'Internal server error']);
}
