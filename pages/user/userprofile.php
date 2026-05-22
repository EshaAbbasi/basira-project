<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';


$pdo = getDb();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

$pdo->prepare("INSERT IGNORE INTO user_profiles (user_id) VALUES (?)")->execute([$userId]);

$flash  = ['type' => '', 'message' => ''];
$errors = [];

// ── POST handler ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $action = $_POST['action'] ?? 'save';

    if ($action === 'save') {
        $name      = trim($_POST['name'] ?? '');
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name'] ?? '');
        $age       = ($_POST['age'] ?? '') === '' ? null : (int) $_POST['age'];
        $interest  = ($_POST['sustainability_interest_level'] ?? '') === '' ? null : (int) $_POST['sustainability_interest_level'];

        if ($name === '')                                              { $errors['name']     = 'Name is required.'; }
        if ($age !== null && ($age < 0 || $age > 130))                { $errors['age']      = 'Age must be between 0 and 130.'; }
        if ($interest !== null && ($interest < 0 || $interest > 100)) { $errors['sustainability_interest_level'] = 'Must be 0–100.'; }

        if (!$errors) {
            try {
                $pdo->prepare("
                    UPDATE users
                    SET name = ?, first_name = ?, last_name = ?, age = ?,
                        sustainability_interest_level = ?, updated_at = NOW()
                    WHERE id = ?
                ")->execute([$name, $firstName ?: null, $lastName ?: null, $age, $interest, $userId]);

                if ($interest !== null) {
                    $pdo->prepare("UPDATE user_profiles SET sustainability_interest = ? WHERE user_id = ?")
                        ->execute([$interest, $userId]);
                }

                $flash = ['type' => 'success', 'message' => 'Profile saved.'];
            } catch (PDOException $e) {
                $flash = ['type' => 'error', 'message' => 'Save failed: ' . $e->getMessage()];
            }
        }

    } elseif ($action === 'add_allergen') {
        $val = trim($_POST['allergen'] ?? '');
        if ($val !== '' && strlen($val) <= 100) {
            $pdo->prepare("INSERT INTO user_allergens (user_id, allergen, created_at) VALUES (?, ?, NOW())")->execute([$userId, $val]);
            $flash = ['type' => 'success', 'message' => "Added allergen: $val"];
        }
    } elseif ($action === 'remove_allergen') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM user_allergens WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
            $flash = ['type' => 'success', 'message' => 'Allergen removed.'];
        }
    } elseif ($action === 'add_condition') {
        $val = trim($_POST['condition_name'] ?? '');
        if ($val !== '' && strlen($val) <= 150) {
            $pdo->prepare("INSERT INTO user_health_conditions (user_id, condition_name, created_at) VALUES (?, ?, NOW())")->execute([$userId, $val]);
            $flash = ['type' => 'success', 'message' => "Added condition: $val"];
        }
    } elseif ($action === 'remove_condition') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM user_health_conditions WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
            $flash = ['type' => 'success', 'message' => 'Condition removed.'];
        }
    } elseif ($action === 'add_preference') {
        $val = trim($_POST['preference'] ?? '');
        if ($val !== '' && strlen($val) <= 150) {
            $pdo->prepare("INSERT INTO user_preferences (user_id, preference, created_at) VALUES (?, ?, NOW())")->execute([$userId, $val]);
            $flash = ['type' => 'success', 'message' => "Added preference: $val"];
        }
    } elseif ($action === 'remove_preference') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM user_preferences WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
            $flash = ['type' => 'success', 'message' => 'Preference removed.'];
        }
    }
}

// ── Fetch user ───────────────────────────────────────────────────────────
$userStmt = $pdo->prepare("SELECT id, name, first_name, last_name, email, age, sustainability_interest_level, role, created_at FROM users WHERE id = ?");
$userStmt->execute([$userId]);
$user = $userStmt->fetch();

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$allergensStmt = $pdo->prepare("SELECT id, allergen FROM user_allergens WHERE user_id = ? ORDER BY created_at DESC");
$allergensStmt->execute([$userId]);
$allergens = $allergensStmt->fetchAll();

$conditionsStmt = $pdo->prepare("SELECT id, condition_name FROM user_health_conditions WHERE user_id = ? ORDER BY created_at DESC");
$conditionsStmt->execute([$userId]);
$conditions = $conditionsStmt->fetchAll();

