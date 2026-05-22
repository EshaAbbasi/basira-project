<?php
// api/toggle_favourite.php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/functions.php';

// ── Auth ──────────────────────────────────────────────────────────────────────
$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

// ── Input ─────────────────────────────────────────────────────────────────────
$input     = json_decode(file_get_contents('php://input'), true) ?: [];
$productId = trim((string)($input['product_id'] ?? ''));

if ($productId === '' || $productId === '0') {
    http_response_code(422);
    echo json_encode(['error' => 'Missing or invalid product_id']);
    exit;
}

try {
    $pdo = getDb();  // uses your real DB credentials from includes/db.php

    // ── Ensure favourites table exists with correct schema ────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS favourites (
            favourite_id INT          AUTO_INCREMENT PRIMARY KEY,
            user_id      INT          NOT NULL,
            product_id   VARCHAR(191) NOT NULL,
            created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
            updated_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_user_product (user_id, product_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // ── If productId looks like a slug (not numeric), resolve it to DB id ─────
    // This ensures the heart works even before openProduct() saves the product
    if (!is_numeric($productId)) {
        // Try to find the product in DB by slug
        $st = $pdo->prepare("SELECT product_id FROM products WHERE product_id = ? LIMIT 1");
        $st->execute([$productId]);
        $row = $st->fetch();

        if (!$row) {
            // Product not saved yet — save a minimal stub so we can favourite it
            // The full data will be filled in when user clicks Analyze
            $pdo->prepare("
                INSERT IGNORE INTO products (name, product_id, health_status, sustainability_score)
                VALUES (?, ?, 'caution', 50)
            ")->execute([$productId, $productId]);
        }
        // Keep productId as the slug string — favourites.product_id is VARCHAR
    }

    // ── Check if already favourited ───────────────────────────────────────────
    $stmt = $pdo->prepare(
        "SELECT favourite_id FROM favourites WHERE user_id = ? AND product_id = ? LIMIT 1"
    );
    $stmt->execute([$userId, $productId]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Remove
        $pdo->prepare(
            "DELETE FROM favourites WHERE user_id = ? AND product_id = ?"
        )->execute([$userId, $productId]);
        echo json_encode(['status' => 'removed', 'product_id' => $productId]);
    } else {
        // Add
        $pdo->prepare(
            "INSERT INTO favourites (user_id, product_id, created_at, updated_at)
             VALUES (?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE updated_at = NOW()"
        )->execute([$userId, $productId]);
        echo json_encode(['status' => 'added', 'product_id' => $productId]);
    }

} catch (PDOException $e) {
    error_log('toggle_favourite error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'DB error: ' . $e->getMessage()]);
}