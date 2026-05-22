<?php
// ─── api/save_product.php ─────────────────────────────────────────────────────
// Called when user clicks a search result card.
// Saves the full product data to the DB so analysis.php can load it.
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/auth.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
$userId = $_SESSION['user_id'];

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || empty($input['product'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No product data']);
    exit;
}

$p = $input['product'];

// ─── Required fields ──────────────────────────────────────────────────────────
$name     = trim($p['name']     ?? '');
$brand    = trim($p['brand']    ?? '');
$category = trim($p['category'] ?? '');

if (!$name) {
    http_response_code(400);
    echo json_encode(['error' => 'Product name required']);
    exit;
}

$pdo = getDb();

try {
    // Check if product already exists (by name + brand)
    $stmt = $pdo->prepare("SELECT id FROM products WHERE name = ? AND brand = ? LIMIT 1");
    $stmt->execute([$name, $brand]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Update existing record with latest AI data
        $stmt = $pdo->prepare("
            UPDATE products SET
                category             = ?,
                product_type         = ?,
                health_status        = ?,
                health_score         = ?,
                sustainability_score = ?,
                key_ingredients      = ?,
                is_organic           = ?,
                is_vegan             = ?,
                is_fair_trade        = ?,
                is_gluten_free       = ?,
                contains_nuts        = ?,
                contains_parabens    = ?,
                contains_sls         = ?,
                contains_synthetic_dye = ?,
                updated_at           = NOW()
            WHERE id = ?
        ");
        $stmt->execute([
            $p['category']             ?? '',
            $p['product_type']         ?? 'Household',
            $p['health_status']        ?? 'caution',
            (int)($p['health_score']         ?? 50),
            (int)($p['sustainability_score'] ?? 50),
            $p['key_ingredients']      ?? '',
            (int)(bool)($p['is_organic']      ?? false),
            (int)(bool)($p['is_vegan']        ?? false),
            (int)(bool)($p['is_fair_trade']   ?? false),
            (int)(bool)($p['is_gluten_free']  ?? false),
            (int)(bool)($p['contains_nuts']         ?? false),
            (int)(bool)($p['contains_parabens']     ?? false),
            (int)(bool)($p['contains_sls']          ?? false),
            (int)(bool)($p['contains_synthetic_dye']?? false),
            $existing['id']
        ]);
        $productId = $existing['id'];
    } else {
        // Insert new product
        $stmt = $pdo->prepare("
            INSERT INTO products
                (name, brand, category, product_type, health_status, health_score,
                 sustainability_score, key_ingredients, is_organic, is_vegan,
                 is_fair_trade, is_gluten_free, contains_nuts, contains_parabens,
                 contains_sls, contains_synthetic_dye, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())
        ");
        $stmt->execute([
            $name,
            $brand,
            $p['category']             ?? '',
            $p['product_type']         ?? 'Household',
            $p['health_status']        ?? 'caution',
            (int)($p['health_score']         ?? 50),
            (int)($p['sustainability_score'] ?? 50),
            $p['key_ingredients']      ?? '',
            (int)(bool)($p['is_organic']      ?? false),
            (int)(bool)($p['is_vegan']        ?? false),
            (int)(bool)($p['is_fair_trade']   ?? false),
            (int)(bool)($p['is_gluten_free']  ?? false),
            (int)(bool)($p['contains_nuts']         ?? false),
            (int)(bool)($p['contains_parabens']     ?? false),
            (int)(bool)($p['contains_sls']          ?? false),
            (int)(bool)($p['contains_synthetic_dye']?? false),
        ]);
        $productId = $pdo->lastInsertId();
    }

    // Log this as a search/view for dashboard stats
    try {
        $pdo->prepare("
            INSERT INTO search_history (user_id, product_id, searched_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE searched_at = NOW()
        ")->execute([$userId, $productId]);
    } catch (Throwable $e) {
        // search_history table may not exist — ignore
    }

    echo json_encode(['success' => true, 'product_id' => $productId]);

} catch (Throwable $e) {
    error_log('save_product error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}