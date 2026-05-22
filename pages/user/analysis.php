<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../../includes/functions.php';

//session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$productId = trim((string)($_GET['id'] ?? ''));
$productName = trim((string)($_GET['name'] ?? ''));
$productBrand = trim((string)($_GET['brand'] ?? ''));

$host = 'localhost'; 

define('DB_PORT', '3306'); 

$dbname = 'basiteyl_basira';

$dbuser = 'basiteyl_zainab';   

$dbpass = 'Za811006719*';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('DB connection failed: ' . $e->getMessage());
}

/* ── user ──────────────────────────────────────────────────── */
$stmtUser = $pdo->prepare("SELECT id, name FROM users WHERE id = ?");
$stmtUser->execute([$userId]);
$user     = $stmtUser->fetch() ?: ['name' => 'User'];
$userName = $user['name'];
$initials = implode('', array_map(fn($w) => strtoupper($w[0]),
    array_slice(explode(' ', trim($userName)), 0, 2)));

/* ── column detection ──────────────────────────────────────── */
function detectColumns(PDO $pdo, string $table): array
{
    $cols = [];
    try {
        foreach ($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $n = (string)($c['Field'] ?? '');
            if ($n !== '') $cols[$n] = true;
        }
    } catch (Throwable $e) {}
    return $cols;
}

$productColumns   = detectColumns($pdo, 'products');
$userScansColumns = detectColumns($pdo, 'user_scans');

$hasHealthScoreCol        = isset($productColumns['health_score']);
$hasSustainabilityScoreCol= isset($productColumns['sustainability_score']);
$hasSourceUrlCol          = isset($productColumns['source_url']);
$hasScanModeCol           = isset($productColumns['scan_mode']);
$hasBrandCol              = isset($productColumns['brand']);
$hasCountryCol            = isset($productColumns['country_of_origin'])
                          || isset($productColumns['country'])
                          || isset($productColumns['origin_country']);
$hasDescCol               = isset($productColumns['description'])
                          || isset($productColumns['product_description']);
$hasHealthNotesCol        = isset($productColumns['health_notes'])
                          || isset($productColumns['notes']);
$hasWarningCol            = isset($productColumns['warning_flags'])
                          || isset($productColumns['warnings']);
$hasSustNotesCol          = isset($productColumns['sustainability_notes']);
$hasIngTextCol            = isset($productColumns['ingredients_text'])
                          || isset($productColumns['key_ingredients']);

$hScore  = $hasHealthScoreCol         ? 'health_score'         : '0 AS health_score';
$sScore  = $hasSustainabilityScoreCol ? 'sustainability_score'  : '0 AS sustainability_score';
$srcUrl  = $hasSourceUrlCol           ? 'source_url'           : "'' AS source_url";
$scanMod = $hasScanModeCol            ? 'scan_mode'            : "'' AS scan_mode";

/* ── helper functions ──────────────────────────────────────── */
function clampScore($value): int { return max(0, min(100, (int)$value)); }

function statusClass(string $s): string {
    return match(strtolower($s)) {
        'safe'    => 'badge-green',
        'unsafe'  => 'badge-red',
        'allergen'=> 'badge-rose',
        default   => 'badge-amber'
    };
}
function statusLabel(string $s): string {
    return match(strtolower($s)) {
        'safe'    => 'Safe',
        'unsafe'  => 'Unsafe',
        'allergen'=> 'Allergen',
        default   => 'Caution'
    };
}
function levelLabel(int $score): string {
    if ($score >= 80) return 'High';
    if ($score >= 55) return 'Moderate';
    return 'Low';
}
function firstNonEmpty($row, array $fields): string {
    if (!is_array($row)) return '';
    foreach ($fields as $f) {
        $v = trim((string)($row[$f] ?? ''));
        if ($v !== '') return $v;
    }
    return '';
}

function listFromMixedValue(mixed $value, array $stripPrefixes = ['en:', 'fr:']): array
{
    $items = [];
    if (is_array($value)) {
        $items = $value;
    } elseif (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return [];
        }
        $items = explode(',', $trimmed);
    } elseif ($value !== null) {
        $items = [(string)$value];
    }

    $clean = [];
    foreach ($items as $item) {
        $text = trim((string)$item);
        if ($text === '') {
            continue;
        }
        foreach ($stripPrefixes as $prefix) {
            $text = str_replace($prefix, '', $text);
        }
        $text = trim(str_replace('_', ' ', $text));
        if ($text !== '') {
            $clean[] = ucfirst($text);
        }
    }
    return array_values(array_unique($clean));
}

/* ── load product ──────────────────────────────────────────── */
$product   = null;
$latestQuery = '';

function buildProductSelect(string $hScore, string $sScore, string $srcUrl, string $scanMod): string {
    return "p.*, {$hScore}, {$sScore}, {$srcUrl}, {$scanMod}";
}

