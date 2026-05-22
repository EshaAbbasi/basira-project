<?php
header('Content-Type: application/json');
ob_clean();

require_once __DIR__ . '/../../includes/functions.php';

session_start();
$userId = $_SESSION['user_id'] ?? null;
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$productId = $input['product_id'] ?? null;

if (!$userId || !$productId) {
    echo json_encode(['success' => false, 'error' => 'Invalid request']);
    exit;
}

// DB connection
$host   = 'localhost';
$dbname = 'basira';
$dbuser = 'root';
$dbpass = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'DB error']);
    exit;
}

$stmt = $pdo->prepare("DELETE FROM user_scans WHERE user_id = ? AND product_id = ?");
$stmt->execute([$userId, $productId]);

echo json_encode([
    'success' => true, 
    'deleted' => $stmt->rowCount(),
    'message' => 'Scan removed from history'
]);
?>