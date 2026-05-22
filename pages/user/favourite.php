<?php
session_start();
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$pdo    = getDb();

$stmtUser = $pdo->prepare("SELECT id, name FROM users WHERE id = ?");
$stmtUser->execute([$userId]);
$user = $stmtUser->fetch();

if (!$user) { session_destroy(); header('Location: login.php'); exit; }

$userName = trim($user['name'] ?? 'User');
$initials = '';
foreach (explode(' ', $userName) as $w) {
    $initials .= strtoupper(substr($w, 0, 1));
    if (strlen($initials) >= 2) break;
}

// Fetch favourites from the correct table
$favourites = [];
try {
    $stmt = $pdo->prepare("
        SELECT
            f.product_id,
            f.created_at,
            p.name              AS product_name,
            p.brand,
            p.category,
            p.sustainability_score,
            p.health_status
        FROM   favourites f
        LEFT   JOIN products p ON CAST(p.product_id AS CHAR) = CAST(f.product_id AS CHAR)
        WHERE  f.user_id = ?
        ORDER  BY f.created_at DESC
    ");
    $stmt->execute([$userId]);
    $favourites = $stmt->fetchAll();
} catch (Throwable $e) {
    $favourites = [];
}

function favScoreClass($score): string {
    if ($score === null || $score === '') return 'badge-gray';
    $s = (int) $score;
    if ($s >= 70) return 'badge-green';
    if ($s >= 40) return 'badge-amber';
    return 'badge-red';
}
function favHealthClass(?string $status): string {
    return match (strtolower($status ?? '')) {
        'safe'              => 'badge-green',
        'caution'           => 'badge-amber',
        'harmful', 'unsafe' => 'badge-red',
        default             => 'badge-gray',
    };
}
function favTimeAgo($ts): string {
    if (!$ts) return '';
    $diff = time() - strtotime($ts);
    if ($diff < 60)     return $diff . 's ago';
    if ($diff < 3600)   return floor($diff / 60) . 'm ago';
    if ($diff < 86400)  return floor($diff / 3600) . 'h ago';
    if ($diff < 172800) return 'Yesterday';
    return date('M j, Y', strtotime($ts));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Favourites – Basira</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  .fav-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:1rem; }
  @media (max-width:768px) { .fav-grid { grid-template-columns:1fr; } }

  .fav-card {
    display:flex; flex-direction:column; gap:0.6rem;
    padding:1.1rem 1.25rem; cursor:pointer;
    transition:border-color 0.15s, transform 0.15s;
  }
  .fav-card:hover { border-color:var(--accent); transform:translateY(-1px); }
  .fav-card .fav-head { display:flex; justify-content:space-between; align-items:flex-start; gap:0.75rem; }
  .fav-card h3 { font-size:1rem; font-weight:600; color:var(--fg); margin:0; line-height:1.3; }
  .fav-card .meta { font-size:0.78rem; color:var(--fg3); margin-top:0.15rem; }
  .fav-card .badges { display:flex; flex-wrap:wrap; gap:0.4rem; }
  .fav-card .footer { display:flex; justify-content:space-between; align-items:center; padding-top:0.5rem; border-top:1px solid var(--border); margin-top:auto; }
  .fav-card .added-at { font-size:0.72rem; color:var(--fg3); }

  .fav-remove {
    background:transparent; border:1px solid var(--border);
    color:var(--fg3); padding:0.3rem 0.75rem; font-size:0.78rem;
    border-radius:8px; cursor:pointer; transition:all 0.15s;
    font-family:inherit;
  }
  .fav-remove:hover { background:rgba(239,68,68,0.1); border-color:#ef4444; color:#ef4444; }

  .fav-empty { text-align:center; padding:3rem 1rem; color:var(--fg3); }
  .fav-empty .heart-big { font-size:2.5rem; opacity:0.4; margin-bottom:0.5rem; }
  .fav-empty h3 { color:var(--fg); font-weight:500; margin-bottom:0.4rem; }
  .fav-removing { opacity:0.4; pointer-events:none; transition:opacity 0.2s; }

  .badge { display:inline-block; padding:0.2rem 0.55rem; border-radius:999px; font-size:0.7rem; font-weight:500; }
  .badge-green { background:rgba(34,197,94,0.15);  color:#22c55e; }
  .badge-amber { background:rgba(245,158,11,0.15); color:#f59e0b; }
  .badge-red   { background:rgba(239,68,68,0.15);  color:#ef4444; }
  .badge-gray  { background:var(--border);          color:var(--fg3); }

  /* ── Custom confirm modal ── */
  .modal-overlay {
    display:none; position:fixed; inset:0; z-index:9999;
    background:rgba(0,0,0,0.5);
    align-items:center; justify-content:center;
    backdrop-filter:blur(2px);
  }
  .modal-overlay.active { display:flex; }
  .modal-box {
    background:var(--card); border:1px solid var(--border);
    border-radius:16px; padding:2rem 1.75rem 1.5rem;
    width:100%; max-width:380px; margin:1rem;
    text-align:center;
    animation:modalIn 0.18s ease;
  }
  @keyframes modalIn {
    from { opacity:0; transform:scale(0.94) translateY(8px); }
    to   { opacity:1; transform:scale(1) translateY(0); }
  }
  .modal-icon {
    width:56px; height:56px; border-radius:50%;
    background:rgba(239,68,68,0.1);
    display:flex; align-items:center; justify-content:center;
    margin:0 auto 1.1rem;
  }
  .modal-box h3 { margin:0 0 0.5rem; font-size:1.05rem; font-weight:600; color:var(--fg); }
  .modal-box p  { margin:0 0 1.5rem; font-size:0.875rem; color:var(--fg3); line-height:1.5; }
  .modal-actions { display:flex; gap:0.6rem; }
  .modal-actions .btn { flex:1; justify-content:center; }

  /* ── Toast notification ── */
  .toast {
    position:fixed; bottom:1.5rem; left:50%; transform:translateX(-50%) translateY(80px);
    background:var(--card); border:1px solid var(--border);
    border-radius:10px; padding:0.75rem 1.25rem;
    display:flex; align-items:center; gap:0.6rem;
    font-size:0.875rem; color:var(--fg);
    box-shadow:0 8px 32px rgba(0,0,0,0.15);
    z-index:10000; transition:transform 0.3s ease, opacity 0.3s ease;
    opacity:0; pointer-events:none; white-space:nowrap;
  }
  .toast.show { transform:translateX(-50%) translateY(0); opacity:1; }
  .toast-dot { width:8px; height:8px; border-radius:50%; background:#22c55e; flex-shrink:0; }
  .toast-dot.red { background:#ef4444; }

  /* ── Logout modal ── */
  #logoutOverlay {
    display:none; position:fixed; inset:0; z-index:9999;
    background:rgba(0,0,0,0.5);
    align-items:center; justify-content:center;
  }
  #logoutOverlay.active { display:flex; }
  .logout-modal {
    background:var(--card); border:1px solid var(--border);
    border-radius:16px; padding:2rem 1.75rem 1.75rem;
    width:100%; max-width:360px; margin:1rem; text-align:center;
    animation:modalIn 0.18s ease;
  }
  .logout-modal-icon {
    width:52px; height:52px; border-radius:50%;
    background:var(--border);
    display:flex; align-items:center; justify-content:center;
    margin:0 auto 1.1rem;
  }
  .logout-modal h3 { margin:0 0 0.45rem; font-size:1.05rem; font-weight:600; color:var(--fg); }
  .logout-modal p  { margin:0 0 1.5rem; font-size:0.85rem; color:var(--fg3); line-height:1.5; }
  .logout-modal-actions { display:flex; gap:0.6rem; }
  .logout-modal-actions .btn { flex:1; justify-content:center; }
</style>
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-logo"><img src="<?= basePath('/images/basira-logo.png') ?>" alt="Basira"></div>
  <nav class="sidebar-nav">
    <div class="sidebar-section">user panel</div>
    <a href="dashboard.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
    <a href="search.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>Search Products</a>
    <a href="analysis.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M9 19v-6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2zm0 0V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v10m-6 0a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2m0 0V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v14a2 2 0 0 0-2 2h-2a2 2 0 0 1-2-2z"/></svg>Product Analysis</a>
    <a href="ai-assistant.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 10c0-2.209 1.791-4 4-4s4 1.791 4 4v4a4 4 0 0 1-8 0v-4z"/><path d="M12 18v3"/><path d="M9 21h6"/></svg>AI Assistant</a>
    <a href="feedback.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>Feedback</a>
    <a href="favourite.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/></svg>Favourites</a>
    <a href="help.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>Help</a>
    <div class="sidebar-section" style="margin-top:0.5rem">Account</div>
    <a href="userprofile.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>Profile</a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <button class="avatar" id="avatarLogoutBtn" title="Sign out"
              style="background:none;border:none;cursor:pointer;padding:0;font:inherit;color:inherit;">
        <?= htmlspecialchars($initials) ?>
      </button>
      <div>
        <div style="font-size:0.8rem;color:var(--fg);font-weight:500"><?= htmlspecialchars($userName) ?></div>
        <div style="font-size:0.72rem;color:var(--fg3)">Consumer</div>
      </div>
    </div>
  </div>
</aside>

<div class="main">
  <header class="topbar">
    <span class="topbar-title">My Favourites</span>
    <div class="topbar-actions">
      <a href="search.php" class="btn btn-primary" style="font-size:0.85rem;padding:0.45rem 0.9rem">+ Find more products</a>
      <button class="btn btn-ghost" id="logoutBtn" title="Sign out" style="display:inline-flex;align-items:center;gap:0.4rem;">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
          <polyline points="16 17 21 12 16 7"/>
          <line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
        Sign out
      </button>
      <button class="btn btn-ghost" id="themeToggle" title="Toggle theme">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
    </div>
  </header>

  <div class="page-content">
    <p style="color:var(--fg3);margin-bottom:1.25rem">
      Products you've saved. <strong style="color:var(--fg)"><?= count($favourites) ?></strong> item<?= count($favourites) === 1 ? '' : 's' ?>.
    </p>

    <?php if (empty($favourites)): ?>
      <div class="card fav-empty">
        <div class="heart-big">❤</div>
        <h3>No favourites yet</h3>
        <p>Tap the heart icon on any product in <a href="search.php" style="color:var(--accent);font-weight:500">Search Products</a> to save it here.</p>
      </div>
    <?php else: ?>
      <div class="fav-grid" id="favGrid">
        <?php foreach ($favourites as $item):
          $displayName = !empty($item['product_name'])
            ? $item['product_name']
            : ucwords(str_replace(['-','_'], ' ', preg_replace('/^client_\d+$/', 'Unknown product', (string)$item['product_id'])));
          $pid = (string)$item['product_id'];
        ?>
          <div class="card fav-card"
               data-product-id="<?= htmlspecialchars($pid) ?>"
               data-name="<?= htmlspecialchars($displayName) ?>"
               data-brand="<?= htmlspecialchars($item['brand'] ?? '') ?>"
               onclick="goToAnalysis(event, this)">
            <div class="fav-head">
              <div style="min-width:0">
                <h3><?= htmlspecialchars($displayName) ?></h3>
                <div class="meta">
                  <?= htmlspecialchars($item['brand'] ?? '—') ?>
                  <?= !empty($item['category']) ? ' · ' . htmlspecialchars($item['category']) : '' ?>
                </div>
              </div>
              <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24" style="color:var(--red,#ef4444);flex-shrink:0;margin-top:2px">
                <path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/>
              </svg>
            </div>
            <div class="badges">
              <?php if ($item['sustainability_score'] !== null): ?>
                <span class="badge <?= favScoreClass($item['sustainability_score']) ?>">🌱 <?= (int)$item['sustainability_score'] ?></span>
              <?php endif; ?>
              <?php if (!empty($item['health_status'])): ?>
                <span class="badge <?= favHealthClass($item['health_status']) ?>"><?= htmlspecialchars(ucfirst($item['health_status'])) ?></span>
              <?php endif; ?>
            </div>
            <div class="footer">
              <span class="added-at">Added <?= htmlspecialchars(favTimeAgo($item['created_at'])) ?></span>
              <button type="button" class="fav-remove" data-product-id="<?= htmlspecialchars($pid) ?>">
                Remove
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- ── Custom Remove Confirm Modal ────────────────────────────────────── -->
<div class="modal-overlay" id="removeModal">
  <div class="modal-box">
    <div class="modal-icon">
      <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="#ef4444" stroke-width="2">
        <path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/>
      </svg>
    </div>
    <h3>Remove from Favourites?</h3>
    <p>This product will be removed from your saved list. You can always add it back later.</p>
    <div class="modal-actions">
      <button class="btn btn-ghost" id="removeCancel">Cancel</button>
      <button class="btn btn-primary" id="removeConfirm" style="background:#ef4444;border-color:#ef4444;">Remove</button>
    </div>
  </div>
</div>

<!-- ── Logout Modal ────────────────────────────────────────────────────── -->
<div id="logoutOverlay" role="dialog" aria-modal="true">
  <div class="logout-modal">
    <div class="logout-modal-icon">
      <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
        <polyline points="16 17 21 12 16 7"/>
        <line x1="21" y1="12" x2="9" y2="12"/>
      </svg>
    </div>
    <h3>Sign out of Basira?</h3>
    <p>You'll need to sign in again to access your account.</p>
    <div class="logout-modal-actions">
      <button id="logoutCancel" class="btn btn-ghost">Cancel</button>
      <a href="logout.php" class="btn btn-primary" style="text-align:center;text-decoration:none;">Sign out</a>
    </div>
  </div>
</div>

<!-- ── Toast ──────────────────────────────────────────────────────────── -->
<div class="toast" id="toast">
  <span class="toast-dot" id="toastDot"></span>
  <span id="toastMsg">Done!</span>
</div>

<script src="<?= basePath('/js/app.js') ?>"></script>
<script>
  // ── Theme ──────────────────────────────────────────────────────────────
  document.getElementById('themeToggle')?.addEventListener('click', function () {
    var isLight = document.documentElement.classList.toggle('light');
    localStorage.setItem('basira-theme', isLight ? 'light' : 'dark');
  });

  // ── Toast helper ───────────────────────────────────────────────────────
  function showToast(msg, success) {
    var t   = document.getElementById('toast');
    var dot = document.getElementById('toastDot');
    document.getElementById('toastMsg').textContent = msg;
    dot.className = 'toast-dot' + (success === false ? ' red' : '');
    t.classList.add('show');
    setTimeout(function () { t.classList.remove('show'); }, 3000);
  }

  // ── Click card → go to analysis ────────────────────────────────────────
  function goToAnalysis(e, card) {
    if (e.target.closest('.fav-remove')) return; // remove button — skip
    var pid   = card.dataset.productId;
    var name  = card.dataset.name  || '';
    var brand = card.dataset.brand || '';
    window.location.href = 'analysis.php?id=' + encodeURIComponent(pid)
      + '&name='  + encodeURIComponent(name)
      + '&brand=' + encodeURIComponent(brand);
  }

  // ── Remove favourite ───────────────────────────────────────────────────
  var pendingCard      = null;
  var pendingProductId = null;
  var removeModal      = document.getElementById('removeModal');

  document.querySelectorAll('.fav-remove').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation(); // don't trigger card click
      pendingCard      = btn.closest('.fav-card');
      pendingProductId = btn.dataset.productId;
      removeModal.classList.add('active');
      document.getElementById('removeConfirm').focus();
    });
  });

  document.getElementById('removeCancel').addEventListener('click', function () {
    removeModal.classList.remove('active');
    pendingCard = null; pendingProductId = null;
  });
  removeModal.addEventListener('click', function (e) {
    if (e.target === removeModal) {
      removeModal.classList.remove('active');
      pendingCard = null; pendingProductId = null;
    }
  });

  document.getElementById('removeConfirm').addEventListener('click', function () {
    if (!pendingCard || !pendingProductId) return;
    removeModal.classList.remove('active');

    var card = pendingCard;
    var pid  = pendingProductId;
    pendingCard = null; pendingProductId = null;

    card.classList.add('fav-removing');

    fetch('api/toggle_favourite.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify({ product_id: pid }),
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.status === 'removed') {
        card.style.transition = 'opacity 0.25s, transform 0.25s';
        card.style.opacity    = '0';
        card.style.transform  = 'scale(0.96)';
        showToast('Removed from favourites', true);
        setTimeout(function () {
          card.remove();
          if (!document.querySelector('.fav-card')) location.reload();
        }, 250);
      } else {
        card.classList.remove('fav-removing');
        showToast('Could not remove: ' + (data.error || 'Unknown error'), false);
      }
    })
    .catch(function (err) {
      card.classList.remove('fav-removing');
      showToast('Error: ' + err.message, false);
    });
  });

  // ── Logout modal ───────────────────────────────────────────────────────
  var logoutOverlay = document.getElementById('logoutOverlay');
  function showLogout(e) { if(e) e.preventDefault(); logoutOverlay.classList.add('active'); }
  function hideLogout()  { logoutOverlay.classList.remove('active'); }
  document.getElementById('logoutBtn')?.addEventListener('click', showLogout);
  document.getElementById('avatarLogoutBtn')?.addEventListener('click', showLogout);
  document.getElementById('logoutCancel')?.addEventListener('click', hideLogout);
  logoutOverlay?.addEventListener('click', function(e){ if(e.target===logoutOverlay) hideLogout(); });
  document.addEventListener('keydown', function(e){
    if (e.key==='Escape') { hideLogout(); removeModal.classList.remove('active'); }
  });
</script>
</body>
</html>