if ($productId !== '') {
    $st = $pdo->prepare("SELECT " . buildProductSelect($hScore,$sScore,$srcUrl,$scanMod)
        . " FROM products p WHERE p.product_id = ? LIMIT 1");
    $st->execute([$productId]);
    $product = $st->fetch();
}
if (!$product && $productName !== '') {
    $st = $pdo->prepare("SELECT " . buildProductSelect($hScore,$sScore,$srcUrl,$scanMod)
        . " FROM products p
           WHERE TRIM(LOWER(p.name)) = TRIM(LOWER(?))
             AND (? = '' OR TRIM(LOWER(p.brand)) = TRIM(LOWER(?)))
           ORDER BY p.updated_at DESC LIMIT 1");
    $st->execute([$productName, $productBrand, $productBrand]);
    $product = $st->fetch();
    if ($product) $productId = (string)($product['product_id'] ?? '');
}
$st = $pdo->prepare(
    "SELECT " . buildProductSelect($hScore,$sScore,$srcUrl,$scanMod) . ",
            p.updated_at
     FROM user_scans us
     JOIN products p ON p.product_id = us.product_id
     JOIN product_scores ps ON p.id = ps.product_id
     WHERE us.user_id = ?
     ORDER BY us.created_at DESC
     LIMIT 1"
);
//$st->execute([$userId]);
/* ── latest scan query ─────────────────────────────────────── */
if ($product) {
    $scanQCol = isset($userScansColumns['query']) ? 'query'
              : (isset($userScansColumns['query_text']) ? 'query_text' : null);
    if ($scanQCol) {
        $st = $pdo->prepare("SELECT {$scanQCol} FROM user_scans
                              WHERE user_id=? AND product_id=?
                              ORDER BY created_at DESC LIMIT 1");
        $st->execute([$userId, $productId]);
        $latestQuery = (string)($st->fetchColumn() ?: '');
    }
}

/* ── ingredients from DB ───────────────────────────────────── */
$ingredients = [];
if ($product) {
    try {
        $st = $pdo->prepare("SELECT ingredient_name FROM product_ingredients
                              WHERE product_id = ? ORDER BY ingredient_name ASC");
        $st->execute([$productId]);
        $ingredients = array_values(array_filter(
            array_map('trim', $st->fetchAll(PDO::FETCH_COLUMN))));
    } catch (Throwable $e) { $ingredients = []; }

    if (!$ingredients && !empty($product['key_ingredients'])) {
        $ingredients = array_values(array_filter(
            array_map('trim', explode(',', (string)$product['key_ingredients']))));
    }
}

/* ── user allergens ────────────────────────────────────────── */
$st = $pdo->prepare("SELECT allergen FROM user_allergens WHERE user_id = ?");
$st->execute([$userId]);
$allergens = array_map('strtolower', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);

/* ── OpenFoodFacts enrichment ──────────────────────────────── */
function fetchOpenFoodFactsInsight(string $productName, string $brand = ''): array
{
    $name = trim($productName);
    if ($name === '') return [];

    $query = $name . ($brand !== '' ? ' ' . trim($brand) : '');
    $url   = 'https://world.openfoodfacts.org/cgi/search.pl?search_terms='
           . urlencode($query)
           . '&search_simple=1&action=process&json=1&page_size=1';

    $ctx = stream_context_create(['http' => [
        'method'  => 'GET',
        'timeout' => 6,
        'header'  => "User-Agent: BasiraProductAnalysis/1.0\r\nAccept: application/json\r\n",
    ]]);

    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false || trim($raw) === '') return [];

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded['products'][0])) return [];

    $p = $decoded['products'][0];

    $nutriGrade = strtoupper(trim((string)($p['nutriscore_grade'] ?? '')));
    $ecoGrade   = strtoupper(trim((string)($p['ecoscore_grade']   ?? '')));
    foreach ([&$nutriGrade, &$ecoGrade] as &$g) {
        if (in_array(strtolower($g), ['unknown','not-applicable','not_applicable','n/a'], true)) $g = '';
    }
    unset($g);

    $gradeToHealth = ['A'=>95,'B'=>82,'C'=>68,'D'=>51,'E'=>35];
    $gradeToEco    = ['A'=>92,'B'=>80,'C'=>66,'D'=>49,'E'=>28];

    /* OFF lists can be either arrays or comma-separated strings */
    $allergenList = listFromMixedValue($p['allergens_tags'] ?? ($p['allergens'] ?? ''));
    $traceList    = listFromMixedValue($p['traces_tags'] ?? ($p['traces'] ?? ''));
    $additiveList = listFromMixedValue($p['additives_tags'] ?? ($p['additives'] ?? ''));

    /* countries */
    $countries = trim((string)($p['countries'] ?? $p['countries_tags'] ?? ''));
    $countries  = implode(', ', array_map(
        fn($c) => trim(str_replace('en:', '', $c)),
        explode(',', $countries)
    ));

    /* categories → description fallback */
    $categories = trim((string)($p['categories'] ?? ''));

    return [
        'source'               => 'OpenFoodFacts',
        'product_name'         => trim((string)($p['product_name'] ?? '')),
        'brand'                => trim((string)($p['brands'] ?? '')),
        'ingredients_text'     => trim((string)($p['ingredients_text'] ?? '')),
        'countries'            => $countries,
        'categories'           => $categories,
        'quantity'             => trim((string)($p['quantity'] ?? '')),
        'url'                  => trim((string)($p['url'] ?? '')),
        'nutriscore_grade'     => $nutriGrade,
        'ecoscore_grade'       => $ecoGrade,
        'health_score'         => $gradeToHealth[$nutriGrade] ?? null,
        'sustainability_score' => $gradeToEco[$ecoGrade]      ?? null,
        'allergens'            => $allergenList,
        'traces'               => $traceList,
        'additives'            => $additiveList,
        'nova_group'           => trim((string)($p['nova_group'] ?? '')),
        'packaging'            => trim((string)($p['packaging'] ?? '')),
        'labels'               => trim((string)($p['labels'] ?? '')),
    ];
}

