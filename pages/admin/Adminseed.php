<?php
session_start();

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

if (!isset($pdo)) {
    $dbConfig = __DIR__ . '/../../config/database.php';
    if (file_exists($dbConfig)) {
        require_once $dbConfig;
        if (!isset($pdo) && isset($conn)) { $pdo = $conn; }
        if (!isset($pdo) && isset($db))   { $pdo = $db; }
    }
    if (!isset($pdo)) {
        try {
            $pdo = new PDO("mysql:host=localhost;dbname=basira;charset=utf8mb4", "root", "");
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            die("<p style='color:red;font-family:sans-serif'>Database connection failed: " . htmlspecialchars($e->getMessage()) . "</p>");
        }
    }
}

if (!function_exists('basePath')) {
    function basePath($path = '') { return '/sn_project' . $path; }
}

const SEED_NAME_PREFIX = 'SEED:';

function wipeSeedData(PDO $pdo): array {
    $stats = ['user_scans'=>0, 'health_flags'=>0, 'sustainability_scores'=>0, 'products'=>0, 'users'=>0];

    $userIds = $pdo->query("SELECT id FROM users WHERE name LIKE 'SEED:%'")->fetchAll(PDO::FETCH_COLUMN);
    $productIds = $pdo->query("SELECT product_id FROM products WHERE name LIKE 'SEED:%'")->fetchAll(PDO::FETCH_COLUMN);

    $deleteIn = function (string $sql, array $ids) use ($pdo) {
        if (!$ids) { return 0; }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(str_replace('{IN}', "($ph)", $sql));
        $stmt->execute($ids);
        return $stmt->rowCount();
    };

    $stats['user_scans']           += $deleteIn("DELETE FROM user_scans WHERE user_id IN {IN}",     $userIds);
    $stats['user_scans']           += $deleteIn("DELETE FROM user_scans WHERE product_id IN {IN}",  $productIds);
    $stats['health_flags']          = $deleteIn("DELETE FROM health_flags WHERE product_id IN {IN}", $productIds);
    $stats['sustainability_scores'] = $deleteIn("DELETE FROM sustainability_scores WHERE product_id IN {IN}", $productIds);
    $stats['products']              = (int)$pdo->exec("DELETE FROM products WHERE name LIKE 'SEED:%'");
    $stats['users']                 = (int)$pdo->exec("DELETE FROM users WHERE name LIKE 'SEED:%'");

    return $stats;
}

