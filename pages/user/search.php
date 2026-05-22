<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

$pdo = getDb();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$userId = $_SESSION['user_id'];

$stmtUser = $pdo->prepare("SELECT id, name FROM users WHERE id = ?");
$stmtUser->execute([$userId]);
$user     = $stmtUser->fetch();
$userName = $user['name'] ?? 'User';
$initials = implode('', array_map(fn($w) => strtoupper($w[0]), array_slice(explode(' ', trim($userName)), 0, 2)));

$query = trim($_GET['q'] ?? '');

$favouriteIds = [];
try {
    $stmtFavs = $pdo->prepare("SELECT product_id FROM favourites WHERE user_id = ?");
    $stmtFavs->execute([$userId]);
    $favouriteIds = $stmtFavs->fetchAll(PDO::FETCH_COLUMN) ?: [];
} catch (Throwable $e) {
    $favouriteIds = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Search Products – Basira</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  .spinner { display:inline-block; width:18px; height:18px; border:2px solid var(--border); border-top-color:var(--accent); border-radius:50%; animation:spin 0.7s linear infinite; vertical-align:middle; margin-right:0.5rem; }
  @keyframes spin { to { transform:rotate(360deg); } }
  .ai-loading-bar { display:none; background:var(--card); border:1px solid var(--border); border-radius:10px; padding:1.5rem; text-align:center; margin-bottom:1rem; color:var(--fg2); }
  .ai-loading-bar.visible { display:block; }
  .ai-error-bar { display:none; background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.3); border-radius:8px; padding:0.75rem 1rem; color:#ef4444; font-size:0.875rem; margin-bottom:1rem; }
  .ai-error-bar.visible { display:block; }
  .search-bar { border:1px solid var(--border); border-radius:12px; padding:0.75rem 1rem; background:var(--card); transition:all 0.2s ease; }
  .search-bar:focus-within { border-color:var(--accent); box-shadow:0 0 0 3px rgba(225,29,72,0.08); }
  #results { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:1rem; margin-top:1rem; }
  .product-card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:1.25rem; cursor:pointer; position:relative; transition:border-color 0.15s; }
  .product-card:hover { border-color:var(--accent); }
  .product-card.saving { opacity:0.6; pointer-events:none; }
  .badge { display:inline-block; padding:0.2rem 0.55rem; border-radius:999px; font-size:0.7rem; font-weight:500; }
  .badge-green  { background:rgba(34,197,94,0.15);  color:#22c55e; }
  .badge-amber  { background:rgba(245,158,11,0.15); color:#f59e0b; }
  .badge-red    { background:rgba(239,68,68,0.15);  color:#ef4444; }
  .badge-rose   { background:rgba(244,63,94,0.15);  color:#f43f5e; }
  .badge-gray   { background:var(--border);          color:var(--fg3); }
  .score-val { font-size:1.25rem; font-weight:600; }
  .divider-v { width:1px; background:var(--border); }
  .fav-btn { position:absolute; top:0.75rem; right:0.75rem; padding:0.25rem; background:none; border:none; cursor:pointer; z-index:10; }
  .fav-btn:hover svg { transform:scale(1.2); }
  .fav-btn svg { transition:transform 0.15s; pointer-events:none; }
  @media (max-width:768px) { #search-row { flex-direction:column; align-items:stretch !important; } #search-row .btn { width:100%; } }
</style>
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-logo">
    <img src="<?= basePath('/images/basira-logo.png') ?>" alt="Basira">
  </div>
  <nav class="sidebar-nav">
    <div class="sidebar-section">user panel</div>
    <a href="dashboard.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
      Dashboard
    </a>
    <a href="search.php" class="nav-link active">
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
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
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
      <button class="btn btn-ghost" id="menuBtn" style="display:none;padding:0.3rem">
        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
      </button>
      <span class="topbar-title">Search Products</span>
    </div>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="themeToggle" title="Toggle theme">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
    </div>
  </header>

  <div class="page-content">

    <div class="card mb-4">
      <h2 style="font-size:1rem;font-weight:500;margin-bottom:1rem">Find &amp; Analyze Products</h2>
      <div id="searchStatusMsg" class="text-muted" style="font-size:0.9rem;margin-bottom:1rem;">
        Search Household, Food Product, Skin Care, Hair Care, Body Care, or Beverage items.
      </div>
      <div id="search-row" style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;width:100%;">
        <div class="search-bar" style="flex:1;min-width:260px;display:flex;align-items:center;">
          <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="margin-right:0.5rem;flex-shrink:0;color:var(--fg3)">
            <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>
          </svg>
          <input type="text" id="searchInput" placeholder="e.g. Pepsi, Dove Soap, Nutella..."
            autocomplete="off" value="<?= htmlspecialchars($query) ?>"
            style="border:none;outline:none;background:transparent;width:100%;font-size:0.95rem;color:var(--fg);">
        </div>
        <button class="btn btn-primary" onclick="doSearch()" style="height:48px;padding:0 1.5rem;white-space:nowrap;">Search</button>
      </div>
    </div>

    <div class="flex items-center gap-3 mb-4">
      <span class="text-muted fs-sm" id="resultCount"></span>
    </div>

    <div class="ai-loading-bar" id="loadingBar">
      <span class="spinner"></span>
      <span id="loadingMsg">Searching for product data…</span>
    </div>

    <div class="ai-error-bar" id="errorBar"></div>
    <div id="results"></div>

    <div id="emptyState" style="display:none">
      <div class="card" style="text-align:center;padding:3rem 1rem;color:var(--fg3)">
        <div style="font-size:2.5rem;margin-bottom:1rem">🔍</div>
        <div style="font-weight:500;margin-bottom:0.5rem">No products found</div>
        <div class="fs-sm">Try a different product name.</div>
      </div>
    </div>

  </div>
</div>

<script src="<?= basePath('/js/app.js') ?>"></script>
<script>
var allProducts  = [];
var favouriteIds = new Set(<?= json_encode(array_map('strval', $favouriteIds), JSON_UNESCAPED_UNICODE) ?>);

// ─── Log search to user_search_history ───────────────────────────────────────
function logSearch(queryText) {
  fetch('api/log_search.php', {
    method:  'POST',
    headers: { 'Content-Type': 'application/json' },
    body:    JSON.stringify({ query: queryText, search_mode: 'text' })
  }).catch(function() {}); // silent — never block UI
}

// ─── Search ───────────────────────────────────────────────────────────────────
function doSearch() {
  var q = document.getElementById('searchInput').value.trim();
  if (!q) { alert('Please enter a product name.'); return; }
  callAiSearch({ q: q, mode: 'text' });
}
document.getElementById('searchInput').addEventListener('keydown', function(e) {
  if (e.key === 'Enter') doSearch();
});

function callAiSearch(payload) {
  setLoading(true, 'Searching for "' + (payload.q || 'product') + '"…');
  clearError();
  document.getElementById('emptyState').style.display = 'none';
  document.getElementById('results').innerHTML = '';
  document.getElementById('resultCount').textContent = '';

  fetch('./ai_search.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
    body: JSON.stringify(payload)
  })
  .then(function(r) {
    if (r.status === 401) { window.location.href = 'login.php'; return null; }
    return r.text().then(function(text) {
      try { return JSON.parse(text); }
      catch(e) { throw new Error('Server error. Preview: ' + text.substring(0, 120)); }
    });
  })
  .then(function(data) {
    setLoading(false);
    if (!data) return;
    if (data.error) { showError('Error: ' + data.error); return; }
    if (data.ai_error) showError('⚠️ AI issue: ' + data.ai_error);
    allProducts = data.results || [];
    if (allProducts.length === 0) {
      document.getElementById('emptyState').style.display = 'block';
      document.getElementById('searchStatusMsg').textContent = 'No results for "' + esc2(payload.q) + '".';
    } else {
      document.getElementById('searchStatusMsg').textContent = 'Results for "' + esc2(data.query || payload.q) + '"';
      renderResults(allProducts);

      // ── Log search to user_search_history ─────────────────────────────
      logSearch(payload.q);
    }
  })
  .catch(function(err) {
    setLoading(false);
    showError('Error: ' + err.message);
  });
}

// ─── Render ───────────────────────────────────────────────────────────────────
function renderResults(products) {
  var container = document.getElementById('results');
  container.innerHTML = '';
  document.getElementById('resultCount').textContent =
    'Showing ' + products.length + ' result' + (products.length !== 1 ? 's' : '');
  if (products.length === 0) { document.getElementById('emptyState').style.display = 'block'; return; }
  document.getElementById('emptyState').style.display = 'none';
  products.forEach(function(p) { container.insertAdjacentHTML('beforeend', buildCard(p)); });
}

// ─── Card click ───────────────────────────────────────────────────────────────
function handleCardClick(event, cardEl) {
  if (event.target.closest('.fav-btn')) return;
  if (event.target.closest('.btn-outline')) return;
  openProduct(cardEl, JSON.parse(decodeURIComponent(cardEl.dataset.product)));
}

// ─── Save product to DB then navigate to analysis ─────────────────────────────
function openProduct(cardEl, productData) {
  if (cardEl.classList.contains('saving')) return;
  cardEl.classList.add('saving');

  fetch('api/save_product.php', {
    method:  'POST',
    headers: { 'Content-Type': 'application/json' },
    body:    JSON.stringify({ product: productData })
  })
  .then(function(r) { return r.json(); })
  .then(function(data) {
    var id = (data.success && data.product_id) ? data.product_id : productData.product_id;
    window.location.href = 'analysis.php?id=' + encodeURIComponent(id)
      + '&name='  + encodeURIComponent(productData.name  || '')
      + '&brand=' + encodeURIComponent(productData.brand || '');
  })
  .catch(function() {
    sessionStorage.setItem('product_' + productData.product_id, JSON.stringify(productData));
    window.location.href = 'analysis.php?id=' + encodeURIComponent(productData.product_id)
      + '&name='  + encodeURIComponent(productData.name  || '')
      + '&brand=' + encodeURIComponent(productData.brand || '');
  });
}

// ─── Build card ───────────────────────────────────────────────────────────────
function buildCard(p) {
  var pid         = String(p.product_id || makeClientId(p));
  var name        = esc(p.name  || 'Unknown Product');
  var brand       = esc(p.brand || '');
  var cat         = esc(p.category || '');
  var ptype       = esc(normalizeType(p.product_type || p.category || 'Household'));
  var status      = (p.health_status || 'caution').toLowerCase();
  var sustScore   = parseInt(p.sustainability_score) || 0;
  var healthScore = parseInt(p.health_score)         || 0;
  var isFav       = favouriteIds.has(pid);

  var statusBadge = {
    safe:    '<span class="badge badge-green">Safe</span>',
    unsafe:  '<span class="badge badge-red">Unsafe</span>',
    caution: '<span class="badge badge-amber">Caution</span>',
    allergen:'<span class="badge badge-rose">Allergen</span>',
  }[status] || '<span class="badge badge-amber">Caution</span>';

  function scoreColor(s) { return s >= 70 ? '#22c55e' : s >= 40 ? '#f59e0b' : '#ef4444'; }

  var tags = '';
  if (p.is_organic)             tags += '<span class="badge badge-green">Organic</span> ';
  if (p.is_vegan)               tags += '<span class="badge badge-green">Vegan</span> ';
  if (p.is_fair_trade)          tags += '<span class="badge badge-green">Fair Trade</span> ';
  if (p.is_gluten_free)         tags += '<span class="badge badge-green">Gluten-Free</span> ';
  if (p.contains_nuts)          tags += '<span class="badge badge-rose">Contains Nuts</span> ';
  if (p.contains_parabens)      tags += '<span class="badge badge-red">Parabens</span> ';
  if (p.contains_sls)           tags += '<span class="badge badge-red">SLS</span> ';
  if (p.contains_synthetic_dye) tags += '<span class="badge badge-amber">Synthetic Dye</span> ';

  var safeJson = encodeURIComponent(JSON.stringify(p));

  var favFill  = isFav ? 'currentColor' : 'none';
  var favColor = isFav ? 'color:var(--red)' : 'color:var(--fg3)';
  var favTitle = isFav ? 'Remove from favourites' : 'Add to favourites';

  return `
    <div class="product-card" data-product="${safeJson}" onclick="handleCardClick(event,this)">

      <button class="fav-btn" data-slug="${esc(pid)}" style="${favColor}" title="${favTitle}">
        <svg width="18" height="18" fill="${favFill}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/>
        </svg>
      </button>

      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:0.875rem;padding-right:1.75rem">
        <div>
          <div style="font-weight:500;color:var(--fg)">${name}</div>
          <div class="fs-xs text-muted">${brand}${brand && cat ? ' · ' : ''}${cat}</div>
          <div class="fs-xs text-muted" style="margin-top:0.15rem">Type: ${ptype}</div>
        </div>
        ${statusBadge}
      </div>

      <div style="display:flex;gap:1rem;margin-bottom:0.875rem">
        <div style="text-align:center">
          <div class="fs-xs text-muted mb-1">Sustainability</div>
          <div class="score-val" style="color:${scoreColor(sustScore)}">${sustScore || '—'}</div>
        </div>
        <div class="divider-v"></div>
        <div style="text-align:center">
          <div class="fs-xs text-muted mb-1">Health</div>
          <div class="score-val" style="color:${scoreColor(healthScore)}">${healthScore || '—'}</div>
        </div>
      </div>

      ${tags ? `<div style="display:flex;gap:0.375rem;flex-wrap:wrap;margin-bottom:0.875rem">${tags}</div>` : ''}
      ${p.key_ingredients ? `<div class="fs-xs text-muted mb-2" style="line-height:1.4"><strong style="color:var(--fg2)">Ingredients:</strong> ${esc(p.key_ingredients)}</div>` : ''}

      <div style="display:flex;gap:0.5rem">
        <button class="btn btn-outline" style="flex:1;justify-content:center;font-size:0.8rem"
          onclick="event.stopPropagation();openProduct(this.closest('.product-card'), JSON.parse(decodeURIComponent(this.closest('.product-card').dataset.product)))">
          Analyze
        </button>
      </div>
    </div>`;
}

// ─── Toggle Favourite ─────────────────────────────────────────────────────────
document.getElementById('results').addEventListener('click', function(e) {
  var btn = e.target.closest('.fav-btn');
  if (!btn) return;
  e.stopPropagation();
  e.preventDefault();

  var card = btn.closest('.product-card');
  if (!card) return;
  var productData = JSON.parse(decodeURIComponent(card.dataset.product));
  var svg = btn.querySelector('svg');

  if (btn.disabled) return;
  btn.disabled = true;
  btn.style.opacity = '0.5';

  fetch('api/save_product.php', {
    method:  'POST',
    headers: { 'Content-Type': 'application/json' },
    body:    JSON.stringify({ product: productData })
  })
  .then(function(r) { return r.json(); })
  .then(function(saved) {
    var realId = (saved.success && saved.product_id) ? saved.product_id : productData.product_id;

    return fetch('api/toggle_favourite.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify({ product_id: realId })
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      btn.disabled = false;
      btn.style.opacity = '1';

      if (data.status === 'added') {
        svg.setAttribute('fill', 'currentColor');
        btn.style.color = 'var(--red)';
        btn.title = 'Remove from favourites';
        favouriteIds.add(String(realId));
      } else if (data.status === 'removed') {
        svg.setAttribute('fill', 'none');
        btn.style.color = 'var(--fg3)';
        btn.title = 'Add to favourites';
        favouriteIds.delete(String(realId));
      } else {
        alert('Could not update favourite: ' + (data.error || 'Unknown error'));
      }
    });
  })
  .catch(function(err) {
    btn.disabled = false;
    btn.style.opacity = '1';
    alert('Could not update favourite: ' + err.message);
  });
});

// ─── Helpers ──────────────────────────────────────────────────────────────────
function normalizeType(t) {
  var map = {
    'household':'Household','food & beverage':'Food Product','food product':'Food Product',
    'food':'Food Product','skincare':'Skin Care','skin care':'Skin Care',
    'haircare':'Hair Care','hair care':'Hair Care','bodycare':'Body Care',
    'body care':'Body Care','beverage':'Beverage'
  };
  return map[String(t||'').toLowerCase().trim()] || 'Household';
}
function makeClientId(p) {
  var s = String((p.name||'')+'|'+(p.brand||'')+'|'+(p.category||'')), h=0;
  for(var i=0;i<s.length;i++){h=((h<<5)-h)+s.charCodeAt(i);h|=0;}
  return 'client_'+Math.abs(h);
}
function esc(s)  { var d=document.createElement('div'); d.textContent=String(s); return d.innerHTML; }
function esc2(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function setLoading(on, msg) {
  var bar = document.getElementById('loadingBar');
  if (on) { document.getElementById('loadingMsg').textContent = msg||'Loading…'; bar.classList.add('visible'); }
  else { bar.classList.remove('visible'); }
}
function showError(msg) { var b=document.getElementById('errorBar'); b.textContent=msg; b.classList.add('visible'); }
function clearError()   { document.getElementById('errorBar').classList.remove('visible'); }

// ─── Auto-search from URL ─────────────────────────────────────────────────────
(function() {
  var q = new URLSearchParams(window.location.search).get('q');
  if (q) { document.getElementById('searchInput').value = q; callAiSearch({ q: q, mode: 'text' }); }
})();
</script>
</body>
</html>