$productRow = is_array($product) ? $product : [];

$internetInsight             = fetchOpenFoodFactsInsight(
    (string)($productRow['name'] ?? $productName),
    (string)($productRow['brand'] ?? $productBrand)
);
$internetHealthScore         = isset($internetInsight['health_score'])
                             ? clampScore((int)$internetInsight['health_score']) : null;
$internetSustainabilityScore = isset($internetInsight['sustainability_score'])
                             ? clampScore((int)$internetInsight['sustainability_score']) : null;
$internetNutriGrade          = trim((string)($internetInsight['nutriscore_grade'] ?? ''));
$internetEcoGrade            = trim((string)($internetInsight['ecoscore_grade']   ?? ''));
$internetIngredientsText     = trim((string)($internetInsight['ingredients_text'] ?? ''));
$internetAllergens           = (array)($internetInsight['allergens'] ?? []);
$internetTraces              = (array)($internetInsight['traces'] ?? []);
$internetAdditives           = (array)($internetInsight['additives'] ?? []);
$internetNovaGroup           = trim((string)($internetInsight['nova_group'] ?? ''));
$internetBrand               = trim((string)($internetInsight['brand']    ?? ''));
$internetCountries           = trim((string)($internetInsight['countries'] ?? ''));
$internetCategories          = trim((string)($internetInsight['categories'] ?? ''));
$internetPackaging           = trim((string)($internetInsight['packaging'] ?? ''));
$internetLabels              = trim((string)($internetInsight['labels']    ?? ''));

/* ── merge: internet fills "Not provided" gaps ─────────────── */
$displayBrand    = firstNonEmpty($productRow, ['brand'])    ?: $internetBrand    ?: $productBrand;
$displayCountry  = firstNonEmpty($productRow, ['country_of_origin','country','origin_country'])
                 ?: $internetCountries;
$displayDesc     = firstNonEmpty($productRow, ['description','product_description','desc'])
                 ?: ($internetCategories !== '' ? 'Category: ' . $internetCategories : '');
$internetHealthNotesParts = [];
if ($internetNutriGrade !== '') {
    $internetHealthNotesParts[] = 'Nutri grade: ' . $internetNutriGrade;
}
if ($internetNovaGroup !== '') {
    $internetHealthNotesParts[] = 'NOVA group: ' . $internetNovaGroup;
}
if (!empty($internetAdditives)) {
    $internetHealthNotesParts[] = 'Additives: ' . implode(', ', $internetAdditives);
}
$internetWarningParts = [];
if (!empty($internetAllergens)) {
    $internetWarningParts[] = 'Allergens: ' . implode(', ', $internetAllergens);
}
if (!empty($internetTraces)) {
    $internetWarningParts[] = 'May contain traces of: ' . implode(', ', $internetTraces);
}
$displayHealthNotes   = firstNonEmpty($productRow, ['health_notes','notes'])
                      ?: implode(' | ', $internetHealthNotesParts);
$displayWarning       = firstNonEmpty($productRow, ['warning_flags','warnings'])
                      ?: implode(' | ', $internetWarningParts);
$displaySustNotes     = firstNonEmpty($productRow, ['sustainability_notes'])
                      ?: ($internetLabels !== '' ? 'Labels: ' . $internetLabels : '');
$displayIngText       = firstNonEmpty($productRow, ['ingredients_text','key_ingredients'])
                      ?: $internetIngredientsText;
$displayPackaging     = firstNonEmpty($productRow, ['packaging']) ?: $internetPackaging;

