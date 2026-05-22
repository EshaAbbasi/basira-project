<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('DB connection failed: ' . $e->getMessage());
}

// ─── AJAX HANDLER (Must be before ANY output) ───────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'get_compare_data') {
    header('Content-Type: application/json');
    $input = json_decode(file_get_contents('php://input'), true);
    $ids = $input['ids'] ?? [];

    if (empty($ids)) {
        echo json_encode([]);
        exit;
    }

    try {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        // Using product_id to match your search page logic
        $stmt = $pdo->prepare("SELECT * FROM products WHERE product_id IN ($placeholders)");
        $stmt->execute($ids);
        $products = $stmt->fetchAll();
        echo json_encode($products);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit; 
}

// ─── SESSION / CURRENT USER ───────────────────────────────────────────────────
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$userId = $_SESSION['user_id'];

// ─── USER INFO ────────────────────────────────────────────────────────────────
$stmtUser = $pdo->prepare("SELECT u.id, u.name FROM users u WHERE u.id = ?");
$stmtUser->execute([$userId]);
$user     = $stmtUser->fetch();
$userName = $user['name'] ?? 'User';
$initials = implode('', array_map(fn($w) => strtoupper($w[0]), array_slice(explode(' ', trim($userName)), 0, 2)));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Compare Products – Basira</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
    <script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
    <style>
        .compare-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.5rem; margin-top: 1rem; }
        .compare-card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 1.5rem; position: relative; display: flex; flex-direction: column; }
        .remove-x { position: absolute; top: 1rem; right: 1rem; cursor: pointer; color: var(--fg3); transition: 0.2s; }
        .remove-x:hover { color: var(--red); }
        .score-row { display: flex; gap: 1rem; margin: 1.5rem 0; }
        .score-item { flex: 1; background: rgba(255,255,255,0.03); border-radius: 8px; padding: 0.75rem; text-align: center; border: 1px solid var(--border); }
        .score-val { font-size: 1.5rem; font-weight: 700; display: block; margin-top: 0.25rem; }
        .spec-label { font-size: 0.7rem; text-transform: uppercase; color: var(--fg3); letter-spacing: 0.05em; margin-bottom: 0.5rem; display: block; }
        .badge { display:inline-block; padding:0.2rem 0.55rem; border-radius:999px; font-size:0.7rem; font-weight:500; }
        .badge-green { background:rgba(34,197,94,0.15); color:#22c55e; }
        .badge-amber { background:rgba(245,158,11,0.15); color:#f59e0b; }
        .badge-red   { background:rgba(239,68,68,0.15); color:#ef4444; }
    </style>
</head>
<body>

<!-- Sidebar (Re-added based on your Search Page structure) -->
<aside class="sidebar">
    <div class="sidebar-logo"><img src="<?= basePath('/images/basira-logo.png') ?>" alt="Basira"></div>
    <nav class="sidebar-nav">
        <div class="sidebar-section">user panel</div>
        <a href="dashboard.php" class="nav-link">Dashboard</a>
        <a href="search.php" class="nav-link">Search Products</a>
        <a href="analysis.php" class="nav-link">Product Analysis</a>
        <a href="compare.php" class="nav-link active">Compare</a>
        <a href="recommendation.php" class="nav-link">Recommendations</a>
        <a href="ai_assistant.php" class="nav-link">AI Assistant</a>
        <a href="favourite.php" class="nav-link">Favourites</a>
        <div class="sidebar-section" style="margin-top:0.5rem">Account</div>
        <a href="userprofile" class="nav-link">Profile</a>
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
            <span class="topbar-title">Product Comparison</span>
        </div>
        <div class="topbar-actions">
            <button class="btn btn-ghost" onclick="clearAll()">Clear All</button>
        </div>

    </header>

    <div class="page-content">
        <div id="compareWrapper">
            <div id="results" class="compare-grid"></div>
        </div>

        <!-- Empty state -->
        <div id="emptyState" style="display:none">
            <div class="card" style="text-align:center;padding:4rem 1rem;color:var(--fg3)">
                <div style="font-size:3rem;margin-bottom:1rem">⚖️</div>
                <div style="font-weight:500;margin-bottom:0.5rem">No products to compare</div>
                <div class="fs-sm mb-4">Add products from the search page to see them side-by-side.</div>
                <a href="search.php" class="btn btn-primary">Go to Search</a>
            </div>
        </div>
    </div>
</div>

<script>
let compareBasket = JSON.parse(sessionStorage.getItem('compare') || '[]');

function loadComparison() {
    const container = document.getElementById('results');
    const empty = document.getElementById('emptyState');

    // Get the full objects directly from the session
    compareBasket = JSON.parse(sessionStorage.getItem('compare') || '[]');

    if (compareBasket.length === 0) {
        container.innerHTML = '';
        empty.style.display = 'block';
        return;
    }

    empty.style.display = 'none';
    
    // We don't need fetch()! Just pass the session data to renderCards
    renderCards(compareBasket);
}

function removeItem(id) {
    // Filter the session basket
    compareBasket = compareBasket.filter(item => {
        // Handle both database IDs and client-generated IDs
        const pid = item.product_id || item.id; 
        return String(pid) !== String(id);
    });
    sessionStorage.setItem('compare', JSON.stringify(compareBasket));
    loadComparison();
}

function renderCards(products) {
    const container = document.getElementById('results');
    const scoreColor = (s) => s >= 70 ? '#22c55e' : s >= 40 ? '#f59e0b' : '#ef4444';

    container.innerHTML = products.map(p => `
        <div class="compare-card">
            <div class="remove-x" onclick="removeItem('${p.product_id}')">
                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M6 18L18 6M6 6l12 12"/></svg>
            </div>
            
            <div style="padding-right:2rem">
                <h3 style="margin:0; font-size:1.15rem; color:var(--fg)">${p.name}</h3>
                <div class="fs-xs text-muted">${p.brand || 'No Brand'} · ${p.category || 'General'}</div>
            </div>

            <div class="score-row">
                <div class="score-item">
                    <span class="spec-label">Health</span>
                    <span class="score-val" style="color:${scoreColor(p.health_score)}">${p.health_score || '—'}</span>
                </div>
                <div class="score-item">
                    <span class="spec-label">Sustain.</span>
                    <span class="score-val" style="color:${scoreColor(p.sustainability_score)}">${p.sustainability_score || '—'}</span>
                </div>
            </div>

            <div style="flex-grow:1">
                <span class="spec-label">Ingredients</span>
                <p class="fs-xs" style="line-height:1.5; color:var(--fg2)">
                    ${p.key_ingredients ? p.key_ingredients.substring(0, 150) + '...' : 'No ingredients available.'}
                </p>
            </div>

            <div style="margin-top:1.5rem">
                <a href="analysis.php?id=${p.product_id}" class="btn btn-outline" style="width:100%; justify-content:center">Full Analysis</a>
            </div>
        </div>
    `).join('');
}

function removeItem(id) {
    compareBasket = compareBasket.filter(item => String(item.product_id) !== String(id));
    sessionStorage.setItem('compare', JSON.stringify(compareBasket));
    loadComparison();
}

function clearAll() {
    if(confirm('Clear all compared items?')) {
        sessionStorage.removeItem('compare');
        compareBasket = [];
        loadComparison();
    }
}

document.addEventListener('DOMContentLoaded', loadComparison);
</script>

</body>
</html>