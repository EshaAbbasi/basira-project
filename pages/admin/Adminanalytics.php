<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

if (empty($_SESSION['admin_id']) && empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$pdo = getDb();

if (!function_exists('basePath')) {
    function basePath($path = '') { return '/sn_project' . $path; }
}

function resolveDateRange(array $src): array {
    $today    = new DateTimeImmutable('today');
    $minFrom  = $today->modify('-5 years');
    $rangeKey = $src['range'] ?? '30d';

    $preset = function (string $key) use ($today, $minFrom) {
        switch ($key) {
            case '7d':  return [$today->modify('-6 days'),  $today, '7d',  'Last 7 days'];
            case '30d': return [$today->modify('-29 days'), $today, '30d', 'Last 30 days'];
            case '90d': return [$today->modify('-89 days'), $today, '90d', 'Last 90 days'];
            case 'all': return [$minFrom,                   $today, 'all', 'All time'];
        }
        return null;
    };

    if ($rangeKey === 'custom') {
        $from = (string)($src['from'] ?? '');
        $to   = (string)($src['to']   ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $fromDt = DateTimeImmutable::createFromFormat('Y-m-d', $from);
            $toDt   = DateTimeImmutable::createFromFormat('Y-m-d', $to);
            if ($fromDt && $toDt) {
                if ($fromDt > $toDt) { [$fromDt, $toDt] = [$toDt, $fromDt]; }
                if ($fromDt < $minFrom) { $fromDt = $minFrom; }
                if ($toDt   > $today)   { $toDt   = $today;   }
                return [
                    'from'     => $fromDt->format('Y-m-d'),
                    'to'       => $toDt->format('Y-m-d'),
                    'rangeKey' => 'custom',
                    'label'    => 'Custom: ' . $fromDt->format('M j, Y') . ' → ' . $toDt->format('M j, Y'),
                    'error'    => '',
                ];
            }
        }
        $r = $preset('30d');
        return ['from'=>$r[0]->format('Y-m-d'),'to'=>$r[1]->format('Y-m-d'),'rangeKey'=>$r[2],'label'=>$r[3],'error'=>'Invalid range, showing last 30 days.'];
    }

    $r = $preset($rangeKey) ?? $preset('30d');
    return ['from'=>$r[0]->format('Y-m-d'),'to'=>$r[1]->format('Y-m-d'),'rangeKey'=>$r[2],'label'=>$r[3],'error'=>''];
}


function fetchAnalyticsKpis(PDO $pdo, string $from, string $to): array {
    $out = ['total_users'=>0,'users_in_window'=>0,'scans_in_window'=>0,'avg_score'=>null,'flagged_products'=>0];
    try { $out['total_users']     = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(); } catch (PDOException $e) {}
    try {
        $s = $pdo->prepare("SELECT COUNT(*) FROM users WHERE created_at >= :f AND created_at < DATE_ADD(:t, INTERVAL 1 DAY)");
        $s->execute([':f'=>$from, ':t'=>$to]);
        $out['users_in_window'] = (int)$s->fetchColumn();
    } catch (PDOException $e) {}
    try {
        $s = $pdo->prepare("SELECT COUNT(*) FROM user_scans WHERE created_at >= :f AND created_at < DATE_ADD(:t, INTERVAL 1 DAY)");
        $s->execute([':f'=>$from, ':t'=>$to]);
        $out['scans_in_window'] = (int)$s->fetchColumn();
    } catch (PDOException $e) {}
    try {
        // Avg sustainability score over scans in window. Source documented: user_scans.sustainability_score.
        $s = $pdo->prepare("SELECT AVG(sustainability_score) FROM user_scans WHERE created_at >= :f AND created_at < DATE_ADD(:t, INTERVAL 1 DAY)");
        $s->execute([':f'=>$from, ':t'=>$to]);
        $v = $s->fetchColumn();
        $out['avg_score'] = ($v === null || $v === false) ? null : round((float)$v, 1);
    } catch (PDOException $e) {}
    try {
        $out['flagged_products'] = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE health_status = 'harmful' OR sustainability_score < 20")->fetchColumn();
    } catch (PDOException $e) {}
    return $out;
}

function fetchTimeSeries(PDO $pdo, string $table, string $tsCol, string $from, string $to, string $countField = '*'): array {
    $out = ['labels'=>[], 'data'=>[]];
    try {
        $sql = "SELECT DATE($tsCol) d, COUNT($countField) c FROM $table WHERE $tsCol >= :f AND $tsCol < DATE_ADD(:t, INTERVAL 1 DAY) GROUP BY d ORDER BY d";
        $s = $pdo->prepare($sql);
        $s->execute([':f'=>$from, ':t'=>$to]);
        $rows = $s->fetchAll();
        $byDay = [];
        foreach ($rows as $r) { $byDay[$r['d']] = (int)$r['c']; }
        $cursor = new DateTimeImmutable($from);
        $end    = new DateTimeImmutable($to);
        while ($cursor <= $end) {
            $key = $cursor->format('Y-m-d');
            $out['labels'][] = $key;
            $out['data'][]   = $byDay[$key] ?? 0;
            $cursor = $cursor->modify('+1 day');
        }
    } catch (PDOException $e) {}
    return $out;
}

function fetchHealthStatusMix(PDO $pdo): array {
    $out = ['labels'=>[], 'data'=>[]];
    try {
        $rows = $pdo->query("SELECT COALESCE(health_status,'unknown') s, COUNT(*) c FROM products GROUP BY s ORDER BY c DESC")->fetchAll();
        foreach ($rows as $r) { $out['labels'][] = (string)$r['s']; $out['data'][] = (int)$r['c']; }
    } catch (PDOException $e) {}
    return $out;
}

function fetchScoreDistribution(PDO $pdo, string $from, string $to): array {
    $buckets = [
        ['label'=>'0–20',  'min'=>0,  'max'=>21,  'count'=>0],
        ['label'=>'21–40', 'min'=>21, 'max'=>41,  'count'=>0],
        ['label'=>'41–60', 'min'=>41, 'max'=>61,  'count'=>0],
        ['label'=>'61–80', 'min'=>61, 'max'=>81,  'count'=>0],
        ['label'=>'81–100','min'=>81, 'max'=>101, 'count'=>0],
    ];
    try {
        $s = $pdo->prepare("SELECT sustainability_score s FROM user_scans WHERE created_at >= :f AND created_at < DATE_ADD(:t, INTERVAL 1 DAY) AND sustainability_score IS NOT NULL");
        $s->execute([':f'=>$from, ':t'=>$to]);
        foreach ($s->fetchAll() as $r) {
            $v = (float)$r['s'];
            foreach ($buckets as &$b) {
                if ($v >= $b['min'] && $v < $b['max']) { $b['count']++; break; }
            }
            unset($b);
        }
    } catch (PDOException $e) {}
    return [
        'labels' => array_column($buckets, 'label'),
        'data'   => array_column($buckets, 'count'),
    ];
}

function fetchRecyclableMix(PDO $pdo): array {
    $out = ['labels'=>['Recyclable','Non-recyclable'], 'data'=>[0, 0]];
    try {
        $rows = $pdo->query("SELECT recyclable, COUNT(*) c FROM sustainability_scores GROUP BY recyclable")->fetchAll();
        foreach ($rows as $r) {
            if ((int)$r['recyclable'] === 1) { $out['data'][0] = (int)$r['c']; }
            else                              { $out['data'][1] = (int)$r['c']; }
        }
    } catch (PDOException $e) {}
    return $out;
}

function tallyDelimited(array $rawValues, int $limit): array {
    $counts = [];
    foreach ($rawValues as $val) {
        if ($val === null || $val === '') { continue; }
        $tokens = null;
        $maybe = json_decode($val, true);
        if (is_array($maybe)) {
            $tokens = array_filter(array_map('strval', $maybe), fn($s) => $s !== '');
        } else {
            $tokens = preg_split('/\s*[,;|\n]\s*/u', (string)$val, -1, PREG_SPLIT_NO_EMPTY);
        }
        if (!$tokens) { continue; }
        foreach ($tokens as $t) {
            $key = mb_strtolower(trim($t));
            if ($key === '') { continue; }
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
    }
    arsort($counts);
    $counts = array_slice($counts, 0, $limit, true);
    $labels = []; $data = [];
    foreach ($counts as $label => $count) {
        $labels[] = ucwords($label);
        $data[]   = $count;
    }
    return ['labels'=>$labels, 'data'=>$data];
}

function fetchTopAllergens(PDO $pdo, int $limit = 10): array {
    try {
        $rows = $pdo->query("SELECT allergens FROM health_flags WHERE allergens IS NOT NULL AND allergens <> ''")->fetchAll();
        return tallyDelimited(array_column($rows, 'allergens'), $limit);
    } catch (PDOException $e) { return ['labels'=>[], 'data'=>[]]; }
}

function buildAnalyticsPayload(PDO $pdo, string $from, string $to, string $rangeKey = ''): array {
    return [
        'kpis'   => fetchAnalyticsKpis($pdo, $from, $to),
        'charts' => [
            'scans_daily'        => fetchTimeSeries($pdo, 'user_scans', 'created_at', $from, $to),
            'users_daily'        => fetchTimeSeries($pdo, 'users',      'created_at', $from, $to),
            'health_status_mix'  => fetchHealthStatusMix($pdo),
            'top_allergens'      => fetchTopAllergens($pdo, 10),
            'score_distribution' => fetchScoreDistribution($pdo, $from, $to),
            'recyclable_mix'     => fetchRecyclableMix($pdo),
        ],
        'meta'   => ['from' => $from, 'to' => $to, 'rangeKey' => $rangeKey],
    ];
}

// ── CSV export
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'export-csv')) {
    $rangeInfo = resolveDateRange($_POST);
    $from = $rangeInfo['from'];
    $to   = $rangeInfo['to'];
    $report = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['report'] ?? ''));
    if ($report === '') {
        http_response_code(400);
        exit('Missing report key.');
    }

    $payload = buildAnalyticsPayload($pdo, $from, $to, $rangeInfo['rangeKey']);
    $kpis    = $payload['kpis'];
    $charts  = $payload['charts'];

    $filename = 'basira-' . $report . '-' . $from . '-to-' . $to . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $fp = fopen('php://output', 'w');
    fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

    if ($report === 'kpis') {
        fputcsv($fp, ['Metric', 'Value']);
        fputcsv($fp, ['Total users (all time)', $kpis['total_users']]);
        fputcsv($fp, ['New users (window)',     $kpis['users_in_window']]);
        fputcsv($fp, ['Scans (window)',         $kpis['scans_in_window']]);
        fputcsv($fp, ['Avg sustainability score (window)', $kpis['avg_score'] ?? '—']);
        fputcsv($fp, ['Flagged products (all time)', $kpis['flagged_products']]);
    } else {
        $chart = $charts[$report] ?? null;
        if ($chart === null) {
            // Unknown report; emit a minimal header to keep the download valid.
            fputcsv($fp, ['Report', 'Not available']);
        } else {
            $valueHeader = match ($report) {
                'scans_daily', 'users_daily'                          => 'Count',
                'top_allergens'                                       => 'Mentions',
                'health_status_mix', 'recyclable_mix',
                'score_distribution'                                  => 'Count',
                default                                               => 'Value',
            };
            $labelHeader = match ($report) {
                'scans_daily', 'users_daily' => 'Date',
                'score_distribution'         => 'Score bucket',
                default                      => 'Label',
            };
            fputcsv($fp, [$labelHeader, $valueHeader]);
            $labels = $chart['labels'] ?? [];
            $data   = $chart['data']   ?? [];
            $n = min(count($labels), count($data));
            for ($i = 0; $i < $n; $i++) {
                fputcsv($fp, [$labels[$i], $data[$i] ?? '']);
            }
        }
    }
    fclose($fp);
    exit;
}


