<?php
// ─── ai_search.php — powered by Groq ─────────────────────────────────────────
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

// ─── Auth ─────────────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// ─── Read JSON body ───────────────────────────────────────────────────────────
$rawInput = file_get_contents('php://input');
$input    = json_decode($rawInput, true);

if (!$input || !is_array($input)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON input']);
    exit;
}

$query = trim($input['q']  ?? '');
$mode  = $input['mode']    ?? 'text';

if ($query === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Empty query']);
    exit;
}

// ─── Groq API config ──────────────────────────────────────────────────────────
// Paste the same API key you use in your other files here
$apiKey  = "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";   // e.g. gsk_xxxxxxxxxxxxxxxxxxxx
$apiUrl  = 'https://api.groq.com/openai/v1/chat/completions';

// Groq free-tier models (tries each until one works)
$models  = [
    'llama-3.3-70b-versatile',
    'llama-3.1-8b-instant',
    'llama3-70b-8192',
    'llama3-8b-8192',
    'mixtral-8x7b-32768',
    'gemma2-9b-it',
];

// ─── Prompt ───────────────────────────────────────────────────────────────────
$systemPrompt = 'You are a product analysis assistant. Given a product name, return a JSON array of 1 to 5 matching products. Only include products of these types: Household, Food Product, Skin Care, Hair Care, Body Care, Beverage. Each product object must have exactly these fields: product_id (string, slug format e.g. dove-bar-soap), name (string), brand (string), category (string), product_type (one of: Household, Food Product, Skin Care, Hair Care, Body Care, Beverage), health_status (one of: safe, caution, unsafe, allergen), health_score (integer 0-100), sustainability_score (integer 0-100), key_ingredients (string, top 5 comma-separated), is_organic (boolean), is_vegan (boolean), is_fair_trade (boolean), is_gluten_free (boolean), contains_nuts (boolean), contains_parabens (boolean), contains_sls (boolean), contains_synthetic_dye (boolean). Return ONLY a valid JSON array. No markdown, no explanation, no extra text.';

$userMessage  = 'Search for this product and return analysis: ' . $query;

// ─── Try each model until one works ──────────────────────────────────────────
$workingModel = null;
$groqData     = null;
$lastError    = '';

foreach ($models as $model) {
    $body = json_encode([
        'model'       => $model,
        'messages'    => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => $userMessage]
        ],
        'temperature' => 0,
        'max_tokens'  => 2048
    ]);

    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ]
    ]);

    $response  = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlError) {
        $lastError = 'cURL error: ' . $curlError;
        continue;
    }

    $decoded = json_decode($response, true);

    if (isset($decoded['error'])) {
        $lastError = $model . ': ' . ($decoded['error']['message'] ?? json_encode($decoded['error']));
        continue;
    }

    if (isset($decoded['choices'][0]['message']['content'])) {
        $workingModel = $model;
        $groqData     = $decoded;
        break;
    }

    $lastError = $model . ': unexpected response — ' . substr($response, 0, 200);
}

// ─── No model worked ─────────────────────────────────────────────────────────
if (!$workingModel || !$groqData) {
    http_response_code(502);
    echo json_encode([
        'error'      => 'Groq API failed. Check your API key.',
        'last_error' => $lastError,
        'tried'      => $models,
        'tip'        => 'Get your free key at console.groq.com'
    ]);
    exit;
}

// ─── Parse response ───────────────────────────────────────────────────────────
$aiText = trim($groqData['choices'][0]['message']['content']);

// Strip markdown fences if model wraps in ```json ... ```
$aiText = preg_replace('/^```(?:json)?\s*/i', '', $aiText);
$aiText = preg_replace('/\s*```$/',           '', $aiText);
$aiText = trim($aiText);

$products = json_decode($aiText, true);

// Try to extract array if there's extra text around it
if (!is_array($products)) {
    if (preg_match('/\[.*\]/s', $aiText, $matches)) {
        $products = json_decode($matches[0], true);
    }
}

if (!is_array($products)) {
    echo json_encode([
        'query'    => $query,
        'results'  => [],
        'source'   => 'groq/' . $workingModel,
        'ai_error' => 'Could not parse response as JSON',
        'raw'      => substr($aiText, 0, 300)
    ]);
    exit;
}

// ─── Sanitize ─────────────────────────────────────────────────────────────────
$typeMap = [
    'food & beverage' => 'Food Product',
    'food'            => 'Food Product',
    'skincare'        => 'Skin Care',
    'haircare'        => 'Hair Care',
    'bodycare'        => 'Body Care',
];

$sanitized = [];
foreach ($products as $p) {
    if (!is_array($p)) continue;

    $type = strtolower(trim($p['product_type'] ?? $p['category'] ?? 'Household'));
    $type = $typeMap[$type] ?? ($p['product_type'] ?? 'Household');

    $sanitized[] = [
        'product_id'             => preg_replace('/[^a-z0-9\-_]/', '', strtolower($p['product_id'] ?? 'product-' . uniqid())),
        'name'                   => substr(strip_tags($p['name']  ?? 'Unknown Product'), 0, 120),
        'brand'                  => substr(strip_tags($p['brand'] ?? ''), 0, 80),
        'category'               => substr(strip_tags($p['category'] ?? ''), 0, 80),
        'product_type'           => $type,
        'health_status'          => in_array($p['health_status'] ?? '', ['safe','caution','unsafe','allergen'])
                                      ? $p['health_status'] : 'caution',
        'health_score'           => max(0, min(100, (int)($p['health_score']         ?? 50))),
        'sustainability_score'   => max(0, min(100, (int)($p['sustainability_score'] ?? 50))),
        'key_ingredients'        => substr(strip_tags($p['key_ingredients'] ?? ''), 0, 300),
        'is_organic'             => (bool)($p['is_organic']             ?? false),
        'is_vegan'               => (bool)($p['is_vegan']               ?? false),
        'is_fair_trade'          => (bool)($p['is_fair_trade']          ?? false),
        'is_gluten_free'         => (bool)($p['is_gluten_free']         ?? false),
        'contains_nuts'          => (bool)($p['contains_nuts']          ?? false),
        'contains_parabens'      => (bool)($p['contains_parabens']      ?? false),
        'contains_sls'           => (bool)($p['contains_sls']           ?? false),
        'contains_synthetic_dye' => (bool)($p['contains_synthetic_dye'] ?? false),
    ];
}

// ─── Return ───────────────────────────────────────────────────────────────────
echo json_encode([
    'query'   => $query,
    'results' => $sanitized,
    'source'  => 'groq/' . $workingModel,
    'count'   => count($sanitized),
    'model'   => $workingModel
]);