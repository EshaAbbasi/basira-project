<?php
// pages/user/api/log_search.php
// Logs a search query to user_search_history.
// Called silently from search.php JS after every successful search.

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/db.php';

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$data   = json_decode(file_get_contents('php://input'), true);
$query  = trim($data['query'] ?? '');

if (!$query) {
    echo json_encode(['ok' => false, 'reason' => 'empty query']);
    exit;
}

$searchMode = in_array($data['search_mode'] ?? '', ['text','image']) ? $data['search_mode'] : 'text';

try {
    $pdo = getDb();

    // Insert using the actual column names: query_text and search_mode
    $stmt = $pdo->prepare("
        INSERT INTO user_search_history (user_id, query_text, search_mode, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->execute([$userId, $query, $searchMode]);

    echo json_encode(['ok' => true]);

} catch (Throwable $e) {
    error_log('log_search error: ' . $e->getMessage());
    // Return ok anyway — never break the UI for a logging failure
    echo json_encode(['ok' => false, 'reason' => $e->getMessage()]);
}