$prefsStmt = $pdo->prepare("SELECT id, preference FROM user_preferences WHERE user_id = ? ORDER BY created_at DESC");
$prefsStmt->execute([$userId]);
$preferences = $prefsStmt->fetchAll();

$userName = trim($user['name'] ?? 'User');
$initials = '';
foreach (explode(' ', $userName) as $w) {
    $initials .= strtoupper(substr($w, 0, 1));
    if (strlen($initials) >= 2) break;
}

function fieldErr(array $errors, string $name): string {
    return isset($errors[$name])
        ? '<p class="form-error">' . htmlspecialchars($errors[$name]) . '</p>'
        : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile – Basira</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  /* ── Profile layout ── */
  .profile-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
  @media (max-width: 768px) { .profile-grid { grid-template-columns: 1fr; } }
  .profile-card { padding: 1.5rem; }
  .profile-card h2 { font-size: 1rem; font-weight: 600; color: var(--foreground); margin-bottom: 1rem; }
  .profile-card .sub { font-size: 0.78rem; color: var(--muted-foreground); margin-bottom: 1rem; margin-top: -0.6rem; }
  .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
  @media (max-width: 600px) { .form-row { grid-template-columns: 1fr; } }
  .form-group { display: flex; flex-direction: column; gap: 0.35rem; margin-bottom: 0.85rem; }
  .form-error { color: var(--destructive); font-size: 0.78rem; margin-top: 0.2rem; }
  .read-only-input { background: var(--muted); color: var(--muted-foreground); cursor: not-allowed; }
  .pill-list { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 0.6rem 0 1rem; }
  .pill { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.32rem 0.7rem; background: var(--muted); border-radius: 9999px; font-size: 0.82rem; color: var(--foreground); }
  .pill button { background: transparent; border: 0; color: var(--muted-foreground); cursor: pointer; padding: 0; font-size: 0.95rem; line-height: 1; }
  .pill button:hover { color: var(--destructive); }
  .pill-empty { color: var(--muted-foreground); font-size: 0.82rem; padding: 0.4rem 0; }
  .add-row { display: flex; gap: 0.5rem; }
  .add-row input { flex: 1; }
  .alert { padding: 0.75rem 1rem; border-radius: var(--radius); margin-bottom: 1.25rem; font-size: 0.88rem; }
  .alert-success { background: #d4edda; color: #2d5e34; }
  .alert-error   { background: #f5d7d2; color: #8a2c1f; }
  .meta-row { display: flex; flex-wrap: wrap; gap: 1.25rem; padding: 0.75rem 0; font-size: 0.8rem; color: var(--muted-foreground); }
  .meta-row strong { color: var(--foreground); font-weight: 500; }

  /* ── Logout modal ── */
  #logoutOverlay {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(0, 0, 0, 0.5);
    align-items: center;
    justify-content: center;
  }
  #logoutOverlay.active { display: flex; }

  .logout-modal {
    background: var(--background, #fff);
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 14px;
    padding: 2rem 1.75rem 1.75rem;
    width: 100%;
    max-width: 360px;
    margin: 1rem;
    text-align: center;
    box-shadow: 0 20px 60px rgba(0,0,0,0.25);
    animation: modalIn 0.18s ease;
  }
  @keyframes modalIn {
    from { opacity: 0; transform: scale(0.96) translateY(6px); }
    to   { opacity: 1; transform: scale(1) translateY(0); }
  }
  .logout-modal-icon {
    width: 52px; height: 52px; border-radius: 50%;
    background: var(--muted, #f1f5f9);
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 1.1rem;
  }
  .logout-modal h3 { margin: 0 0 0.45rem; font-size: 1.05rem; font-weight: 600; color: var(--foreground); }
  .logout-modal p  { margin: 0 0 1.5rem; font-size: 0.85rem; color: var(--muted-foreground); line-height: 1.5; }
  .logout-modal-actions { display: flex; gap: 0.6rem; }
  .logout-modal-actions .btn { flex: 1; justify-content: center; }
</style>
</head>
<body>

<!-- ── Sidebar ─────────────────────────────────────────────────────────── -->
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
    <a href="favourite.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/></svg>Favourites</a>
    <a href="help.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>Help</a>
    <div class="sidebar-section" style="margin-top:0.5rem">Account</div>
    <a href="userprofile.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>Profile</a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <button class="avatar" id="avatarLogoutBtn" title="Sign out"
              style="background:none;border:none;cursor:pointer;padding:0;font:inherit;color:inherit;">
        <?= htmlspecialchars($initials) ?>
      </button>
      <div>
        <div style="font-size:0.8rem;color:var(--foreground);font-weight:500"><?= htmlspecialchars($userName) ?></div>
        <div style="font-size:0.72rem;color:var(--muted-foreground)">Consumer</div>
      </div>
    </div>
  </div>
</aside>

<!-- ── Main ───────────────────────────────────────────────────────────── -->
<div class="main">

  <header class="topbar">
    <span class="topbar-title">My Profile</span>
    <div class="topbar-actions">
      <!-- Sign out button in topbar -->
      <button class="btn btn-ghost" id="logoutBtn" title="Sign out"
              style="display:inline-flex;align-items:center;gap:0.4rem;">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
          <polyline points="16 17 21 12 16 7"/>
          <line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
        Sign out
      </button>
      <button class="btn btn-ghost" id="themeToggle" title="Toggle theme">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <circle cx="12" cy="12" r="5"/>
          <path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/>
        </svg>
      </button>
    </div>
  </header>

  <div class="page-content">
    <p style="color:var(--muted-foreground);margin-bottom:1.25rem">
      Personalize your experience. Allergens, health conditions, and preferences will be used to surface warnings and recommendations.
    </p>

    <?php if ($flash['message']): ?>
      <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['message']) ?></div>
    <?php endif; ?>

    <div class="profile-grid">

      <!-- ── Basic info ── -->
      <div class="card profile-card" style="grid-column: 1 / -1">
        <h2>Basic information</h2>
        <div class="meta-row">
          <span><strong>Email:</strong> <?= htmlspecialchars($user['email']) ?></span>
          <span><strong>Member since:</strong> <?= !empty($user['created_at']) ? date('M j, Y', strtotime($user['created_at'])) : '—' ?></span>
          <span><strong>Role:</strong> <?= htmlspecialchars(ucfirst($user['role'] ?? 'consumer')) ?></span>
        </div>

        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="save">

          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Display name</label>
              <input class="form-input <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                     type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" required maxlength="255">
              <?= fieldErr($errors, 'name') ?>
            </div>
            <div class="form-group">
              <label class="form-label">Email <span style="font-weight:400;color:var(--muted-foreground)">(can't be changed)</span></label>
              <input class="form-input read-only-input" type="email" value="<?= htmlspecialchars($user['email']) ?>" readonly>
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label class="form-label">First name</label>
              <input class="form-input" type="text" name="first_name"
                     value="<?= htmlspecialchars($user['first_name'] ?? '') ?>" maxlength="100">
            </div>
            <div class="form-group">
              <label class="form-label">Last name</label>
              <input class="form-input" type="text" name="last_name"
                     value="<?= htmlspecialchars($user['last_name'] ?? '') ?>" maxlength="100">
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Age</label>
              <input class="form-input <?= isset($errors['age']) ? 'is-invalid' : '' ?>"
                     type="number" name="age"
                     value="<?= $user['age'] !== null ? (int)$user['age'] : '' ?>"
                     min="0" max="130" placeholder="Optional">
              <?= fieldErr($errors, 'age') ?>
            </div>
            <div class="form-group">
              <label class="form-label">Sustainability interest <span style="font-weight:400;color:var(--muted-foreground)">(0–100)</span></label>
              <input class="form-input <?= isset($errors['sustainability_interest_level']) ? 'is-invalid' : '' ?>"
                     type="number" name="sustainability_interest_level"
                     value="<?= $user['sustainability_interest_level'] !== null ? (int)$user['sustainability_interest_level'] : '' ?>"
                     min="0" max="100" placeholder="Optional">
              <?= fieldErr($errors, 'sustainability_interest_level') ?>
            </div>
          </div>

          <div class="form-actions" style="margin-top:0.75rem">
            <button type="submit" class="btn btn-primary">Save changes</button>
          </div>
        </form>
      </div>

      <!-- ── Allergens ── -->
      <div class="card profile-card">
        <h2>Allergens</h2>
        <div class="sub">Things you're allergic to. We'll warn you when scanning products that contain them.</div>

        <?php if (empty($allergens)): ?>
          <div class="pill-empty">No allergens added yet.</div>
        <?php else: ?>
          <div class="pill-list">
            <?php foreach ($allergens as $a): ?>
              <span class="pill">
                <?= htmlspecialchars($a['allergen']) ?>
                <form method="POST" style="display:inline">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="remove_allergen">
                  <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                  <button type="submit" title="Remove" onclick="return confirm('Remove this allergen?')">×</button>
                </form>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="POST" class="add-row">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add_allergen">
          <input class="form-input" type="text" name="allergen" placeholder="e.g. Peanuts, Gluten" maxlength="100" required>
          <button class="btn btn-outline" type="submit">Add</button>
        </form>
      </div>

      <!-- ── Health conditions ── -->
      <div class="card profile-card">
        <h2>Health conditions</h2>
        <div class="sub">Conditions that affect what's safe for you (e.g. Diabetes, Hypertension).</div>

        <?php if (empty($conditions)): ?>
          <div class="pill-empty">No conditions added yet.</div>
        <?php else: ?>
          <div class="pill-list">
            <?php foreach ($conditions as $c): ?>
              <span class="pill">
                <?= htmlspecialchars($c['condition_name']) ?>
                <form method="POST" style="display:inline">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="remove_condition">
                  <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <button type="submit" title="Remove" onclick="return confirm('Remove this condition?')">×</button>
                </form>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="POST" class="add-row">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add_condition">
          <input class="form-input" type="text" name="condition_name" placeholder="e.g. Diabetes" maxlength="150" required>
          <button class="btn btn-outline" type="submit">Add</button>
        </form>
      </div>

      <!-- ── Preferences ── -->
      <div class="card profile-card" style="grid-column: 1 / -1">
        <h2>Preferences</h2>
        <div class="sub">Lifestyle tags that shape recommendations (e.g. Vegan, Halal, Cruelty-free).</div>

        <?php if (empty($preferences)): ?>
          <div class="pill-empty">No preferences added yet.</div>
        <?php else: ?>
          <div class="pill-list">
            <?php foreach ($preferences as $p): ?>
              <span class="pill">
                <?= htmlspecialchars($p['preference']) ?>
                <form method="POST" style="display:inline">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="remove_preference">
                  <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                  <button type="submit" title="Remove" onclick="return confirm('Remove this preference?')">×</button>
                </form>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="POST" class="add-row" style="max-width:520px">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add_preference">
          <input class="form-input" type="text" name="preference" placeholder="e.g. Vegan" maxlength="150" required>
          <button class="btn btn-outline" type="submit">Add</button>
        </form>
      </div>

    </div><!-- /.profile-grid -->
  </div><!-- /.page-content -->
</div><!-- /.main -->

<!-- ── Logout confirmation modal ──────────────────────────────────────── -->
<div id="logoutOverlay" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
  <div class="logout-modal">
    <div class="logout-modal-icon">
      <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"
           style="color:var(--foreground)">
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
<script>
  // ── Theme toggle ──────────────────────────────────────────────────────
  document.getElementById('themeToggle')?.addEventListener('click', function () {
    var isLight = document.documentElement.classList.toggle('light');
    localStorage.setItem('basira-theme', isLight ? 'light' : 'dark');
  });

  // ── Logout modal ──────────────────────────────────────────────────────
  var overlay = document.getElementById('logoutOverlay');

  function showLogout(e) {
    if (e) e.preventDefault();
    overlay.classList.add('active');
    document.getElementById('logoutCancel').focus();
  }

  function hideLogout() {
    overlay.classList.remove('active');
  }

  // Open from topbar button or sidebar avatar
  document.getElementById('logoutBtn')?.addEventListener('click', showLogout);
  document.getElementById('avatarLogoutBtn')?.addEventListener('click', showLogout);

  // Close on Cancel
  document.getElementById('logoutCancel')?.addEventListener('click', hideLogout);

  // Close on backdrop click
  overlay?.addEventListener('click', function (e) {
    if (e.target === overlay) hideLogout();
  });

  // Close on Escape key
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && overlay.classList.contains('active')) hideLogout();
  });
</script>
</body>
</html>