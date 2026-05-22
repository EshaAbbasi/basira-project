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

// ── Handle Form Submissions ──────────────────────────────────────────────
$successMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action'] ?? '';
    $productId = (int)($_POST['product_id'] ?? 0);

    if ($productId > 0) {
        if ($action === 'approve') {
            $pdo->prepare("UPDATE products SET status = 'approved' WHERE product_id = ?")->execute([$productId]);
            $successMessage = 'Product approved successfully!';
        } elseif ($action === 'reject') {
            $pdo->prepare("UPDATE products SET status = 'rejected' WHERE product_id = ?")->execute([$productId]);
            $successMessage = 'Product rejected successfully!';
        }
    }
}

// ── Dashboard statistics ─────────────────────────────────────────────────
try { $totalUsers    = $pdo->query("SELECT COUNT(*) as count FROM users")->fetch()['count'] ?? 0; } catch(PDOException $e) { $totalUsers = 0; }
try { $usersThisWeek = $pdo->query("SELECT COUNT(*) as count FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch()['count'] ?? 0; } catch(PDOException $e) { $usersThisWeek = 0; }
try { $totalProducts = $pdo->query("SELECT COUNT(*) as count FROM products")->fetch()['count'] ?? 0; } catch(PDOException $e) { $totalProducts = 0; }
try { $productsMonth = $pdo->query("SELECT COUNT(*) as count FROM products WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch()['count'] ?? 0; } catch(PDOException $e) { $productsMonth = 0; }
try { $flaggedCount  = $pdo->query("SELECT COUNT(*) as count FROM products WHERE health_status = 'harmful' OR sustainability_score < 20")->fetch()['count'] ?? 0; } catch(PDOException $e) { $flaggedCount = 0; }
try { $retailerCount = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'retailer'")->fetch()['count'] ?? 0; } catch(PDOException $e) { $retailerCount = 0; }
try { $scansToday    = $pdo->query("SELECT COUNT(*) as count FROM scans WHERE DATE(created_at) = CURDATE()")->fetch()['count'] ?? 0; } catch(PDOException $e) { $scansToday = 0; }
try { $pendingCount  = $pdo->query("SELECT COUNT(*) as count FROM products WHERE status = 'pending'")->fetch()['count'] ?? 0; } catch(PDOException $e) { $pendingCount = 0; }

// ── Pending products ──────────────────────────────────────────────────────
try {
    $pendingProducts = $pdo->query("
        SELECT product_id, name, brand, category, created_at FROM products
        WHERE status = 'pending'
        ORDER BY created_at DESC LIMIT 5
    ")->fetchAll();
} catch(PDOException $e) { $pendingProducts = []; }

// ── Recent activity ───────────────────────────────────────────────────────
$recentActivity = [];

try {
    $newUsers = $pdo->query("SELECT name, email, created_at FROM users ORDER BY created_at DESC LIMIT 3")->fetchAll();
    foreach ($newUsers as $u) {
        $recentActivity[] = [
            'type'    => 'INFO',
            'badge'   => 'badge-green',
            'message' => 'New user registration: ' . htmlspecialchars($u['email']),
            'time'    => $u['created_at'],
        ];
    }
} catch(PDOException $e) {}

try {
    $flaggedProducts = $pdo->query("
        SELECT name, health_status, sustainability_score, updated_at FROM products
        WHERE health_status = 'harmful' OR sustainability_score < 20
        ORDER BY updated_at DESC LIMIT 3
    ")->fetchAll();
    foreach ($flaggedProducts as $p) {
        $recentActivity[] = [
            'type'    => 'ALERT',
            'badge'   => 'badge-red',
            'message' => 'Product scored low: "' . htmlspecialchars($p['name']) . '" (score: ' . $p['sustainability_score'] . ')',
            'time'    => $p['updated_at'],
        ];
    }
} catch(PDOException $e) {}

function timeAgo($datetime) {
    if (!$datetime) return 'N/A';
    $diff = time() - strtotime($datetime);
    if ($diff < 60)     return $diff . ' sec ago';
    if ($diff < 3600)   return floor($diff/60) . ' min ago';
    if ($diff < 86400)  return floor($diff/3600) . ' hr ago';
    if ($diff < 172800) return 'Yesterday';
    return date('M j, Y', strtotime($datetime));
}

// Get admin name for sidebar
$adminName = $_SESSION['admin_name'] ?? $_SESSION['user_name'] ?? 'Admin';
$words     = explode(' ', $adminName);
$initials  = '';
foreach ($words as $w) {
    $initials .= strtoupper(substr($w, 0, 1));
    if (strlen($initials) >= 2) break;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard – Basira</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  #logoutOverlay {
    display: none; position: fixed; inset: 0; z-index: 9999;
    background: rgba(0,0,0,0.5); align-items: center; justify-content: center;
  }
  #logoutOverlay.active { display: flex; }
  .logout-modal {
    background: var(--background, #fff); border: 1px solid var(--border, #e2e8f0);
    border-radius: 14px; padding: 2rem 1.75rem 1.75rem; width: 100%; max-width: 360px;
    margin: 1rem; text-align: center; box-shadow: 0 20px 60px rgba(0,0,0,0.25);
    animation: modalIn 0.18s ease;
  }
  @keyframes modalIn {
    from { opacity:0; transform:scale(0.96) translateY(6px); }
    to   { opacity:1; transform:scale(1) translateY(0); }
  }
  .logout-modal-icon {
    width:52px; height:52px; border-radius:50%; background:var(--muted,#f1f5f9);
    display:flex; align-items:center; justify-content:center; margin:0 auto 1.1rem;
  }
  .logout-modal h3 { margin:0 0 0.45rem; font-size:1.05rem; font-weight:600; color:var(--foreground); }
  .logout-modal p  { margin:0 0 1.5rem; font-size:0.85rem; color:var(--muted-foreground); line-height:1.5; }
  .logout-modal-actions { display:flex; gap:0.6rem; }
  .logout-modal-actions .btn { flex:1; justify-content:center; }
</style>
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-logo"><img src="<?= basePath('/images/basira-logo.png') ?>" alt="Basira"></div>
  <nav class="sidebar-nav">
    <div class="sidebar-section"></div>
    <a href="Admindashboard.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
    <a href="Adminuser.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>User Management</a>
    <a href="Adminproduct.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2zM16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>Product Oversight</a>
    <a href="admin-knowledge.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/></svg>Knowledge Base</a>
    <a href="Adminanalytics.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Analytics &amp; Reports</a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <button class="avatar" id="avatarLogoutBtn" title="Sign out"
              style="background:var(--rose-bg);color:var(--rose);border:none;cursor:pointer;padding:0;font:inherit;">
        <?= htmlspecialchars($initials) ?>
      </button>
      <div>
        <div style="font-size:0.8rem;color:var(--fg);font-weight:500"><?= htmlspecialchars($adminName) ?></div>
        <div style="font-size:0.72rem;color:var(--fg3)">System Administrator</div>
      </div>
    </div>
  </div>
</aside>

<div class="main">
  <header class="topbar">
    <span class="topbar-title">Admin Dashboard</span>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="logoutBtn" title="Sign out"
              style="display:inline-flex;align-items:center;gap:0.4rem;">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
          <polyline points="16 17 21 12 16 7"/>
          <line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
        Sign out
      </button>
      <button class="btn btn-ghost" id="themeToggle">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
      <?php if ($pendingCount > 0): ?>
        <span class="badge badge-rose"><?= $pendingCount ?> Pending Approval<?= $pendingCount != 1 ? 's' : '' ?></span>
      <?php endif; ?>
    </div>
  </header>

  <div class="page-content">
    <?php if ($successMessage): ?>
      <div style="padding:1rem;margin-bottom:1rem;background:var(--green);color:white;border-radius:var(--radius);font-weight:500">
        ✓ <?= htmlspecialchars($successMessage) ?>
      </div>
    <?php endif; ?>

    <div class="mb-6">
      <h1 style="font-size:1.375rem;font-weight:600;margin-bottom:0.25rem">System Overview</h1>
      <p class="text-muted">Monitor users, products, and system activity.</p>
    </div>

    <div class="stat-grid">
      <div class="stat-card">
        <div class="stat-label">Total Users</div>
        <div class="stat-value"><?= number_format($totalUsers) ?></div>
        <div class="stat-sub">+<?= $usersThisWeek ?> this week</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Products in DB</div>
        <div class="stat-value"><?= number_format($totalProducts) ?></div>
        <div class="stat-sub">+<?= $productsMonth ?> this month</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Pending Review</div>
        <div class="stat-value text-amber"><?= $pendingCount ?></div>
        <div class="stat-sub">awaiting approval</div>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <span class="card-title">Pending Product Approvals</span>
        <a href="Adminproduct.php" class="btn btn-ghost fs-xs">View all →</a>
      </div>
      <?php if (empty($pendingProducts)): ?>
        <p class="text-muted" style="padding:1rem 0">No pending approvals.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:0.75rem">
          <?php foreach ($pendingProducts as $p): ?>
          <div style="display:flex;justify-content:space-between;align-items:center;padding:0.625rem;background:var(--bg2);border-radius:var(--radius)">
            <div>
              <div style="font-size:0.875rem;font-weight:500"><?= htmlspecialchars($p['name']) ?></div>
              <div class="fs-xs text-muted"><?= htmlspecialchars($p['brand'] ?? '—') ?> · <?= htmlspecialchars($p['category'] ?? '—') ?></div>
            </div>
            <div style="display:flex;gap:0.375rem">
              <form method="POST" style="display:inline">
                <input type="hidden" name="product_id" value="<?= $p['product_id'] ?>">
                <input type="hidden" name="action" value="approve">
                <button type="submit" class="btn btn-ghost" style="font-size:0.75rem;color:var(--green);padding:0.25rem 0.5rem">✓ Approve</button>
              </form>
              <form method="POST" style="display:inline">
                <input type="hidden" name="product_id" value="<?= $p['product_id'] ?>">
                <input type="hidden" name="action" value="reject">
                <button type="submit" class="btn btn-ghost" style="font-size:0.75rem;color:var(--red);padding:0.25rem 0.5rem">✗ Reject</button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-header">
        <span class="card-title">Recent System Activity</span>
        <a href="Adminuser.php" class="btn btn-ghost fs-xs">View all users →</a>
      </div>
      <div style="display:flex;flex-direction:column;gap:0.625rem">
        <?php if (empty($recentActivity)): ?>
          <p class="text-muted">No recent activity.</p>
        <?php else: ?>
          <?php foreach ($recentActivity as $act): ?>
            <div style="display:flex;gap:0.75rem;align-items:flex-start">
              <span class="badge <?= $act['badge'] ?? '' ?>" style="margin-top:0.125rem;flex-shrink:0">
                <?= $act['type'] ?? '' ?>
              </span>
              <div>
                <div class="fs-sm"><?= $act['message'] ?? '' ?></div>
                <div class="fs-xs text-muted"><?= !empty($act['time']) ? timeAgo($act['time']) : '' ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="card" style="margin-top:1.25rem">
      <div class="card-header"><span class="card-title">Quick Actions</span></div>
      <div style="display:flex;gap:0.75rem;flex-wrap:wrap">
        <a href="Adminuser.php" class="btn btn-outline">👥 Manage Users</a>
        <a href="Adminproduct.php" class="btn btn-outline">📦 Review Products</a>
        <a href="admin-knowledge.php" class="btn btn-outline">🧠 Update Knowledge Base</a>
        <a href="Adminanalytics.php" class="btn btn-outline">📊 View Analytics</a>
      </div>
    </div>

  </div>
</div>

<div id="logoutOverlay" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
  <div class="logout-modal">
    <div class="logout-modal-icon">
      <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="color:var(--foreground)">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
        <polyline points="16 17 21 12 16 7"/>
        <line x1="21" y1="12" x2="9" y2="12"/>
      </svg>
    </div>
    <h3 id="logoutModalTitle">Sign out of Basira?</h3>
    <p>You'll need to sign in again to access your account.</p>
    <div class="logout-modal-actions">
      <button id="logoutCancel" class="btn btn-ghost">Cancel</button>
      <a href="logout.php" class="btn btn-primary" style="text-align:center;text-decoration:none;">Sign out</a>
    </div>
  </div>
</div>

<script src="<?= basePath('/js/app.js') ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
  document.getElementById('themeToggle')?.addEventListener('click', function() {
    var isLight = document.documentElement.classList.toggle('light');
    localStorage.setItem('basira-theme', isLight ? 'light' : 'dark');
  });

  var overlay = document.getElementById('logoutOverlay');
  function showLogout(e) { if (e) e.preventDefault(); overlay.classList.add('active'); document.getElementById('logoutCancel').focus(); }
  function hideLogout()  { overlay.classList.remove('active'); }
  document.getElementById('logoutBtn')?.addEventListener('click', showLogout);
  document.getElementById('avatarLogoutBtn')?.addEventListener('click', showLogout);
  document.getElementById('logoutCancel')?.addEventListener('click', hideLogout);
  overlay?.addEventListener('click', function(e){ if (e.target === overlay) hideLogout(); });
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && overlay.classList.contains('active')) hideLogout(); });

  document.querySelectorAll('form').forEach(function(form) {
    form.addEventListener('submit', function(e) {
      e.preventDefault();
      var action = this.querySelector('input[name="action"]').value;
      var self = this;
      Swal.fire({
        title: action === 'approve' ? 'Approve Product?' : 'Reject Product?',
        text: action === 'approve' ? 'Are you sure you want to approve this product?' : 'Are you sure you want to reject this product?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: action === 'approve' ? '#22c55e' : '#ef4444',
        cancelButtonColor: '#6b7280',
        confirmButtonText: action === 'approve' ? 'Yes, Approve!' : 'Yes, Reject!',
        cancelButtonText: 'Cancel'
      }).then(function(result) {
        if (result.isConfirmed) { self.submit(); }
      });
    });
  });
</script>
</body>
</html>