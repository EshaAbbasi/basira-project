<?php

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
if (empty($_SESSION['user_id'])) {
    header('Location: /pages/user/login.php');
    exit;
}

error_reporting(E_ALL);
ini_set('display_errors', 1);


$pdo = getDb();


$userId = (int) $_SESSION['user_id'];

// ─── USER PROFILE ─────────────────────────────────────────────────────────────
$stmtUser = $pdo->prepare("
    SELECT id, name, email,
           sustainability_interest_level AS sustainability_interest
    FROM   users
    WHERE  id = ?
");
$stmtUser->execute([$userId]);
$user = $stmtUser->fetch();

if (!$user) {
    session_destroy();
    header('Location: /login.php');
    exit;
}

$userName               = trim($user['name'] ?? 'User');
$firstName              = explode(' ', $userName)[0];
$sustainabilityInterest = (int)($user['sustainability_interest'] ?? 0);

$hour     = (int) date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

// ─── STAT 1: Total unique products viewed (from user_product_analysis) ────────
$stmtTotal = $pdo->prepare("
    SELECT COUNT(DISTINCT product_id)
    FROM   user_product_analysis
    WHERE  user_id = ?
");
$stmtTotal->execute([$userId]);
$totalSearches = (int) $stmtTotal->fetchColumn();

// Products viewed this week
$stmtWeek = $pdo->prepare("
    SELECT COUNT(DISTINCT product_id)
    FROM   user_product_analysis
    WHERE  user_id = ?
      AND  viewed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
");
$stmtWeek->execute([$userId]);
$searchesThisWeek = (int) $stmtWeek->fetchColumn();

// ─── STAT 2: Average sustainability score ─────────────────────────────────────
$stmtAvg = $pdo->prepare("
    SELECT ROUND(AVG(computed_score)) AS avg_score
    FROM (
        SELECT
            CASE
                WHEN ss.product_id IS NOT NULL THEN
                    ROUND(
                        (COALESCE(ss.carbon_footprint, 50) * 0.30) +
                        (COALESCE(ss.recyclable,        50) * 0.30) +
                        (COALESCE(ss.ethical_sourcing,  50) * 0.20) +
                        (COALESCE(ss.packaging,         50) * 0.20)
                    )
                WHEN upa.sustainability_score IS NOT NULL AND upa.sustainability_score > 0 THEN
                    upa.sustainability_score
                WHEN p.sustainability_score IS NOT NULL THEN
                    p.sustainability_score
                ELSE
                    p.internet_sustainability_score
            END AS computed_score
        FROM (
            SELECT DISTINCT product_id FROM user_product_analysis WHERE user_id = ?
        ) AS up
        JOIN user_product_analysis upa ON upa.product_id = up.product_id AND upa.user_id = ?
        JOIN products p ON p.product_id = up.product_id
        LEFT JOIN sustainability_scores ss ON ss.product_id = up.product_id
    ) AS scores
    WHERE computed_score IS NOT NULL AND computed_score > 0
");
$stmtAvg->execute([$userId, $userId]);
$avgSustainability = (int)($stmtAvg->fetchColumn() ?? 0);

// ─── STAT 3: Health flags ──────────────────────────────────────────────────────
$stmtFlags = $pdo->prepare("
    SELECT COUNT(DISTINCT upa.product_id)
    FROM   user_product_analysis upa
    JOIN   products p ON p.product_id = upa.product_id
    WHERE  upa.user_id = ?
      AND  p.health_status IN ('caution', 'unsafe', 'allergen')
");
$stmtFlags->execute([$userId]);
$healthFlags = (int) $stmtFlags->fetchColumn();

$stmtFlagsAlt = $pdo->prepare("
    SELECT COUNT(DISTINCT product_id)
    FROM   user_product_analysis
    WHERE  user_id = ?
      AND  health_score > 0
");
$stmtFlagsAlt->execute([$userId]);
$healthFlagsAlt = (int) $stmtFlagsAlt->fetchColumn();

$healthFlags = max($healthFlags, $healthFlagsAlt);

// ─── STAT 4: Pending approvals ────────────────────────────────────────────────
$stmtApprovals = $pdo->prepare("
    SELECT COUNT(DISTINCT p.product_id)
    FROM   user_product_analysis upa
    JOIN   products p ON p.product_id = upa.product_id
    WHERE  upa.user_id = ?
      AND  p.status = 'pending'
");
$stmtApprovals->execute([$userId]);
$pendingApprovals = (int) $stmtApprovals->fetchColumn();

// ─── ACTIVITY CHART: searches per day last 7 days ─────────────────────────────
// Check user_search_history columns first (column may be query_text or query)
$histColsStmt = $pdo->query("SHOW COLUMNS FROM user_search_history");
$histCols = [];
foreach ($histColsStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $histCols[$c['Field']] = true;
}

// Build activity query based on actual columns
$stmtActivity = $pdo->prepare("
    SELECT DATE(created_at) AS search_date, COUNT(*) AS cnt
    FROM   user_search_history
    WHERE  user_id = ?
      AND  created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP  BY DATE(created_at)
    ORDER  BY search_date ASC
");
$stmtActivity->execute([$userId]);
$activityRows = $stmtActivity->fetchAll();

$activityData   = [];
$activityLabels = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $activityLabels[] = date('D', strtotime($d));
    $activityData[$d] = 0;
}
foreach ($activityRows as $row) {
    if (isset($activityData[$row['search_date']])) {
        $activityData[$row['search_date']] = (int)$row['cnt'];
    }
}
$activityValues     = array_values($activityData);
$totalActivityCount = array_sum($activityValues);

// ─── HELPERS ──────────────────────────────────────────────────────────────────
function sustainabilityIcon(int $score): string {
    if ($score >= 70) return '🌱';
    if ($score >= 40) return '⚠️';
    return $score > 0 ? '❌' : '—';
}
function sustainabilityLabel(int $score): string {
    if ($score >= 70) return 'Eco-friendly';
    if ($score >= 40) return 'Mixed impact';
    return $score > 0 ? 'Poor sustainability' : 'No data';
}
function sustainabilityClass(int $score): string {
    if ($score >= 70) return 'text-green';
    if ($score >= 40) return 'text-amber';
    return 'text-red';
}
function sustainabilityCssVar(int $score): string {
    if ($score >= 70) return 'var(--green)';
    if ($score >= 40) return 'var(--amber)';
    return 'var(--red)';
}
function safetyBadge(string $status): string {
    return match(strtolower($status)) {
        'safe'     => '<span class="badge badge-green">Safe</span>',
        'unsafe'   => '<span class="badge badge-red">Unsafe</span>',
        'caution'  => '<span class="badge badge-amber">Caution</span>',
        'allergen' => '<span class="badge badge-rose">Allergen</span>',
        default    => '<span class="badge badge-amber">Caution</span>',
    };
}
function approvalBadge(string $status): string {
    return match(strtolower($status)) {
        'approved' => '<span class="badge badge-green">Approved</span>',
        'rejected' => '<span class="badge badge-red">Rejected</span>',
        default    => '<span class="badge badge-amber">Pending</span>',
    };
}
function scoreColor(int $score): string {
    if ($score >= 70) return 'var(--green)';
    if ($score >= 40) return 'var(--amber)';
    return $score > 0 ? 'var(--red)' : 'var(--fg3)';
}
function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)    return 'Just now';
    if ($diff < 3600)  return (int)($diff / 60) . 'm ago';
    if ($diff < 86400) return (int)($diff / 3600) . 'h ago';
    return (int)($diff / 86400) . 'd ago';
}

// ─── ACTIVITY FEED: last 8 products ───────────────────────────────────────────
$stmtFeed = $pdo->prepare("
    SELECT
        p.product_id,
        p.name                                                AS product_name,
        COALESCE(p.brand, p.internet_brand, 'Unknown')        AS brand,
        COALESCE(p.health_status, 'caution')                  AS safety_status,
        p.status                                              AS approval_status,
        COALESCE(p.category, p.internet_categories, 'General') AS category,
        CASE
            WHEN ss.product_id IS NOT NULL THEN
                ROUND(
                    (COALESCE(ss.carbon_footprint, 50) * 0.30) +
                    (COALESCE(ss.recyclable,        50) * 0.30) +
                    (COALESCE(ss.ethical_sourcing,  50) * 0.20) +
                    (COALESCE(ss.packaging,         50) * 0.20)
                )
            WHEN upa.sustainability_score > 0 THEN upa.sustainability_score
            WHEN p.sustainability_score IS NOT NULL THEN p.sustainability_score
            ELSE COALESCE(p.internet_sustainability_score, 0)
        END                                                   AS sustainability_score,
        upa.health_score,
        upa.profile_warning,
        upa.viewed_at                                         AS searched_at
    FROM (
        SELECT product_id, sustainability_score, health_score, profile_warning,
               MAX(viewed_at) AS viewed_at
        FROM   user_product_analysis
        WHERE  user_id = ?
        GROUP  BY product_id, sustainability_score, health_score, profile_warning
    ) AS upa
    JOIN   products p  ON p.product_id = upa.product_id
    LEFT JOIN sustainability_scores ss ON ss.product_id = p.product_id
    ORDER  BY upa.viewed_at DESC
    LIMIT  8
");
$stmtFeed->execute([$userId]);
$feedItems = $stmtFeed->fetchAll();

$initials = implode('', array_map(
    fn($w) => strtoupper($w[0]),
    array_slice(explode(' ', $userName), 0, 2)
));

$registrationScript = '';
if (isset($_SESSION['registration_status']) && $_SESSION['registration_status'] === 'success') {
    $msg = addslashes($_SESSION['registration_message'] ?? 'Registration successful!');
    $registrationScript = <<<HTML
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    Swal.fire({
        icon: "success",
        title: "Success!",
        text: "$msg",
        confirmButtonText: "OKAY",
        confirmButtonColor: "#3085d6"
    });
});
</script>
HTML;
    unset($_SESSION['registration_status'], $_SESSION['registration_message']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard – Basira</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<?= $registrationScript ?>
</head>
<body>

<!-- ── SIDEBAR ─────────────────────────────────────────────────────────────── -->
<aside class="sidebar">
  <div class="sidebar-logo">
    <img src="<?= basePath('/images/basira-logo.png') ?>" alt="Basira">
  </div>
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

<!-- ── MAIN ────────────────────────────────────────────────────────────────── -->
<div class="main">
  <header class="topbar">
    <div class="flex items-center gap-3">
      <button class="btn btn-ghost" id="menuBtn" style="display:none;padding:0.3rem">
        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
      </button>
      <span class="topbar-title">Dashboard</span>
    </div>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="themeToggle" title="Toggle theme">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
      <a href="search.php" class="btn btn-primary">
        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
        Search Product
      </a>
    </div>
  </header>

  <div class="page-content">

    <!-- Welcome -->
    <div class="mb-6">
      <h1 style="font-size:1.375rem;font-weight:600;margin-bottom:0.25rem">
        <?= htmlspecialchars($greeting) ?>, <?= htmlspecialchars($firstName) ?> 👋
      </h1>
      <p class="text-muted">Here's a summary of your product searches and health insights.</p>
    </div>

    <!-- ── STAT CARDS ──────────────────────────────────────────────────────── -->
    <div class="stat-grid">

      <!-- 1. Product Searches -->
      <div class="stat-card">
        <div class="stat-label">Product Searches</div>
        <div class="stat-value text-green"><?= $totalSearches ?: '0' ?></div>
        <div class="stat-sub">+<?= $searchesThisWeek ?> this week</div>
      </div>

      <!-- 2. Avg. Sustainability -->
      <div class="stat-card">
        <div class="stat-label">Avg. Sustainability</div>
        <?php if ($avgSustainability > 0):
          $sIcon  = sustainabilityIcon($avgSustainability);
          $sLabel = sustainabilityLabel($avgSustainability);
          $sClass = sustainabilityClass($avgSustainability);
        ?>
          <div style="display:flex;align-items:center;gap:0.4rem;margin:0.2rem 0 0.15rem">
            <span style="font-size:1.4rem;line-height:1"><?= $sIcon ?></span>
            <span class="stat-value <?= $sClass ?>" style="margin:0"><?= $avgSustainability ?></span>
          </div>
          <div class="stat-sub" style="margin-bottom:0.4rem"><?= $sLabel ?> · out of 100</div>
          <div style="height:5px;background:var(--border);border-radius:99px;overflow:hidden">
            <div style="height:100%;width:<?= $avgSustainability ?>%;background:var(--green);border-radius:99px;transition:width 0.6s ease"></div>
          </div>
          <div style="display:flex;justify-content:space-between;font-size:0.62rem;color:var(--fg3);margin-top:0.2rem">
            <span>❌ Low</span><span>⚠️ Mid</span><span>🌱 High</span>
          </div>
        <?php else: ?>
          <div class="stat-value" style="font-size:1.4rem;color:var(--fg3)">—</div>
          <div class="stat-sub">Search products to see score</div>
        <?php endif; ?>
      </div>

      <!-- 3. Health Flags -->
      <div class="stat-card">
        <div class="stat-label">Health Flags</div>
        <div class="stat-value text-amber"><?= $healthFlags ?></div>
        <div class="stat-sub">allergen / caution alerts</div>
      </div>

      <!-- 4. Approvals -->
      <div class="stat-card">
        <div class="stat-label">Approvals</div>
        <div class="stat-value text-amber"><?= $pendingApprovals ?></div>
        <div class="stat-sub">awaiting approval</div>
      </div>

    </div>

    <!-- ── ROW 2: Search Activity Chart (full width) ───────────────────────── -->
    <div class="card" style="margin-top:1.25rem">
      <div class="card-header">
        <span class="card-title">Search Activity</span>
        <span style="font-size:0.72rem;color:var(--fg3)">Last 7 days</span>
      </div>
      <?php if ($totalActivityCount === 0): ?>
        <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;padding:2.5rem 0;gap:0.75rem">
          <svg width="36" height="36" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" style="color:var(--fg3)"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
          <p class="text-muted" style="font-size:0.82rem">No searches yet this week.</p>
          <a href="search.php" class="btn btn-primary" style="font-size:0.8rem">Search your first product</a>
        </div>
      <?php else: ?>
        <div style="padding-top:0.75rem">
          <div style="position:relative;width:100%;height:160px">
            <canvas id="activityChart" style="display:block"></canvas>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- ── ROW 3: Search History + Sustainability Guide ────────────────────── -->
    <div class="grid-2" style="gap:1.25rem;margin-top:1.25rem">

      <!-- Search History Feed -->
      <div class="card">
        <div class="card-header">
          <span class="card-title">Search History</span>
          <a href="search.php" class="btn btn-ghost fs-xs">Search more →</a>
        </div>

        <?php if (empty($feedItems)): ?>
          <div style="display:flex;flex-direction:column;align-items:center;padding:2.5rem 0;gap:0.75rem">
            <svg width="40" height="40" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2" style="color:var(--fg3)"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            <p class="text-muted" style="font-size:0.82rem;text-align:center">
              You haven't searched any products yet.<br>
              Start searching to see your history here.
            </p>
            <a href="search.php" class="btn btn-primary" style="font-size:0.8rem">Search Products</a>
          </div>
        <?php else: ?>
          <div style="display:flex;flex-direction:column">
            <?php foreach ($feedItems as $item):
              $score      = (int)$item['sustainability_score'];
              $status     = strtolower($item['safety_status'] ?? 'caution');
              $approvalSt = strtolower($item['approval_status'] ?? 'pending');
              $dotColor   = match($status) {
                  'safe'     => 'var(--green)',
                  'unsafe'   => 'var(--red)',
                  'allergen' => '#fb7185',
                  default    => 'var(--amber)',
              };
            ?>
            <div style="display:flex;align-items:center;gap:0.75rem;padding:0.625rem 0;border-bottom:1px solid var(--border)">
              <span style="width:8px;height:8px;border-radius:50%;background:<?= $dotColor ?>;flex-shrink:0"></span>
              <div style="flex:1;min-width:0">
                <div style="font-weight:500;font-size:0.82rem;color:var(--fg);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                  <?= htmlspecialchars($item['product_name']) ?>
                </div>
                <div style="font-size:0.72rem;color:var(--fg3)"><?= htmlspecialchars($item['brand']) ?></div>
              </div>
              <?php if ($score > 0): ?>
              <span style="font-size:0.7rem;font-weight:600;color:<?= scoreColor($score) ?>;background:color-mix(in srgb,<?= scoreColor($score) ?> 12%,transparent);border-radius:99px;padding:0.15rem 0.5rem;white-space:nowrap">
                <?= sustainabilityIcon($score) ?> <?= $score ?>/100
              </span>
              <?php endif; ?>
              <?= safetyBadge($status) ?>
              <?= approvalBadge($approvalSt) ?>
              <span style="font-size:0.7rem;color:var(--fg3);white-space:nowrap"><?= timeAgo($item['searched_at']) ?></span>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Sustainability Score Guide -->
      <div class="card">
        <div class="card-header">
          <span class="card-title">Sustainability Guide</span>
        </div>
        <div style="display:flex;flex-direction:column;gap:0.875rem">

          <div style="background:color-mix(in srgb,var(--accent) 6%,transparent);border-radius:10px;padding:0.875rem;border:1px solid var(--border)">
            <div style="font-size:0.78rem;font-weight:600;color:var(--fg);margin-bottom:0.65rem">🌍 Sustainability Score Guide</div>
            <div style="display:flex;flex-direction:column;gap:0.55rem">
              <div style="display:flex;align-items:center;gap:0.6rem">
                <span style="font-size:1rem;width:1.25rem;text-align:center">🌱</span>
                <div style="flex:1;height:7px;background:var(--green);border-radius:99px"></div>
                <div style="text-align:right;min-width:105px">
                  <div style="font-size:0.72rem;font-weight:700;color:var(--green)">High · 70–100</div>
                  <div style="font-size:0.64rem;color:var(--fg3)">Eco-friendly</div>
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:0.6rem">
                <span style="font-size:1rem;width:1.25rem;text-align:center">⚠️</span>
                <div style="flex:0 0 68%;height:7px;background:var(--amber);border-radius:99px"></div>
                <div style="text-align:right;min-width:105px">
                  <div style="font-size:0.72rem;font-weight:700;color:var(--amber)">Medium · 40–69</div>
                  <div style="font-size:0.64rem;color:var(--fg3)">Mixed impact</div>
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:0.6rem">
                <span style="font-size:1rem;width:1.25rem;text-align:center">❌</span>
                <div style="flex:0 0 38%;height:7px;background:var(--red);border-radius:99px"></div>
                <div style="text-align:right;min-width:105px">
                  <div style="font-size:0.72rem;font-weight:700;color:var(--red)">Low · 0–39</div>
                  <div style="font-size:0.64rem;color:var(--fg3)">Poor sustainability</div>
                </div>
              </div>
            </div>
          </div>

          <div>
            <div style="font-size:0.72rem;color:var(--fg3);font-weight:500;margin-bottom:0.4rem">Score calculated from:</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.45rem">
              <div style="font-size:0.72rem;color:var(--fg2);display:flex;align-items:center;gap:0.35rem">
                <span style="width:22px;height:4px;background:var(--green);border-radius:99px;display:inline-block;flex-shrink:0"></span>
                🌍 Carbon <b style="color:var(--fg3)">30%</b>
              </div>
              <div style="font-size:0.72rem;color:var(--fg2);display:flex;align-items:center;gap:0.35rem">
                <span style="width:22px;height:4px;background:var(--green);border-radius:99px;display:inline-block;flex-shrink:0"></span>
                ♻️ Recyclable <b style="color:var(--fg3)">30%</b>
              </div>
              <div style="font-size:0.72rem;color:var(--fg2);display:flex;align-items:center;gap:0.35rem">
                <span style="width:22px;height:4px;background:var(--amber);border-radius:99px;display:inline-block;flex-shrink:0"></span>
                🤝 Ethical <b style="color:var(--fg3)">20%</b>
              </div>
              <div style="font-size:0.72rem;color:var(--fg2);display:flex;align-items:center;gap:0.35rem">
                <span style="width:22px;height:4px;background:var(--amber);border-radius:99px;display:inline-block;flex-shrink:0"></span>
                📦 Packaging <b style="color:var(--fg3)">20%</b>
              </div>
            </div>
          </div>

        </div>
      </div>
    </div>

    <!-- ── QUICK ACTIONS ──────────────────────────────────────────────────── -->
    <div class="card" style="margin-top:1.25rem">
      <div class="card-header"><span class="card-title">Quick Actions</span></div>
      <div style="display:flex;gap:0.75rem;flex-wrap:wrap">
        <a href="search.php"       class="btn btn-outline">🔍 Search Product</a>
        <a href="analysis.php"     class="btn btn-outline">📊 Analyze by URL</a>
        <a href="feedback.php"     class="btn btn-outline">💬 Give Feedback</a>
        <a href="ai-assistant.php" class="btn btn-outline">🤖 Ask AI</a>
        <a href="favourite.php"    class="btn btn-outline">❤️ Favorites</a>
        <a href="help.php"         class="btn btn-outline">❓ Help &amp; Support</a>
        <a href="userprofile.php"  class="btn btn-outline">✏️ Update Profile</a>
      </div>
    </div>

  </div><!-- /page-content -->
</div><!-- /main -->

<script src="<?= basePath('/js/app.js') ?>"></script>

<?php if ($totalActivityCount > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function() {
  var labels = <?= json_encode($activityLabels) ?>;
  var data   = <?= json_encode($activityValues) ?>;

  // Use a hardcoded orange accent — CSS var lookup is unreliable at parse time
  var accent = '#fe8402';

  var ctx = document.getElementById('activityChart');
  if (!ctx) return;

  var isDark = !document.documentElement.classList.contains('light');

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [{
        label: 'Searches',
        data: data,
        backgroundColor: accent + 'cc',
        borderColor: accent,
        borderWidth: 1,
        borderRadius: 4,
        borderSkipped: false,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: function(c) {
              return c.parsed.y + ' search' + (c.parsed.y !== 1 ? 'es' : '');
            }
          }
        }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: isDark ? '#8a8a8a' : '#9ca3af', font: { size: 11 } },
          border: { display: false }
        },
        y: {
          beginAtZero: true,
          ticks: { stepSize: 1, color: isDark ? '#8a8a8a' : '#9ca3af', font: { size: 11 } },
          grid: { color: isDark ? 'rgba(255,255,255,0.05)' : 'rgba(0,0,0,0.05)' },
          border: { display: false }
        }
      }
    }
  });
})();
</script>
<?php endif; ?>

</body>
</html>