function seedSampleData(PDO $pdo): array {
    // Wipe first so seeding is idempotent. Real (non-seed) rows are preserved by the LIKE filter.
    wipeSeedData($pdo);

    $stats = ['users'=>0, 'products'=>0, 'user_scans'=>0, 'health_flags'=>0, 'sustainability_scores'=>0];

    $tsAgo = function (int $daysAgo, int $hoursJitter = 23): string {
        $h = random_int(0, $hoursJitter);
        $m = random_int(0, 59);
        return (new DateTimeImmutable("-$daysAgo days -$h hours -$m minutes"))->format('Y-m-d H:i:s');
    };
    $pickSubset = function (array $pool, int $n): array {
        shuffle($pool);
        return array_slice($pool, 0, min($n, count($pool)));
    };

    $pdo->beginTransaction();
    try {
        // ── Users (8, spread across last 30 days) ────────────────────────
        $userIds = [];
        $firstNames = ['Sara','Ahmed','Layla','Omar','Maya','Karim','Nour','Yusuf'];
        $lastNames  = ['Khan','Hassan','Rashid','Ali','Saeed','Ibrahim','Farah','Mahdi'];
        $stmt = $pdo->prepare("INSERT INTO users (name, first_name, last_name, email, password, role, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $hash = password_hash('seedpass', PASSWORD_DEFAULT);
        for ($i = 0; $i < 8; $i++) {
            $created = $tsAgo(random_int(0, 29));
            $stmt->execute([
                SEED_NAME_PREFIX . $firstNames[$i] . ' ' . $lastNames[$i],
                $firstNames[$i],
                $lastNames[$i],
                "seed-user-" . ($i + 1) . "@basira.test",
                $hash,
                $i % 5 === 0 ? 'retailer' : 'consumer',
                $created,
                $created,
            ]);
            $userIds[] = (int)$pdo->lastInsertId();
            $stats['users']++;
        }

        // ── Products (14, diverse health_status) ─────────────────────────
        $productIds  = [];
        $statusByIdx = ['safe','safe','safe','safe','safe','caution','caution','caution','caution','caution','harmful','harmful','harmful','harmful'];
        $names       = ['Granola Bar','Almond Milk','Sparkling Water','Hand Soap','Tea Bags','Yogurt','Cookies','Shampoo','Sunscreen','Energy Drink','Cleaning Spray','Frozen Pizza','Lipstick','Soda'];
        $brands      = ['Greenly','Pure Co.','Wellness+','Urban Farm','EcoLite','BrightHaus','Sundown','Acme Foods'];
        $categories  = ['Snacks','Beverages','Personal Care','Cleaning','Dairy','Cosmetics'];
        $stmt = $pdo->prepare("INSERT INTO products (name, brand, barcode, category, sustainability_score, health_status, price, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($statusByIdx as $i => $hs) {
            $created = $tsAgo(random_int(0, 60));
            $score = match ($hs) {
                'safe'    => random_int(70, 95),
                'caution' => random_int(35, 65),
                'harmful' => random_int(5, 30),
            };
            $stmt->execute([
                SEED_NAME_PREFIX . $names[$i],
                $brands[$i % count($brands)],
                'SEED' . str_pad((string)($i + 1), 9, '0', STR_PAD_LEFT),
                $categories[$i % count($categories)],
                $score,
                $hs,
                round(random_int(99, 4999) / 100, 2),
                'approved',
                $created,
                $created,
            ]);
            $productIds[] = (int)$pdo->lastInsertId();
            $stats['products']++;
        }

        // ── User scans (120 over last 30 days; distribution skewed toward recent days) ──
        $stmt = $pdo->prepare("INSERT INTO user_scans (user_id, product_id, sustainability_score, created_at) VALUES (?, ?, ?, ?)");
        for ($i = 0; $i < 120; $i++) {
            // Skew: square root of uniform → recent days more likely.
            $daysAgo = (int) floor(29 * (random_int(0, 100) / 100) ** 0.5);
            $stmt->execute([
                $userIds[array_rand($userIds)],
                $productIds[array_rand($productIds)],
                random_int(10, 95),
                $tsAgo($daysAgo),
            ]);
            $stats['user_scans']++;
        }

        // ── Health flags (only on caution + harmful products) ────────────
        $allergenPool = ['Peanuts','Gluten','Dairy','Soy','Eggs','Tree Nuts','Shellfish','Fish','Sesame','Mustard'];
        $chemicalPool = ['BPA','Lead','Mercury','Sulfates','Parabens','Phthalates','Formaldehyde','Triclosan','Aluminum','Sodium Benzoate'];
        $stmt = $pdo->prepare("INSERT INTO health_flags (product_id, allergens, harmful_chemicals, created_at, updated_at) VALUES (?, ?, ?, ?, ?)");
        foreach ($productIds as $idx => $pid) {
            if ($statusByIdx[$idx] === 'safe') { continue; }
            $created = $tsAgo(random_int(0, 30));
            $stmt->execute([
                $pid,
                implode(', ', $pickSubset($allergenPool, random_int(2, 4))),
                implode(', ', $pickSubset($chemicalPool, random_int(2, 3))),
                $created,
                $created,
            ]);
            $stats['health_flags']++;
        }

        // ── Sustainability scores (one per product, ~60% recyclable) ─────
        $stmt = $pdo->prepare("INSERT INTO sustainability_scores (product_id, carbon_footprint, recyclable, certifications, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($productIds as $idx => $pid) {
            $created = $tsAgo(random_int(0, 60));
            $stmt->execute([
                $pid,
                round(random_int(10, 5000) / 100, 2),
                random_int(1, 100) <= 60 ? 1 : 0,
                $statusByIdx[$idx] === 'safe' ? 'Organic, Fair Trade' : null,
                $created,
                $created,
            ]);
            $stats['sustainability_scores']++;
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $stats;
}

function countSeedRows(PDO $pdo): array {
    $out = [];
    try {
        $out['users']                 = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE name LIKE 'SEED:%'")->fetchColumn();
        $out['products']              = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE name LIKE 'SEED:%'")->fetchColumn();
        $out['user_scans']            = (int)$pdo->query("SELECT COUNT(*) FROM user_scans us WHERE us.user_id IN (SELECT id FROM users u WHERE u.name LIKE 'SEED:%') OR us.product_id IN (SELECT product_id FROM products p WHERE p.name LIKE 'SEED:%')")->fetchColumn();
        $out['health_flags']          = (int)$pdo->query("SELECT COUNT(*) FROM health_flags WHERE product_id IN (SELECT product_id FROM products WHERE name LIKE 'SEED:%')")->fetchColumn();
        $out['sustainability_scores'] = (int)$pdo->query("SELECT COUNT(*) FROM sustainability_scores WHERE product_id IN (SELECT product_id FROM products WHERE name LIKE 'SEED:%')")->fetchColumn();
    } catch (PDOException $e) {}
    return $out;
}

function countTotalRows(PDO $pdo): array {
    $out = [];
    foreach (['users','products','user_scans','health_flags','sustainability_scores'] as $t) {
        try { $out[$t] = (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn(); }
        catch (PDOException $e) { $out[$t] = 0; }
    }
    return $out;
}

// ── Action handler ────────────────────────────────────────────────────────
$flash = ['type' => '', 'message' => '', 'detail' => []];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'seed') {
            $stats = seedSampleData($pdo);
            $flash = ['type'=>'success','message'=>'Sample data seeded.', 'detail'=>$stats];
        } elseif ($action === 'wipe') {
            $stats = wipeSeedData($pdo);
            $flash = ['type'=>'success','message'=>'Seed data removed.', 'detail'=>$stats];
        }
    } catch (Throwable $e) {
        $flash = ['type'=>'error','message'=>'Failed: ' . $e->getMessage(), 'detail'=>[]];
    }
}

$seedCounts  = countSeedRows($pdo);
$totalCounts = countTotalRows($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Seed Sample Data – Basira Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../styles.css">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  .seed-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-bottom: 1.25rem; }
  .seed-tile { display: flex; flex-direction: column; gap: 0.4rem; padding: 1.25rem; }
  .seed-tile .label { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--muted-foreground); font-weight: 600; }
  .seed-tile .value { font-size: 1.6rem; font-weight: 700; color: var(--foreground); }
  .seed-tile .total { font-size: 0.78rem; color: var(--muted-foreground); }
  .flash { padding: 0.85rem 1.1rem; border-radius: var(--radius); margin-bottom: 1.25rem; font-size: 0.9rem; }
  .flash-success { background: #d4edda; color: #2d5e34; }
  .flash-error   { background: #f5d7d2; color: #8a2c1f; }
  .flash ul { margin: 0.4rem 0 0; padding-left: 1.2rem; font-size: 0.85rem; }
  .actions-row { display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: center; padding: 1.25rem; }
  .danger-btn { background: var(--destructive); color: #fff; border: 1px solid var(--destructive); }
  .danger-btn:hover { filter: brightness(0.92); }
  .seed-info { font-size: 0.85rem; color: var(--muted-foreground); padding: 0 1.25rem 1.25rem; }
  .seed-info code { background: var(--muted); padding: 0.1rem 0.35rem; border-radius: 4px; font-size: 0.78rem; }
</style>
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-logo"><img src="../../images/basira-logo.png" alt="Basira"></div>
  <nav class="sidebar-nav">
    <div class="sidebar-section"></div>
    <a href="Admindashboard.php" class="nav-link"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
    <a href="Adminuser.php" class="nav-link"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>User Management</a>
    <a href="Adminproduct.php" class="nav-link"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2zM16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>Product Oversight</a>
    <a href="admin-knowledge.php" class="nav-link"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/></svg>Knowledge Base</a>
    <a href="Adminanalytics.php" class="nav-link"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Analytics &amp; Reports</a>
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
    <span class="topbar-title">Seed Sample Data</span>
    <div class="topbar-actions">
      <a href="Adminanalytics.php" class="btn btn-ghost" style="font-size:0.85rem">→ Open Analytics</a>
    </div>
  </header>

  <div class="page-content">
    <p style="color:var(--muted-foreground);margin-bottom:1.25rem">Populate the database with realistic sample rows so the analytics charts have something to show. Seeded rows are tagged with the <code>SEED:</code> prefix on <code>users.name</code> / <code>products.name</code>, so wiping won't touch real records.</p>

    <?php if ($flash['message']): ?>
      <div class="flash flash-<?= htmlspecialchars($flash['type']) ?>">
        <strong><?= htmlspecialchars($flash['message']) ?></strong>
        <?php if (!empty($flash['detail'])): ?>
          <ul>
            <?php foreach ($flash['detail'] as $k => $v): ?>
              <li><?= htmlspecialchars($k) ?>: <?= (int)$v ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <!-- Status panel -->
    <div class="card" style="margin-bottom:1.25rem">
      <div style="padding:1.25rem 1.25rem 0">
        <div style="font-size:0.95rem;font-weight:600;color:var(--foreground)">Current state</div>
        <div style="font-size:0.78rem;color:var(--muted-foreground);margin-top:0.15rem">Seeded rows shown next to the live total for each table.</div>
      </div>
      <div class="seed-grid" style="padding:1rem 1.25rem 1.25rem">
        <?php foreach ($seedCounts as $table => $seed): $total = $totalCounts[$table] ?? 0; ?>
          <div class="seed-tile card" style="padding:1rem 1.25rem">
            <span class="label"><?= htmlspecialchars($table) ?></span>
            <span class="value"><?= number_format($seed) ?> <span style="font-weight:400;color:var(--muted-foreground);font-size:0.85rem">seeded</span></span>
            <span class="total">of <?= number_format($total) ?> total in table</span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Actions -->
    <div class="card">
      <div style="padding:1.25rem 1.25rem 0">
        <div style="font-size:0.95rem;font-weight:600;color:var(--foreground)">Actions</div>
        <div style="font-size:0.78rem;color:var(--muted-foreground);margin-top:0.15rem">Seeding is idempotent — clicking <em>Seed</em> first wipes any existing seed rows and re-inserts a fresh set.</div>
      </div>
      <div class="actions-row">
        <form method="POST" style="margin:0">
          <input type="hidden" name="action" value="seed">
          <button type="submit" class="btn btn-primary" style="padding:0.55rem 1rem;font-size:0.9rem">Seed sample data</button>
        </form>
        <form method="POST" style="margin:0" onsubmit="return confirm('Wipe all SEED-tagged rows? Real data will not be affected.');">
          <input type="hidden" name="action" value="wipe">
          <button type="submit" class="btn danger-btn" style="padding:0.55rem 1rem;font-size:0.9rem">Wipe seed data</button>
        </form>
        <a href="Adminanalytics.php" class="btn btn-outline" style="padding:0.55rem 1rem;font-size:0.9rem">Open Analytics →</a>
      </div>
      <div class="seed-info">
        <strong>What gets inserted:</strong> 8 users, 14 products (mix of safe/caution/harmful), 120 scans spread over the last 30 days, 9 health-flag rows on the cautious/harmful products, and 14 sustainability-score rows. Allergens and harmful-chemicals are comma-separated values drawn from realistic pools.
      </div>
    </div>
  </div>
</div>

<script src="../../js/app.js"></script>
</body>
</html>
