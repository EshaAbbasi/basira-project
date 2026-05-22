<?php

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
$pdo = getDb();

require_once __DIR__ . '/../../includes/functions.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$stmtUser = $pdo->prepare("SELECT name FROM users WHERE id = ?");
$stmtUser->execute([$userId]);
$user = $stmtUser->fetch();
$userName = trim($user['name'] ?? 'User');
$initials = '';
foreach (explode(' ', $userName) as $w) {
    $initials .= strtoupper(substr($w, 0, 1));
    if (strlen($initials) >= 2) break;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Help &amp; Support – Basira</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  .help-section { padding: 1.25rem 1.5rem; }
  .help-section + .help-section { border-top: 1px solid var(--border); }
  .help-section h2 { font-size: 1rem; font-weight: 600; color: var(--primary); margin-bottom: 0.6rem; }
  .help-section ul { margin-left: 1.25rem; list-style: disc; color: var(--foreground); }
  .help-section li { margin-bottom: 0.4rem; font-size: 0.9rem; line-height: 1.5; }
  .help-section li strong { color: var(--foreground); font-weight: 600; }
  .contact-info { background: var(--muted); padding: 1rem 1.25rem; border-radius: var(--radius); }
  .contact-info p { margin: 0.35rem 0; font-size: 0.88rem; color: var(--foreground); }
  .contact-info a { color: var(--primary); text-decoration: none; font-weight: 500; }
  .contact-info a:hover { text-decoration: underline; }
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
    <a href="favourite.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/></svg>Favourites</a>
    <a href="help.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>Help</a>
    <div class="sidebar-section" style="margin-top:0.5rem">Account</div>
    <a href="userprofile.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>Profile</a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <a href="logout.php" class="avatar" title="Click to sign out" onclick="return confirm('Sign out of Basira?')" style="text-decoration:none;cursor:pointer"><?= htmlspecialchars($initials) ?></a>
      <div>
        <div style="font-size:0.8rem;color:var(--foreground);font-weight:500"><?= htmlspecialchars($userName) ?></div>
        <div style="font-size:0.72rem;color:var(--muted-foreground)">Consumer</div>
      </div>
    </div>
  </div>
</aside>

<div class="main">
  <header class="topbar">
    <span class="topbar-title">Help &amp; Support</span>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="themeToggle" title="Toggle theme">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
    </div>
  </header>

  <div class="page-content">
    <p style="color:var(--muted-foreground);margin-bottom:1.25rem">
      How can we help you, <?= htmlspecialchars($userName) ?>? Find answers below or reach out directly.
    </p>

    <div class="card" style="max-width: 760px; margin: 0 auto">
      <div class="help-section">
        <h2>📖 Getting Started</h2>
        <ul>
          <li><strong>Search Products:</strong> Use the search bar to find products by name or barcode.</li>
          <li><strong>Analyze Products:</strong> Get detailed sustainability and health analysis.</li>
          <li><strong>Compare Products:</strong> Compare multiple products side by side.</li>
          <li><strong>AI Assistant:</strong> Ask questions about products and ingredients.</li>
        </ul>
      </div>

      <div class="help-section">
        <h2>❓ Frequently Asked Questions</h2>
        <ul>
          <li><strong>How do I scan a product?</strong> — Use the search bar on the dashboard.</li>
          <li><strong>What do sustainability scores mean?</strong> — 0–100, higher is better (80+ Excellent, 60+ Good, 40+ Average).</li>
          <li><strong>How do I save favourites?</strong> — Click the heart icon on any product card.</li>
          <li><strong>How do I update my health profile?</strong> — Go to Profile from the sidebar menu.</li>
        </ul>
      </div>

      <div class="help-section">
        <h2>📞 Contact Us</h2>
        <div class="contact-info">
          <p>📧 Email: <a href="mailto:info@basira.it.com">info@basira.it.com</a></p>
          <p>📱 Phone: +966 12 345 6789</p>
          <p>🕐 Hours: Sunday – Thursday, 9 AM – 6 PM</p>
          <p>💬 <a href="feedback.php">Send us feedback</a></p>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="<?= basePath('/js/app.js') ?>"></script>
<script>
  document.getElementById('themeToggle')?.addEventListener('click', function () {
    var isLight = document.documentElement.classList.toggle('light');
    localStorage.setItem('basira-theme', isLight ? 'light' : 'dark');
  });
</script>
</body>
</html>