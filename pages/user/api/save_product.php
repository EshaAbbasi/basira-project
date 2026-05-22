<?php
// api/save_product.php
// Receives product data from search.php openProduct() and saves to DB.
// Returns { success: true, product_id: <real DB integer id> }

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/functions.php';

// ── Auth ──────────────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
$userId = (int)$_SESSION['user_id'];

// ── Read JSON body ────────────────────────────────────────────────────────────
$raw   = file_get_contents('php://input');
$body  = json_decode($raw, true);

if (!$body || !isset($body['product']) || !is_array($body['product'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid or missing product data']);
    exit;
}

$p   = $body['product'];
$pdo = getDb();

// ── Helper: detect which columns exist in a table ─────────────────────────────
function getColumns(PDO $pdo, string $table): array
{
    $cols = [];
    try {
        foreach ($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $cols[$c['Field']] = true;
        }
    } catch (Throwable $e) {}
    return $cols;
}

$cols = getColumns($pdo, 'products');

// ── Sanitize incoming fields ──────────────────────────────────────────────────
$slug        = preg_replace('/[^a-z0-9\-_]/', '', strtolower((string)($p['product_id'] ?? '')));
if ($slug === '') $slug = 'product-' . uniqid();

$name        = substr(strip_tags((string)($p['name']             ?? 'Unknown Product')), 0, 120);
$brand       = substr(strip_tags((string)($p['brand']            ?? '')), 0, 80);
$category    = substr(strip_tags((string)($p['category']         ?? '')), 0, 80);
$productType = substr(strip_tags((string)($p['product_type']     ?? 'Household')), 0, 60);
$healthStatus = in_array($p['health_status'] ?? '', ['safe','caution','unsafe','allergen'])
                ? $p['health_status'] : 'caution';
$healthScore        = max(0, min(100, (int)($p['health_score']         ?? 50)));
$sustainabilityScore= max(0, min(100, (int)($p['sustainability_score'] ?? 50)));
$keyIngredients     = substr(strip_tags((string)($p['key_ingredients'] ?? '')), 0, 500);

$isOrganic         = (int)(bool)($p['is_organic']             ?? false);
$isVegan           = (int)(bool)($p['is_vegan']               ?? false);
$isFairTrade       = (int)(bool)($p['is_fair_trade']          ?? false);
$isGlutenFree      = (int)(bool)($p['is_gluten_free']         ?? false);
$containsNuts      = (int)(bool)($p['contains_nuts']          ?? false);
$containsParabens  = (int)(bool)($p['contains_parabens']      ?? false);
$containsSls       = (int)(bool)($p['contains_sls']           ?? false);
$containsDye       = (int)(bool)($p['contains_synthetic_dye'] ?? false);

// ── Build INSERT dynamically based on columns that actually exist ──────────────
// Core columns every products table should have:
$fields = ['product_id', 'name'];
$values = [$slug, $name];
$update = ['name = VALUES(name)'];

$optionalMap = [
    'brand'                => [$brand,              'brand = VALUES(brand)'],
    'category'             => [$category,           'category = VALUES(category)'],
    'product_type'         => [$productType,        'product_type = VALUES(product_type)'],
    'health_status'        => [$healthStatus,       'health_status = VALUES(health_status)'],
    'health_score'         => [$healthScore,        'health_score = VALUES(health_score)'],
    'sustainability_score' => [$sustainabilityScore,'sustainability_score = VALUES(sustainability_score)'],
    'key_ingredients'      => [$keyIngredients,     'key_ingredients = VALUES(key_ingredients)'],
    'is_organic'           => [$isOrganic,          'is_organic = VALUES(is_organic)'],
    'is_vegan'             => [$isVegan,             'is_vegan = VALUES(is_vegan)'],
    'is_fair_trade'        => [$isFairTrade,         'is_fair_trade = VALUES(is_fair_trade)'],
    'is_gluten_free'       => [$isGlutenFree,        'is_gluten_free = VALUES(is_gluten_free)'],
    'contains_nuts'        => [$containsNuts,        'contains_nuts = VALUES(contains_nuts)'],
    'contains_parabens'    => [$containsParabens,    'contains_parabens = VALUES(contains_parabens)'],
    'contains_sls'         => [$containsSls,         'contains_sls = VALUES(contains_sls)'],
    'contains_synthetic_dye' => [$containsDye,      'contains_synthetic_dye = VALUES(contains_synthetic_dye)'],
    'scan_mode'            => ['text',               'scan_mode = VALUES(scan_mode)'],
    'created_by'           => [$userId,              null],  // only insert, don't update
];

foreach ($optionalMap as $col => [$val, $upd]) {
    if (isset($cols[$col])) {
        $fields[] = $col;
        $values[] = $val;
        if ($upd !== null) $update[] = $upd;
    }
}

// updated_at
if (isset($cols['updated_at'])) {
    $update[] = 'updated_at = NOW()';
}

$fieldsSql  = implode(', ', array_map(fn($f) => "`$f`", $fields));
$placesSql  = implode(', ', array_fill(0, count($values), '?'));
$updateSql  = implode(', ', $update);

// ── Upsert ────────────────────────────────────────────────────────────────────
try {
    $sql = "INSERT INTO products ($fieldsSql)
            VALUES ($placesSql)
            ON DUPLICATE KEY UPDATE $updateSql";

    $st = $pdo->prepare($sql);
    $st->execute($values);

    // Get the real integer id
    $realId = (int)$pdo->lastInsertId();

    // If lastInsertId is 0 it was an UPDATE (duplicate key), fetch the existing id
    if ($realId === 0) {
        $st2 = $pdo->prepare("SELECT id FROM products WHERE product_id = ? LIMIT 1");
        $st2->execute([$slug]);
        $realId = (int)($st2->fetchColumn() ?: 0);
    }

    // ── Log to user_scans if that table exists ────────────────────────────────
    try {
        $scanCols = getColumns($pdo, 'user_scans');
        if (!empty($scanCols)) {
            $scanFields = ['user_id', 'product_id'];
            $scanVals   = [$userId, $realId];
            $scanExtra  = [];

            if (isset($scanCols['query']))      { $scanFields[] = 'query';     $scanVals[] = $name; }
            if (isset($scanCols['query_text'])) { $scanFields[] = 'query_text';$scanVals[] = $name; }
            if (isset($scanCols['scan_mode']))  { $scanFields[] = 'scan_mode'; $scanVals[] = 'text'; }

            $sf = implode(', ', array_map(fn($f) => "`$f`", $scanFields));
            $sp = implode(', ', array_fill(0, count($scanVals), '?'));
            $pdo->prepare("INSERT INTO user_scans ($sf) VALUES ($sp)")->execute($scanVals);
        }
    } catch (Throwable $e) {
        // Non-blocking — scans log is optional
    }

    echo json_encode([
        'success'    => true,
        'product_id' => $realId,
        'slug'       => $slug,
    ]);

} catch (Throwable $e) {
    error_log('save_product error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'error'   => 'Database error: ' . $e->getMessage(),
        'success' => false,
    ]);
}