$rangeInfo = resolveDateRange($_GET);
$from      = $rangeInfo['from'];
$to        = $rangeInfo['to'];
$rangeKey  = $rangeInfo['rangeKey'];
$dateError = $rangeInfo['error'];
$payload   = buildAnalyticsPayload($pdo, $from, $to, $rangeKey);
$kpis      = $payload['kpis'];

function chipUrl(string $key): string { return '?range=' . urlencode($key); }
function chipClass(string $key, string $current): string {
    return 'btn btn-outline range-chip' . ($key === $current ? ' active' : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Analytics & Reports – Basira Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../styles.css">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  .analytics-section-title { font-size: 1rem; font-weight: 600; margin: 1.5rem 0 0.75rem; color: var(--foreground); letter-spacing: 0.01em; }
  .analytics-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: 1rem 1.25rem 0; }
  .analytics-card-head .meta-title { font-size: 0.95rem; font-weight: 600; color: var(--foreground); }
  .analytics-card-head .meta-sub   { font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.125rem; }
  .analytics-card-body { padding: 0.75rem 1.25rem 1.25rem; }
  .chart-canvas { position: relative; height: 280px; }
  .chart-empty {
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    height: 280px; gap: 0.4rem; padding: 1rem; text-align: center;
    color: var(--muted-foreground);
  }
  .chart-empty-icon { opacity: 0.45; color: var(--muted-foreground); }
  .chart-empty-title { color: var(--foreground); font-weight: 500; font-size: 0.9rem; }
  .chart-empty-reason { font-size: 0.78rem; }
  .range-chip { padding: 0.4rem 0.8rem; font-size: 0.8rem; }
  .range-chip.active { background: var(--primary); color: var(--primary-foreground); border-color: var(--primary); }
  .filter-bar { display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end; padding: 1.25rem; }
  .filter-bar .filter-block { display: flex; flex-direction: column; gap: 0.4rem; }
  .filter-bar .filter-row   { display: flex; flex-wrap: wrap; gap: 0.4rem; align-items: flex-end; }
  .filter-bar .filter-label { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--muted-foreground); font-weight: 600; }
  .filter-bar input[type="date"] { padding: 0.45rem 0.6rem; border-radius: var(--radius); border: 1px solid var(--border); background: var(--background); color: var(--foreground); font-family: inherit; }
  .csv-btn { font-size: 0.72rem; padding: 0.3rem 0.55rem; }
  .kpi-tile-sub { font-size: 0.72rem; color: var(--muted-foreground); }
  .notice-warn { padding: 0.6rem 0.9rem; border-radius: var(--radius); background: #fff3cd; color: #7a5c00; font-size: 0.85rem; margin-bottom: 1rem; }
</style>
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-logo"><img src="../../images/basira-logo.png" alt="Basira"></div>
  <nav class="sidebar-nav">
    <div class="sidebar-section"></div>
    <a href="Admindashboard.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
    <a href="Adminuser.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>User Management</a>
    <a href="Adminproduct.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2zM16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>Product Oversight</a>
    <a href="admin-knowledge.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/></svg>Knowledge Base</a>
    <a href="Adminanalytics.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Analytics &amp; Reports</a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar" style="background:var(--rose);color:#fff">
<?php
$name = $_SESSION['admin_name'] ?? 'Admin';
$initials = '';
foreach (explode(' ', $name) as $w) {
    $initials .= strtoupper(substr($w, 0, 1));
    if (strlen($initials) >= 2) break;
}
echo htmlspecialchars($initials);
?>
      </div>
      <div>
        <div style="font-size:0.8rem;color:var(--foreground);font-weight:500"><?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?></div>
        <div style="font-size:0.72rem;color:var(--muted-foreground)">System Administrator</div>
      </div>
    </div>
  </div>
</aside>

<div class="main">
  <header class="topbar">
    <span class="topbar-title">Analytics &amp; Reports</span>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="themeToggle" aria-label="Toggle theme">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
    </div>
  </header>

  <div class="page-content">
    <p style="color:var(--muted-foreground);margin-bottom:1.25rem">Track engagement, product health, and sustainability. Date filters apply to time-windowed metrics; all-time metrics are noted on each card.</p>

    <?php if ($dateError): ?>
      <div class="notice-warn">⚠ <?= htmlspecialchars($dateError) ?></div>
    <?php endif; ?>

    <!-- Filters -->
    <div class="card" style="margin-bottom:1.25rem">
      <div class="filter-bar">
        <div class="filter-block">
          <span class="filter-label">Quick range</span>
          <div class="filter-row">
            <a href="<?= chipUrl('7d')  ?>" class="<?= chipClass('7d',  $rangeKey) ?>">7d</a>
            <a href="<?= chipUrl('30d') ?>" class="<?= chipClass('30d', $rangeKey) ?>">30d</a>
            <a href="<?= chipUrl('90d') ?>" class="<?= chipClass('90d', $rangeKey) ?>">90d</a>
            <a href="<?= chipUrl('all') ?>" class="<?= chipClass('all', $rangeKey) ?>">All</a>
          </div>
        </div>
        <form method="GET" class="filter-block" style="flex:1;min-width:280px">
          <span class="filter-label">Custom range</span>
          <div class="filter-row">
            <input type="hidden" name="range" value="custom">
            <input type="date" name="from" value="<?= htmlspecialchars($from) ?>" max="<?= date('Y-m-d') ?>">
            <span style="color:var(--muted-foreground)">→</span>
            <input type="date" name="to"   value="<?= htmlspecialchars($to)   ?>" max="<?= date('Y-m-d') ?>">
            <button type="submit" class="btn btn-primary" style="padding:0.45rem 0.9rem;font-size:0.85rem">Apply</button>
            <a href="Adminanalytics.php" class="btn btn-ghost" style="padding:0.45rem 0.9rem;font-size:0.85rem">Clear</a>
          </div>
        </form>
        <div class="filter-block">
          <span class="filter-label">Showing</span>
          <span style="font-size:0.85rem;font-weight:500;color:var(--foreground)"><?= htmlspecialchars($rangeInfo['label']) ?></span>
        </div>
      </div>
    </div>

    <!-- KPI strip -->
    <div class="stat-grid">
      <div class="stat-card">
        <div class="stat-label">Total Users</div>
        <div class="stat-value"><?= number_format($kpis['total_users']) ?></div>
        <div class="kpi-tile-sub">+<?= number_format($kpis['users_in_window']) ?> in window</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Scans (window)</div>
        <div class="stat-value"><?= number_format($kpis['scans_in_window']) ?></div>
        <div class="kpi-tile-sub">user_scans · <?= htmlspecialchars($rangeInfo['label']) ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Avg Sustainability Score</div>
        <div class="stat-value"><?= $kpis['avg_score'] === null ? '—' : htmlspecialchars((string)$kpis['avg_score']) ?></div>
        <div class="kpi-tile-sub">over scans in window</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Flagged Products</div>
        <div class="stat-value text-amber"><?= number_format($kpis['flagged_products']) ?></div>
        <div class="kpi-tile-sub">harmful or score &lt; 20 · all-time</div>
      </div>
    </div>

    <?php
    /**
     * Renders one chart card. The canvas is wrapped in `.chart-canvas`; admin-analytics.js
     * will swap it for a `.chart-empty` block when the underlying data array is empty.
     */
    function renderChartCard(string $key, string $title, string $sub, string $rangeKey, string $from, string $to): void {
        $canvasId = 'chart-' . str_replace('_', '-', $key);
        ?>
        <div class="card">
          <div class="analytics-card-head">
            <div>
              <div class="meta-title"><?= htmlspecialchars($title) ?></div>
              <div class="meta-sub"><?= htmlspecialchars($sub) ?></div>
            </div>
            <form method="POST" style="margin:0">
              <input type="hidden" name="action" value="export-csv">
              <input type="hidden" name="report" value="<?= htmlspecialchars($key) ?>">
              <input type="hidden" name="range"  value="<?= htmlspecialchars($rangeKey) ?>">
              <input type="hidden" name="from"   value="<?= htmlspecialchars($from) ?>">
              <input type="hidden" name="to"     value="<?= htmlspecialchars($to)   ?>">
              <button type="submit" class="btn btn-outline csv-btn" title="Download CSV">⤓ CSV</button>
            </form>
          </div>
          <div class="analytics-card-body">
            <div class="chart-canvas"><canvas id="<?= htmlspecialchars($canvasId) ?>"></canvas></div>
          </div>
        </div>
        <?php
    }
    ?>

    <h2 class="analytics-section-title">User Engagement</h2>
    <div class="grid grid-2">
      <?php renderChartCard('scans_daily', 'Daily Scans',       'Scans logged per day in window', $rangeKey, $from, $to); ?>
      <?php renderChartCard('users_daily', 'New Users per Day', 'Sign-ups per day in window',     $rangeKey, $from, $to); ?>
    </div>

    <h2 class="analytics-section-title">Product Health</h2>
    <div class="grid grid-2">
      <?php renderChartCard('health_status_mix', 'Health Status Mix', 'Distribution across all products (all-time)',  $rangeKey, $from, $to); ?>
      <?php renderChartCard('top_allergens',     'Top Allergens',     'Most-cited allergens across flagged products', $rangeKey, $from, $to); ?>
    </div>

    <h2 class="analytics-section-title">Sustainability</h2>
    <div class="grid grid-2">
      <?php renderChartCard('score_distribution', 'Sustainability Score Distribution', 'Scans bucketed by score (0–100) in window',     $rangeKey, $from, $to); ?>
      <?php renderChartCard('recyclable_mix',     'Recyclable vs Non-recyclable',      'Share of products by recyclability (all-time)', $rangeKey, $from, $to); ?>
    </div>

    <div style="margin-top:2rem;padding:1rem 1.25rem;border:1px dashed var(--border);border-radius:var(--radius);color:var(--muted-foreground);font-size:0.8rem">
      Tip: every section card has a <strong>⤓ CSV</strong> button that exports the same numbers shown in the chart for the active date range.
    </div>
  </div>
</div>

<script src="../../js/app.js"></script>
<script>
  document.getElementById('themeToggle')?.addEventListener('click', function () {
    var isLight = document.documentElement.classList.toggle('light');
    localStorage.setItem('basira-theme', isLight ? 'light' : 'dark');
  });
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script type="application/json" id="analytics-data"><?= json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="../../js/admin-analytics.js"></script>
</body>
</html>
