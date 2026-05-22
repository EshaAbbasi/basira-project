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

// ── Handle Actions ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = (int)($_POST['user_id'] ?? 0);
    $role   = $_POST['role'] ?? '';

    if ($userId > 0) {
        if ($action === 'suspend') {
            $pdo->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([$userId]);
        } elseif ($action === 'activate') {
            $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$userId]);
        } elseif ($action === 'delete') {
            // ── FIX: Delete from correct table based on role ──
            if ($role === 'admin') {
                $pdo->prepare("DELETE FROM admins WHERE id = ?")->execute([$userId]);
            } else {
                $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
            }
        }
    }
    header('Location: Adminuser.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : ''));
    exit;
}

// ── Filters ────────────────────────────────────────────────────────────────
$search     = trim($_GET['search'] ?? '');
$roleFilter = $_GET['role'] ?? '';
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 10;
$offset     = ($page - 1) * $perPage;

$userWhere  = [];
$adminWhere = [];
$params     = [];

// Search
if ($search !== '') {
    $userWhere[]  = "(u.name LIKE ? OR u.email LIKE ?)";
    $adminWhere[] = "(a.full_name LIKE ? OR a.email LIKE ?)";

    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

// Role filter
if ($roleFilter === 'consumer') {
    $userWhere[]  = "u.role = 'consumer'";
    $adminWhere[] = "0=1";
}

if ($roleFilter === 'admin') {
    $adminWhere[] = "1=1";
    $userWhere[]  = "0=1";
}

$userWhereSQL  = $userWhere  ? 'WHERE ' . implode(' AND ', $userWhere) : '';
$adminWhereSQL = $adminWhere ? 'WHERE ' . implode(' AND ', $adminWhere) : '';

// Count total
$countSql = "
    SELECT COUNT(*) FROM (
        SELECT u.id
        FROM users u
        $userWhereSQL

        UNION ALL

        SELECT a.id
        FROM admins a
        $adminWhereSQL
    ) AS total
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows  = $countStmt->fetchColumn();
$totalPages = max(1, ceil($totalRows / $perPage));

// Fetch users + admins
$sql = "
    SELECT
        u.id,
        CONVERT(u.name USING utf8mb4) COLLATE utf8mb4_general_ci AS name,
        CONVERT(u.email USING utf8mb4) COLLATE utf8mb4_general_ci AS email,
        CONVERT(u.role USING utf8mb4) COLLATE utf8mb4_general_ci AS role,
        COALESCE(u.created_at, NOW()) AS created_at
    FROM users u
    $userWhereSQL

    UNION ALL

    SELECT
        a.id,
        CONVERT(a.full_name USING utf8mb4) COLLATE utf8mb4_general_ci AS name,
        CONVERT(a.email USING utf8mb4) COLLATE utf8mb4_general_ci AS email,
        'admin' COLLATE utf8mb4_general_ci AS role,
        COALESCE(a.created_at, NOW()) AS created_at
    FROM admins a
    $adminWhereSQL

    ORDER BY created_at DESC
    LIMIT $perPage OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// ── FIX: Fetch real admin name from DB if session key missing ──
if (empty($_SESSION['admin_name']) && !empty($_SESSION['admin_id'])) {
    $adminRow = $pdo->prepare("SELECT full_name FROM admins WHERE id = ?");
    $adminRow->execute([$_SESSION['admin_id']]);
    $fetched = $adminRow->fetchColumn();
    if ($fetched) {
        $_SESSION['admin_name'] = $fetched;
    }
}

function timeAgo($datetime) {
    if (!$datetime) return 'N/A';
    $diff = time() - strtotime($datetime);
    if ($diff < 60)    return $diff . 's ago';
    if ($diff < 3600)  return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    return date('M j, Y', strtotime($datetime));
}

function statusBadge($status) {
    $s = strtolower($status ?? 'active');
    if ($s === 'suspended') return '<span class="badge badge-amber">Suspended</span>';
    return '<span class="badge badge-green">Active</span>';
}

function roleBadge($role) {
    if ($role === 'retailer') return '<span class="badge badge-amber">Retailer</span>';
    if ($role === 'admin')    return '<span class="badge badge-red">Admin</span>';
    return '<span class="badge badge-gray">Consumer</span>';
}

function buildQuery($extra = []) {
    $params = array_merge($_GET, $extra);
    unset($params['page']);
    return http_build_query(array_filter($params));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>User Management – Basira Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../styles.css">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  /* ── Delete Confirmation Modal ── */
  .delete-modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.55);
    z-index: 9999;
    align-items: center;
    justify-content: center;
  }
  .delete-modal-overlay.active {
    display: flex;
  }
  .delete-modal-box {
    background: #fff;
    border-radius: 1.25rem;
    padding: 2.5rem 2rem 2rem;
    max-width: 420px;
    width: 92%;
    text-align: center;
    box-shadow: 0 24px 64px rgba(0,0,0,0.25);
    animation: modalIn 0.18s ease;
  }
  @keyframes modalIn {
    from { transform: scale(0.92); opacity: 0; }
    to   { transform: scale(1);    opacity: 1; }
  }
  .delete-modal-icon {
    width: 68px;
    height: 68px;
    border-radius: 50%;
    border: 3px solid #f59e0b;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 1.5rem;
  }
  .delete-modal-icon span {
    font-size: 2rem;
    font-weight: 700;
    color: #f59e0b;
    line-height: 1;
  }
  .delete-modal-box h2 {
    margin: 0 0 0.5rem;
    font-size: 1.3rem;
    font-weight: 700;
    color: #111;
  }
  .delete-modal-box p {
    margin: 0 0 2rem;
    color: #6b7280;
    font-size: 0.92rem;
    line-height: 1.5;
  }
  .delete-modal-actions {
    display: flex;
    gap: 0.75rem;
    justify-content: center;
  }
  .btn-confirm-delete {
    background: #22c55e;
    color: #fff;
    border: none;
    border-radius: 0.5rem;
    padding: 0.65rem 1.6rem;
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    transition: background 0.15s;
  }
  .btn-confirm-delete:hover { background: #16a34a; }
  .btn-cancel-delete {
    background: #6b7280;
    color: #fff;
    border: none;
    border-radius: 0.5rem;
    padding: 0.65rem 1.6rem;
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    transition: background 0.15s;
  }
  .btn-cancel-delete:hover { background: #4b5563; }
</style>
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-logo"><img src="../../images/basira-logo.png" alt="Basira"></div>
  <nav class="sidebar-nav">
    <div class="sidebar-section"></div>
    <a href="Admindashboard.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
    <a href="Adminuser.php" class="nav-link active">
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
      <div class="avatar" style="background:var(--rose-bg);color:var(--rose)">
        <?php
          $name    = $_SESSION['admin_name'] ?? 'Admin';
          $words   = explode(' ', trim($name));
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
    <span class="topbar-title">User Management</span>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="themeToggle">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
    </div>
  </header>

  <div class="page-content">
    <!-- Filter bar -->
    <form method="GET" style="display:flex;gap:0.75rem;margin-bottom:1.25rem;flex-wrap:wrap">
      <div class="search-bar" style="flex:1;min-width:200px">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
        <input type="text" name="search" placeholder="Search users by name or email…" value="<?= htmlspecialchars($search) ?>">
      </div>
      <select name="role" class="form-input" style="width:auto;min-width:130px" onchange="this.form.submit()">
        <option value="">All Roles</option>
        <option value="consumer" <?= $roleFilter === 'consumer' ? 'selected' : '' ?>>Consumer</option>
        <option value="admin"    <?= $roleFilter === 'admin'    ? 'selected' : '' ?>>Admin</option>
      </select>
      <button type="submit" class="btn btn-outline">Search</button>
      <?php if ($search || $roleFilter): ?>
        <a href="Adminuser.php" class="btn btn-ghost">Clear</a>
      <?php endif; ?>
    </form>

    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>User</th>
              <th>Role</th>
              <th>Joined</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($users)): ?>
            <tr><td colspan="4" style="text-align:center;color:var(--fg3);padding:2rem">No users found.</td></tr>
            <?php else: ?>
            <?php foreach ($users as $u): ?>
            <tr>
              <td>
                <div style="font-weight:500;color:var(--fg)"><?= htmlspecialchars($u['name']) ?></div>
                <div class="fs-xs text-muted"><?= htmlspecialchars($u['email']) ?></div>
              </td>
              <td><?= roleBadge($u['role']) ?></td>
              <td class="text-muted"><?= $u['created_at'] ? date('M j, Y', strtotime($u['created_at'])) : '—' ?></td>
              <td>
                <div style="display:flex;gap:0.375rem">
                  <a href="#" class="btn btn-outline" style="font-size:0.75rem;padding:0.25rem 0.5rem">View</a>
                  <!-- ── FIX: pass role so JS can send it to the form ── -->
                  <button
                    type="button"
                    class="btn btn-ghost"
                    style="font-size:0.75rem;color:var(--green);padding:0.25rem 0.5rem"
                    onclick="openDeleteModal(<?= $u['id'] ?>, '<?= htmlspecialchars(addslashes($u['name'])) ?>', '<?= htmlspecialchars($u['role']) ?>')">
                    ✓ Delete
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border)">
        <span class="text-muted fs-sm">
          Showing <?= $totalRows > 0 ? $offset + 1 : 0 ?>–<?= min($offset + $perPage, $totalRows) ?> of <?= number_format($totalRows) ?> users
        </span>
        <div style="display:flex;gap:0.375rem;flex-wrap:wrap">
          <?php if ($page > 1): ?>
            <a href="?<?= buildQuery() ?>&page=<?= $page - 1 ?>" class="btn btn-outline" style="font-size:0.8rem;padding:0.3rem 0.6rem">← Prev</a>
          <?php endif; ?>
          <?php
          $startPage = max(1, $page - 2);
          $endPage   = min($totalPages, $page + 2);
          for ($p = $startPage; $p <= $endPage; $p++): ?>
            <a href="?<?= buildQuery() ?>&page=<?= $p ?>"
               class="btn <?= $p === $page ? 'btn-primary' : 'btn-outline' ?>"
               style="font-size:0.8rem;padding:0.3rem 0.6rem"><?= $p ?></a>
          <?php endfor; ?>
          <?php if ($page < $totalPages): ?>
            <a href="?<?= buildQuery() ?>&page=<?= $page + 1 ?>" class="btn btn-outline" style="font-size:0.8rem;padding:0.3rem 0.6rem">Next →</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ── Delete Confirmation Modal ── -->
