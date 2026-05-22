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
// ── Handle Actions ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action'] ?? '';
    $productId = (int)($_POST['product_id'] ?? 0);
    if ($productId > 0) {
        if ($action === 'approve') {
            $pdo->prepare("UPDATE products SET status = 'approved' WHERE product_id = ?")->execute([$productId]);
        } elseif ($action === 'reject') {
            $pdo->prepare("UPDATE products SET status = 'rejected' WHERE product_id = ?")->execute([$productId]);
        } elseif ($action === 'remove') {
            $pdo->prepare("DELETE FROM products WHERE product_id = ?")->execute([$productId]);
        }
    }
    $tab = $_POST['tab'] ?? 'pending';
    header("Location: Adminproduct.php?tab=$tab");
    exit;
}

$activeTab = $_GET['tab'] ?? 'pending';

// ── Pending products ──────────────────────────────────────────────────────
$pendingProducts = $pdo->query("
    SELECT product_id, name, brand, category, sustainability_score, health_status, created_at
    FROM products
    WHERE status = 'pending'
    ORDER BY created_at DESC
")->fetchAll();

// ── Approved products count + list ───────────────────────────────────────
$approvedCount = $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'approved'")->fetchColumn();

$approvedSearch = trim($_GET['asearch'] ?? '');
$approvedWhere  = "status = 'approved'";
$approvedParams = [];
if ($approvedSearch !== '') {
    $approvedWhere  .= " AND (name LIKE ? OR brand LIKE ? OR category LIKE ?)";
    $approvedParams  = ["%$approvedSearch%", "%$approvedSearch%", "%$approvedSearch%"];
}
$approvedProducts = $pdo->prepare("
    SELECT product_id, name, brand, category, sustainability_score, health_status, created_at
    FROM products WHERE $approvedWhere ORDER BY updated_at DESC LIMIT 20
");
$approvedProducts->execute($approvedParams);
$approvedProducts = $approvedProducts->fetchAll();

// ── Flagged products ──────────────────────────────────────────────────────
$flaggedProducts = $pdo->query("
    SELECT p.product_id, p.name, p.brand, p.sustainability_score, p.health_status,
           p.warning_flags,
           GROUP_CONCAT(DISTINCT hf.harmful_chemicals ORDER BY hf.id SEPARATOR ', ') AS chemicals,
           GROUP_CONCAT(DISTINCT hf.allergens ORDER BY hf.id SEPARATOR ', ') AS allergens
    FROM products p
    LEFT JOIN health_flags hf ON hf.product_id = p.product_id
    WHERE p.health_status = 'harmful' OR p.sustainability_score < 20
    GROUP BY p.product_id
    ORDER BY p.sustainability_score ASC
")->fetchAll();

function scoreColor($score) {
    if ($score >= 60) return 'var(--green)';
    if ($score >= 35) return 'var(--amber)';
    return 'var(--red)';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Product Oversight – Basira Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../styles.css">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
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
    <a href="Adminproduct.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2zM16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>Product Oversight</a>
   
    <a href="admin-knowledge.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/></svg>Knowledge Base</a>
   
    <a href="Adminanalytics.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Analytics &amp; Reports</a>
  </nav>
 <div class="sidebar-footer">
    <div class="sidebar-user">
    <div class="avatar" style="background:var(--rose-bg);color:var(--rose)">
<?php
$name = $_SESSION['admin_name'] ?? 'Admin';
$words = explode(' ', $name);
$initials = '';

foreach ($words as $w) {
    $initials .= strtoupper(substr($w, 0, 1));
    if (strlen($initials) >= 2) break;
}

echo htmlspecialchars($initials);
?>
</div>
      <div>
       <div style="font-size:0.8rem;color:var(--fg);font-weight:500">
    <?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?>
</div>
        <div style="font-size:0.72rem;color:var(--fg3)">System Administrator</div>
      </div>
    </div>
  </div>
</aside>

<div class="main">
  <header class="topbar">
    <span class="topbar-title">Product Oversight</span>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="themeToggle">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
    </div>
  </header>

  <div class="page-content">
    <div class="tabs">
      <a href="?tab=pending" class="tab <?= $activeTab === 'pending' ? 'active' : '' ?>">
        Pending (<?= count($pendingProducts) ?>)
      </a>
      <a href="?tab=approved" class="tab <?= $activeTab === 'approved' ? 'active' : '' ?>">
        Approved (<?= number_format($approvedCount) ?>)
      </a>
      <a href="?tab=flagged" class="tab <?= $activeTab === 'flagged' ? 'active' : '' ?>">
        Flagged (<?= count($flaggedProducts) ?>)
      </a>
    </div>

    <!-- ── PENDING TAB ─────────────────────────────────────────────────── -->
    <?php if ($activeTab === 'pending'): ?>
    <div class="card">
      <?php if (empty($pendingProducts)): ?>
        <div style="padding:2rem;text-align:center;color:var(--fg3)">✓ No pending products. All caught up!</div>
      <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Product</th>
              <th>Brand</th>
              <th>Category</th>
              <th>Submitted</th>
              <th>Sustainability</th>
              <th>Health</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pendingProducts as $p):
              $score = (int)$p['sustainability_score'];
              $hBadge = strtolower($p['health_status'] ?? 'caution') === 'safe' ? 'badge-green'
                      : (strtolower($p['health_status'] ?? '') === 'harmful' ? 'badge-red' : 'badge-amber');
            ?>
            <tr>
              <td><div style="font-weight:500;color:var(--fg)"><?= htmlspecialchars($p['name']) ?></div></td>
              <td class="text-muted"><?= htmlspecialchars($p['brand'] ?? '—') ?></td>
              <td><span class="badge badge-gray"><?= htmlspecialchars($p['category'] ?? '—') ?></span></td>
              <td class="text-muted"><?= $p['created_at'] ? date('M j, Y', strtotime($p['created_at'])) : '—' ?></td>
              <td><span style="color:<?= scoreColor($score) ?>;font-weight:600"><?= $score ?></span></td>
              <td><span class="badge <?= $hBadge ?>"><?= htmlspecialchars(ucfirst($p['health_status'] ?? 'caution')) ?></span></td>
              <td>
                <div style="display:flex;gap:0.375rem">
                  <form method="POST" style="display:inline">
                    <input type="hidden" name="product_id" value="<?= $p['product_id'] ?>">
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="tab" value="pending">
                    <button type="submit" class="btn btn-ghost fs-xs" style="color:var(--green)">✓ Approve</button>
                  </form>
                  <form method="POST" style="display:inline">
                    <input type="hidden" name="product_id" value="<?= $p['product_id'] ?>">
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="tab" value="pending">
                    <button type="submit" class="btn btn-ghost fs-xs" style="color:var(--red)">✗ Reject</button>
                  </form>
                 
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- ── APPROVED TAB ────────────────────────────────────────────────── -->
    <?php elseif ($activeTab === 'approved'): ?>
    <div class="card">
      <div style="margin-bottom:1rem">
        <form method="GET" style="display:flex;gap:0.75rem">
          <input type="hidden" name="tab" value="approved">
          <div class="search-bar" style="flex:1;min-width:200px">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            <input type="text" name="asearch" placeholder="Search approved products…" value="<?= htmlspecialchars($approvedSearch) ?>">
          </div>
          <button type="submit" class="btn btn-outline">Search</button>
          <?php if ($approvedSearch): ?><a href="?tab=approved" class="btn btn-ghost">Clear</a><?php endif; ?>
        </form>
      </div>
      <?php if (empty($approvedProducts)): ?>
        <div style="padding:2rem;text-align:center;color:var(--fg3)">No products found.</div>
      <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Product</th><th>Brand</th><th>Category</th><th>Sustainability</th><th>Health</th><th>Added</th><th>Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($approvedProducts as $p):
              $score  = (int)$p['sustainability_score'];
              $hBadge = strtolower($p['health_status'] ?? 'caution') === 'safe' ? 'badge-green'
                      : (strtolower($p['health_status'] ?? '') === 'harmful' ? 'badge-red' : 'badge-amber');
            ?>
            <tr>
              <td><div style="font-weight:500;color:var(--fg)"><?= htmlspecialchars($p['name']) ?></div></td>
              <td class="text-muted"><?= htmlspecialchars($p['brand'] ?? '—') ?></td>
              <td><span class="badge badge-gray"><?= htmlspecialchars($p['category'] ?? '—') ?></span></td>
              <td><span style="color:<?= scoreColor($score) ?>;font-weight:600"><?= $score ?></span></td>
              <td><span class="badge <?= $hBadge ?>"><?= htmlspecialchars(ucfirst($p['health_status'] ?? 'caution')) ?></span></td>
              <td class="text-muted"><?= $p['created_at'] ? date('M j, Y', strtotime($p['created_at'])) : '—' ?></td>
              <td>
                <form method="POST" style="display:inline" onsubmit="return confirm('Remove this product from the database?')">
                  <input type="hidden" name="product_id" value="<?= $p['product_id'] ?>">
                  <input type="hidden" name="action" value="remove">
                  <input type="hidden" name="tab" value="approved">
                  <button type="submit" class="btn btn-danger" style="font-size:0.75rem;padding:0.25rem 0.6rem">Remove</button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (!$approvedSearch): ?>
        <p class="text-muted fs-sm" style="margin-top:0.75rem;padding-top:0.75rem;border-top:1px solid var(--border)">
          Showing latest 20 of <?= number_format($approvedCount) ?> approved products. Use search to find specific ones.
        </p>
      <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- ── FLAGGED TAB ─────────────────────────────────────────────────── -->
    <?php elseif ($activeTab === 'flagged'): ?>
    <div class="card">
      <?php if (empty($flaggedProducts)): ?>
        <div style="padding:2rem;text-align:center;color:var(--fg3)">✓ No flagged products at this time.</div>
      <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Product</th><th>Brand</th><th>Issue</th><th>Score</th><th>Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($flaggedProducts as $p):
              $score    = (int)$p['sustainability_score'];
              $issue    = '';
              if ($p['chemicals'])   $issue .= $p['chemicals'];
              if ($p['allergens'])   $issue .= ($issue ? ' · ' : '') . 'Allergens: ' . $p['allergens'];
              if ($p['warning_flags']) $issue .= ($issue ? ' · ' : '') . $p['warning_flags'];
              if (!$issue)           $issue = strtolower($p['health_status'] ?? '') === 'harmful' ? 'Harmful ingredients' : 'Low sustainability score';
            ?>
            <tr>
              <td><div style="font-weight:500;color:var(--fg)"><?= htmlspecialchars($p['name']) ?></div></td>
              <td class="text-muted"><?= htmlspecialchars($p['brand'] ?? '—') ?></td>
              <td><span class="badge badge-red" style="white-space:normal;word-break:break-word;max-width:220px"><?= htmlspecialchars($issue) ?></span></td>
              <td><span style="color:var(--red);font-weight:700"><?= $score ?></span></td>
              <td>
                <form method="POST" style="display:inline" onsubmit="return confirm('Permanently remove this product?')">
                  <input type="hidden" name="product_id" value="<?= $p['product_id'] ?>">
                  <input type="hidden" name="action" value="remove">
                  <input type="hidden" name="tab" value="flagged">
                  <button type="submit" class="btn btn-danger" style="font-size:0.75rem;padding:0.25rem 0.6rem">Remove</button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

  </div><!-- /page-content -->
</div><!-- /main -->

<script src="../js/app.js"></script>
<script>
document.getElementById('themeToggle')?.addEventListener('click', function() {
  const isLight = document.documentElement.classList.toggle('light');
  localStorage.setItem('basira-theme', isLight ? 'light' : 'dark');
});
</script>
</body>
</html>