/* scores: prefer DB > internet */
$healthScore         = clampScore((int)($productRow['health_score'] ?? 0));
$sustainabilityScore = clampScore((int)($productRow['sustainability_score'] ?? 0));
if ($healthScore === 0 && $internetHealthScore !== null)         $healthScore         = $internetHealthScore;
if ($sustainabilityScore === 0 && $internetSustainabilityScore !== null) $sustainabilityScore = $internetSustainabilityScore;

$healthStatus = strtolower((string)($productRow['health_status'] ?? 'caution'));

/* ── persist enriched data back to DB ─────────────────────── */
if (!empty($internetInsight) && $productId !== '') {
    try {
        /* Ensure enrichment columns exist */
        $enrichCols = [
            'internet_brand'            => "VARCHAR(255) NULL",
            'internet_country'          => "VARCHAR(255) NULL",
            'internet_categories'       => "TEXT NULL",
            'internet_ingredients_text' => "TEXT NULL",
            'internet_allergens'        => "TEXT NULL",
            'internet_health_score'     => "INT NULL",
            'internet_sustainability_score' => "INT NULL",
            'internet_nutriscore_grade' => "VARCHAR(10) NULL",
            'internet_ecoscore_grade'   => "VARCHAR(10) NULL",
            'internet_packaging'        => "VARCHAR(255) NULL",
            'internet_labels'           => "TEXT NULL",
            'internet_source_url'       => "TEXT NULL",
            'internet_fetched_at'       => "TIMESTAMP NULL",
        ];
        $existingCols = detectColumns($pdo, 'products');
        foreach ($enrichCols as $col => $def) {
            if (!isset($existingCols[$col])) {
                $pdo->exec("ALTER TABLE products ADD COLUMN `{$col}` {$def}");
            }
        }

        $updateFields = [];
        $updateVals   = [];

        $map = [
            'internet_brand'            => $internetBrand,
            'internet_country'          => $internetCountries,
            'internet_categories'       => $internetCategories,
            'internet_ingredients_text' => $internetIngredientsText,
            'internet_allergens'        => implode(', ', $internetAllergens),
            'internet_health_score'     => $internetHealthScore,
            'internet_sustainability_score' => $internetSustainabilityScore,
            'internet_nutriscore_grade' => $internetNutriGrade,
            'internet_ecoscore_grade'   => $internetEcoGrade,
            'internet_packaging'        => $internetPackaging,
            'internet_labels'           => $internetLabels,
            'internet_source_url'       => $internetInsight['url'] ?? '',
            'internet_fetched_at'       => date('Y-m-d H:i:s'),
        ];

        foreach ($map as $col => $val) {
            if ($val !== null && (string)$val !== '') {
                $updateFields[] = "`{$col}` = ?";
                $updateVals[]   = $val;
            }
        }

        /* Also fill core columns if they are empty */
        if ($hasBrandCol && $internetBrand !== '') {
            $updateFields[] = "brand = COALESCE(NULLIF(TRIM(brand),''), ?)";
            $updateVals[]   = $internetBrand;
        }
        if ($hasCountryCol && $internetCountries !== '') {
            $colName = isset($productColumns['country_of_origin']) ? 'country_of_origin'
                     : (isset($productColumns['country']) ? 'country' : 'origin_country');
            $updateFields[] = "`{$colName}` = COALESCE(NULLIF(TRIM(`{$colName}`),''), ?)";
            $updateVals[]   = $internetCountries;
        }
        if ($hasIngTextCol && $internetIngredientsText !== '') {
            $colName = isset($productColumns['ingredients_text']) ? 'ingredients_text' : 'key_ingredients';
            $updateFields[] = "`{$colName}` = COALESCE(NULLIF(TRIM(`{$colName}`),''), ?)";
            $updateVals[]   = $internetIngredientsText;
        }
        if ($hasHealthScoreCol && $internetHealthScore !== null && (int)($productRow['health_score'] ?? 0) === 0) {
            $updateFields[] = "health_score = ?";
            $updateVals[]   = $internetHealthScore;
        }
        if ($hasSustainabilityScoreCol && $internetSustainabilityScore !== null && (int)($productRow['sustainability_score'] ?? 0) === 0) {
            $updateFields[] = "sustainability_score = ?";
            $updateVals[]   = $internetSustainabilityScore;
        }

        if (!empty($updateFields)) {
            $updateVals[] = $productId;
            $pdo->prepare("UPDATE products SET " . implode(', ', $updateFields) . " WHERE product_id = ?")
                ->execute($updateVals);
        }
    } catch (Throwable $e) {
        // Non-blocking
    }
}

/* ── sub-scores ────────────────────────────────────────────── */
$carbonScore       = clampScore((int)round($sustainabilityScore * 0.95));
$recyclabilityScore= clampScore((int)round($sustainabilityScore + 4));
$ethicalScore      = clampScore((int)round($sustainabilityScore * 0.9 + 6));
$packagingScore    = clampScore((int)round($sustainabilityScore * 0.72));