<div class="delete-modal-overlay" id="deleteModal">
  <div class="delete-modal-box">
    <div class="delete-modal-icon">
      <span>!</span>
    </div>
    <h2>Delete User?</h2>
    <p>Are you sure you want to delete <strong id="deleteUserName"></strong>?</p>
    <div class="delete-modal-actions">
      <button class="btn-confirm-delete" id="confirmDeleteBtn">Yes, Delete!</button>
      <button class="btn-cancel-delete" onclick="closeDeleteModal()">Cancel</button>
    </div>
  </div>
</div>

<!-- Single reusable delete form -->
<form id="deleteForm" method="POST" style="display:none">
  <input type="hidden" name="action"  value="delete">
  <input type="hidden" name="user_id" id="deleteUserId">
  <!-- ── FIX: role field so PHP knows which table to delete from ── -->
  <input type="hidden" name="role"    id="deleteUserRole">
</form>

<script src="../js/app.js"></script>
<script>
document.getElementById('themeToggle')?.addEventListener('click', function() {
  const isLight = document.documentElement.classList.toggle('light');
  localStorage.setItem('basira-theme', isLight ? 'light' : 'dark');
});

// ── FIX: accept role as third argument ──
function openDeleteModal(userId, userName, userRole) {
  document.getElementById('deleteUserId').value   = userId;
  document.getElementById('deleteUserName').textContent = userName;
  document.getElementById('deleteUserRole').value = userRole;
  document.getElementById('deleteModal').classList.add('active');
}

function closeDeleteModal() {
  document.getElementById('deleteModal').classList.remove('active');
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function () {
  document.getElementById('deleteForm').submit();
});

// Close on backdrop click
document.getElementById('deleteModal').addEventListener('click', function (e) {
  if (e.target === this) closeDeleteModal();
});
</script>
</body>
</html>