/* ── allergen / profile match ──────────────────────────────── */
$nutKeywords = ['nut','hazelnut','almond','peanut','cashew','pistachio','walnut'];
$containsNutIngredients = false;
$allIngredientsSrc = array_merge($ingredients, explode(',', $displayIngText));
foreach ($allIngredientsSrc as $ing) {
    $needle = strtolower($ing);
    foreach ($nutKeywords as $kw) {
        if (strpos($needle, $kw) !== false) { $containsNutIngredients = true; break 2; }
    }
}

/* Check internet allergens against user profile */
$internetAllergenMatch = [];
foreach ($allergens as $userAllergen) {
    foreach ($internetAllergens as $productAllergen) {
        if (strpos(strtolower($productAllergen), $userAllergen) !== false
         || strpos($userAllergen, strtolower($productAllergen)) !== false) {
            $internetAllergenMatch[] = $productAllergen;
        }
    }
}

$hasNutAllergy = in_array('nuts', $allergens, true) || in_array('nut', $allergens, true);
$profileMatchText  = 'No profile conflict';
$profileMatchClass = 'badge-green';
$profileWarning    = 'No health-profile mismatch was detected for your saved allergens.';

if (!empty($internetAllergenMatch)) {
    $profileMatchText  = 'Alert: ' . implode(', ', array_unique($internetAllergenMatch));
    $profileMatchClass = 'badge-red';
    $profileWarning    = 'Your allergen profile matches ingredients found in this product: ' . implode(', ', array_unique($internetAllergenMatch)) . '.';
} elseif ($hasNutAllergy && $containsNutIngredients) {
    $profileMatchText  = 'High Alert: Nuts';
    $profileMatchClass = 'badge-red';
    $profileWarning    = 'Your profile includes nut allergy and this product contains nut-related ingredients.';
} elseif ($hasNutAllergy) {
    $profileMatchText  = 'Check Cross-Contamination';
    $profileMatchClass = 'badge-amber';
    $profileWarning    = 'You have nut allergy in profile. Ingredients do not list nuts directly — verify cross-contamination risk.';
}

/* ── analysis log table ────────────────────────────────────── */
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_product_analysis (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        product_id VARCHAR(191) NOT NULL,
        sustainability_score INT NULL,
        health_score INT NULL,
        profile_warning VARCHAR(255) NULL,
        internet_enriched TINYINT(1) DEFAULT 0,
        viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_viewed (user_id, viewed_at),
        INDEX idx_product (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($productId !== '') {
        $pdo->prepare("INSERT INTO user_product_analysis
            (user_id, product_id, sustainability_score, health_score, profile_warning, internet_enriched, viewed_at)
            VALUES (?,?,?,?,?,?,NOW())")
            ->execute([$userId, $productId, $sustainabilityScore, $healthScore, $profileMatchText,
                       !empty($internetInsight) ? 1 : 0]);
    }
} catch (Throwable $e) {}

/* ── similar alternatives ──────────────────────────────────── */
$alternatives = [];
if ($productId !== '') {
    try {
        $altSt = $pdo->prepare("
            SELECT p.product_id, p.name,
                   COALESCE(NULLIF(TRIM(p.brand),''), p.internet_brand, 'Unknown Brand') AS brand,
                   " . ($hasSustainabilityScoreCol ? "p.sustainability_score" : "0") . " AS sustainability_score,
                   " . ($hasHealthScoreCol ? "p.health_score" : "0") . " AS health_score,
                   " . ($hasSustainabilityScoreCol ? "COALESCE(p.internet_sustainability_score,0)" : "0") . " AS internet_sustainability_score
            FROM products p
            WHERE p.product_id <> ?
              AND p.product_id IN (
                  SELECT DISTINCT pi.product_id FROM product_ingredients pi
                  WHERE pi.product_id <> ?
                  LIMIT 20
              )
            ORDER BY " . ($hasSustainabilityScoreCol ? "GREATEST(COALESCE(p.sustainability_score,0), COALESCE(p.internet_sustainability_score,0))" : "p.product_id") . " DESC
            LIMIT 3
        ");
        $altSt->execute([$productId, $productId]);
        $alternatives = $altSt->fetchAll();
    } catch (Throwable $e) {
        $alternatives = [];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Product Analysis - Basira</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
</head>
<body>
<!-- Sidebar -->
<aside class="sidebar">
  <div class="sidebar-logo"><img src="<?= basePath('/images/basira-logo.png') ?>"></div>
  <nav class="sidebar-nav">
    <div class="sidebar-section">user panel</div>
    <a href="dashboard.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
      Dashboard
    </a>
    <a href="search.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
      Search Products
    </a>
    <a href="analysis.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 19v-6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2zm0 0V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v10m-6 0a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2m0 0V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v14a2 2 0 0 0-2 2h-2a2 2 0 0 1-2-2z"/></svg>
      Product Analysis
    </a>
   
    <a href="ai-assistant.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 10c0-2.209 1.791-4 4-4s4 1.791 4 4v4a4 4 0 0 1-8 0v-4z"/><path d="M12 18v3"/><path d="M9 21h6"/></svg>
      AI Assistant
    </a>
    <a href="feedback.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
      Feedback
    </a>
    <a href="favourite.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/></svg>
      Favourites
    </a>
    <a href="help.php" class="nav-link">
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="10"/>
        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
        <line x1="12" y1="17" x2="12.01" y2="17"/>
    </svg>
    Help
</a>
    <div class="sidebar-section" style="margin-top:0.5rem">Account</div>
    <a href="userprofile.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      Profile
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar"><?= htmlspecialchars($initials) ?></div>
      <div>
        <div style="font-size:0.8rem;color:var(--fg);font-weight:500"><?= htmlspecialchars($userName) ?></div>
        <div style="font-size:0.72rem;color:var(--fg3)">Consumer</div>
      </div>
    </div>
  </div>
</aside>
<div class="main">
  <header class="topbar">
    <div class="flex items-center gap-3">
      <a href="search.php" class="btn btn-ghost" style="padding:0.3rem">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
      </a>
      <span class="topbar-title">Product Analysis</span>
    </div>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="themeToggle">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
     
  </header>

  <div class="page-content">
    <?php if (!$product): ?>
      <div class="card" style="text-align:center;padding:2rem">
        <h1 style="font-size:1.2rem;font-weight:600;margin-bottom:0.5rem">No product selected</h1>
        <p class="text-muted mb-3">Search for a product first, then click Analyze.</p>
        <a href="search.php" class="btn btn-primary">Go to Search</a>
      </div>
    <?php else: ?>

    <!-- ── Product header ─────────────────────────────────── -->
    <div class="card mb-4">
      <div style="display:flex;gap:1.5rem;align-items:flex-start;flex-wrap:wrap">
        <div style="width:80px;height:80px;background:var(--green-bg);border-radius:var(--radius-lg);display:flex;align-items:center;justify-content:center;font-size:2rem;flex-shrink:0">📦</div>
        <div style="flex:1;min-width:200px">
          <div style="display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;margin-bottom:0.375rem">
            <h1 style="font-size:1.25rem;font-weight:600"><?= htmlspecialchars($product['name'] ?: 'Unknown Product') ?></h1>
            <span class="badge <?= statusClass($healthStatus) ?>" style="font-size:0.8rem;padding:0.25rem 0.75rem">● <?= statusLabel($healthStatus) ?></span>
          </div>
          <div class="text-muted fs-sm mb-3">
            <?= htmlspecialchars($displayBrand ?: 'Unknown Brand') ?>
            <?php if ($displayCountry !== ''): ?>
              · 🌍 <?= htmlspecialchars($displayCountry) ?>
            <?php endif; ?>
            <?= !empty($product['scan_mode']) ? ' · Mode: ' . htmlspecialchars(strtoupper((string)$product['scan_mode'])) : '' ?>
            <?= $latestQuery !== '' ? ' · Query: ' . htmlspecialchars($latestQuery) : '' ?>
          </div>
          <div style="display:flex;gap:0.375rem;flex-wrap:wrap">
           
            <?php if (!empty($internetInsight)): ?>
              <span class="badge badge-green">🌐 Internet Enriched</span>
            <?php endif; ?>
            <span class="badge badge-gray">ID: <?= htmlspecialchars($productId) ?></span>
            <span class="badge badge-gray">Updated: <?= htmlspecialchars($product['updated_at'] ?? date('Y-m-d H:i:s')) ?></span>
            <?php if ($internetNutriGrade !== ''): ?>
              <span class="badge badge-amber">Nutri-Grade: <?= htmlspecialchars($internetNutriGrade) ?></span>
            <?php endif; ?>
            <?php if ($internetEcoGrade !== ''): ?>
              <span class="badge badge-green">Eco-Grade: <?= htmlspecialchars($internetEcoGrade) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div style="display:flex;gap:1.5rem;align-items:center">
          <div class="score-ring" data-score="<?= $sustainabilityScore ?>"></div>
          <div class="score-ring" data-score="<?= $healthScore ?>"></div>
        </div>
      </div>
    </div>

    <!-- ── Scores ─────────────────────────────────────────── -->
    <div class="grid-2" style="margin-bottom:1.25rem">
      <div class="card">
        <div class="card-header">
          <span class="card-title">🌱 Sustainability Score</span>
          <span style="font-size:1.5rem;font-weight:700;color:var(--green)"><?= $sustainabilityScore ?><span style="font-size:0.8rem;color:var(--fg3);font-weight:400">/100</span></span>
        </div>
        <div style="display:flex;flex-direction:column;gap:0.875rem">
          <?php foreach ([
            ['Carbon Footprint',  $carbonScore,        'green'],
            ['Recyclability',     $recyclabilityScore, 'green'],
            ['Ethical Sourcing',  $ethicalScore,       'green'],
            ['Packaging',         $packagingScore,     'amber'],
          ] as [$label,$score,$color]): ?>
          <div>
            <div class="flex justify-between mb-1">
              <span class="fs-sm"><?= $label ?></span>
              <span class="fs-sm text-<?= $color ?>"><?= levelLabel($score) ?></span>
            </div>
            <div class="progress"><div class="progress-fill fill-<?= $color ?>" style="width:<?= $score ?>%"></div></div>
          </div>
          <?php endforeach; ?>
          <?php if ($displayPackaging !== ''): ?>
            <div class="fs-xs text-muted">📦 Packaging info: <?= htmlspecialchars($displayPackaging) ?></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <span class="card-title">❤️ Health Risk Analysis</span>
          <span style="font-size:1.5rem;font-weight:700;color:var(--green)"><?= $healthScore ?><span style="font-size:0.8rem;color:var(--fg3);font-weight:400">/100</span></span>
        </div>
        <div style="display:flex;flex-direction:column;gap:0.75rem">
          <?php foreach ([
            ['Health Status',      statusLabel($healthStatus), statusClass($healthStatus)],
            ['Source',             strtoupper((string)($product['scan_mode'] ?? 'TEXT')), 'badge-green'],
            ['Ingredients Parsed', count($ingredients), 'badge-green'],
          ] as [$lbl,$val,$cls]): ?>
          <div style="display:flex;justify-content:space-between;align-items:center;padding:0.625rem;background:var(--green-bg);border-radius:var(--radius)">
            <span class="fs-sm"><?= $lbl ?></span>
            <span class="badge <?= $cls ?>"><?= htmlspecialchars((string)$val) ?></span>
          </div>
          <?php endforeach; ?>
          <div style="display:flex;justify-content:space-between;align-items:center;padding:0.625rem;background:var(--amber-bg);border-radius:var(--radius)">
            <span class="fs-sm">Your Profile Match</span>
            <span class="badge <?= $profileMatchClass ?>"><?= htmlspecialchars($profileMatchText) ?></span>
          </div>
          <div class="text-muted" style="font-size:0.78rem">⚠️ <?= htmlspecialchars($profileWarning) ?></div>
        </div>
      </div>
    </div>

    <!-- ── Allergen alert (internet-sourced) ─────────────── -->
    <?php if (!empty($internetAllergens)): ?>
    <div class="card mb-4" style="border-left:3px solid var(--red,#ef4444)">
      <div class="card-header">
        <span class="card-title">🚨 Allergen Information <small style="font-weight:400;font-size:0.8rem">(from OpenFoodFacts)</small></span>
        <span class="badge badge-red"><?= count($internetAllergens) ?> detected</span>
      </div>
      <div style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.5rem">
        <?php foreach ($internetAllergens as $allergen): ?>
          <?php $isMatch = in_array(strtolower($allergen), $allergens, true)
                        || array_filter($allergens, fn($a) => strpos(strtolower($allergen), $a) !== false); ?>
          <span class="badge <?= $isMatch ? 'badge-red' : 'badge-amber' ?>">
            <?= $isMatch ? '⚠️ ' : '' ?><?= htmlspecialchars($allergen) ?>
          </span>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($internetAllergenMatch)): ?>
        <div class="text-muted fs-sm" style="color:var(--red,#ef4444)">
          Your saved allergens match: <?= htmlspecialchars(implode(', ', array_unique($internetAllergenMatch))) ?>
        </div>
      <?php endif; ?>
      <div class="text-muted fs-sm">Red badges = matches your allergen profile. Orange = present in product.</div>
    </div>
    <?php endif; ?>

    <!-- ── Ingredients ───────────────────────────────────── -->
    <div class="card mb-4">
      <div class="card-header">
        <span class="card-title">Ingredients</span>
        
      <div style="display:flex;gap:0.5rem;flex-wrap:wrap">
        <?php if (empty($ingredients)): ?>
          <span class="badge badge-gray">No ingredients saved yet</span>
        <?php else: ?>
          <?php foreach ($ingredients as $ing): ?>
            <span class="badge badge-green"><?= htmlspecialchars($ing) ?></span>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <?php if ($displayIngText !== '' && empty($ingredients)): ?>
        <div style="margin-top:0.75rem;padding:0.75rem;background:var(--bg2);border:1px solid var(--border);border-radius:var(--radius)">
          <div class="fs-xs text-muted mb-1">Full Ingredients Text (Internet)</div>
          <div style="font-size:0.85rem"><?= nl2br(htmlspecialchars($displayIngText)) ?></div>
        </div>
      <?php endif; ?>
      <div class="divider"></div>
      
    </div>

    <!-- ── Additional details (DB + internet merged) ──────── -->
    <div class="card mb-4">
      <div class="card-header">
        <span class="card-title">Additional Product Details</span>
     
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:0.75rem">
        <?php
        $detailFields = [
          ['Country of Origin',    $displayCountry   !== '' ? $displayCountry   : null],
          ['Brand',                $displayBrand     !== '' ? $displayBrand     : null],
          ['Description / Category', $displayDesc   !== '' ? $displayDesc      : null],
          ['Health Notes',         $displayHealthNotes !== '' ? $displayHealthNotes : null],
          ['Warning Flags',        $displayWarning   !== '' ? $displayWarning   : null],
          ['Sustainability Notes', $displaySustNotes !== '' ? $displaySustNotes : null],
          ['Ingredients Text',     $displayIngText   !== '' ? $displayIngText   : null],
          ['Packaging',            $displayPackaging !== '' ? $displayPackaging : null],
          ['Labels / Certifications', $internetLabels !== '' ? $internetLabels : null],
        ];
        foreach ($detailFields as [$label, $value]):
        ?>
          <div style="padding:0.75rem;background:var(--bg2);border:1px solid var(--border);border-radius:var(--radius)">
            <div class="fs-xs text-muted mb-1"><?= $label ?></div>
            <div><?= $value !== null ? nl2br(htmlspecialchars($value)) : '<span style="color:var(--fg3);font-size:0.85rem">Not available</span>' ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- ── Internet Product Insights ─────────────────────── -->
    <div class="card mb-4">
      <div class="card-header">
        <span class="card-title">🌐 Internet Product Insights</span>
        
      </div>
      <?php if (empty($internetInsight)): ?>
        <div class="text-muted fs-sm">No internet product data found for this item. This is common for household/non-food items.</div>
      <?php else: ?>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:0.75rem">
        <?php
        $offFields = [
          ['Source',                     $internetInsight['source']],
          ['Brand (Internet)',            $internetBrand          ?: null],
          ['Country (Internet)',          $internetCountries      ?: null],
          ['Health Score (Internet)',     $internetHealthScore    !== null ? $internetHealthScore.'/100' : null],
          ['Sustainability (Internet)',   $internetSustainabilityScore !== null ? $internetSustainabilityScore.'/100' : null],
          ['Nutri Grade',                $internetNutriGrade     ?: null],
          ['Eco Grade',                  $internetEcoGrade       ?: null],
          ['Categories',                 $internetCategories     ?: null],
          ['Packaging',                  $internetPackaging      ?: null],
          ['Labels',                     $internetLabels         ?: null],
          ['Ingredients (Internet)',      $internetIngredientsText ?: null],
        ];
        foreach ($offFields as [$lbl,$val]):
        ?>
          <div style="padding:0.75rem;background:var(--bg2);border:1px solid var(--border);border-radius:var(--radius)">
            <div class="fs-xs text-muted mb-1"><?= $lbl ?></div>
            <div><?= $val !== null ? nl2br(htmlspecialchars((string)$val)) : '<span style="color:var(--fg3);font-size:0.85rem">Not in source</span>' ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($internetInsight['url'])): ?>
        <div style="margin-top:0.75rem">
          <a href="<?= htmlspecialchars($internetInsight['url']) ?>" target="_blank" rel="noopener"
             class="btn btn-outline" style="font-size:0.8rem">🔗 View on OpenFoodFacts</a>
        </div>
      <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- ── Similar Safe Alternatives ─────────────────────── -->
    <?php if (!empty($alternatives)): ?>
    <div class="card mb-4">
      <div class="card-header">
        <span class="card-title">⭐ Similar Safe Alternatives</span>
        <a href="recommendation.php" style="font-size:0.8rem;color:var(--green)">See all →</a>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:0.75rem">
        <?php foreach ($alternatives as $alt): ?>
          <?php
          $altBrand = trim((string)($alt['brand'] ?? ''));
          $altScore = max((int)($alt['sustainability_score'] ?? 0), (int)($alt['internet_sustainability_score'] ?? 0));
          ?>
          <a href="analysis.php?id=<?= urlencode($alt['product_id']) ?>"
             style="display:block;padding:1rem;background:var(--bg2);border:1px solid var(--border);border-radius:var(--radius);text-decoration:none;color:inherit;transition:border-color 0.15s"
             onmouseover="this.style.borderColor='var(--green)'" onmouseout="this.style.borderColor='var(--border)'">
            <div style="font-weight:600;font-size:0.95rem;margin-bottom:0.25rem"><?= htmlspecialchars($alt['name'] ?: 'Product') ?></div>
            <div class="text-muted fs-sm mb-2"><?= htmlspecialchars($altBrand ?: 'Unknown Brand') ?></div>
            <span class="badge badge-green"><?= $altScore ?> Sustainability</span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php endif; ?>
  </div><!-- /page-content -->
</div><!-- /main -->

<script src="<?= basePath('/js/app.js') ?>"></script>
</body>
</html>