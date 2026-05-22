<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$pdo = getDb();

$userId = (int) $_SESSION['user_id'];

$successMessage = '';
$errorMessage   = '';
$errors         = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $rating   = (int)($_POST['rating'] ?? 0);
    $comments = trim($_POST['message'] ?? '');

    if ($rating < 1 || $rating > 5) {
        $errors['rating'] = 'Please select a rating.';
    }
    if ($comments === '') {
        $errors['message'] = 'Message is required.';
    } elseif (strlen($comments) < 10) {
        $errors['message'] = 'Message must be at least 10 characters.';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare("INSERT INTO feedback (user_id, rating, comments, created_at) VALUES (?, ?, ?, NOW())");
            $stmt->execute([$userId, $rating, $comments]);
            $successMessage = 'Thank you for your feedback! We appreciate your input.';
            $_POST = [];
        } catch (PDOException $e) {
            $errorMessage = 'Something went wrong. Please try again.';
        }
    }
}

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
<title>Feedback – Basira</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= basePath('/styles.css') ?>">
<script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
<style>
  .feedback-card { padding: 1.75rem 2rem; max-width: 720px; margin: 0 auto; }
  .feedback-card .feedback-head { text-align: center; margin-bottom: 1.5rem; }
  .feedback-card h2 { font-size: 1.25rem; font-weight: 600; color: var(--foreground); margin-bottom: 0.3rem; }
  .feedback-card .feedback-sub { color: var(--muted-foreground); font-size: 0.9rem; }
  .rating-stars { display: flex; gap: 0.5rem; margin: 1rem 0; justify-content: center; }
  .star { font-size: 2.25rem; cursor: pointer; color: var(--border); transition: color 0.15s; line-height: 1; user-select: none; }
  .star.active, .star:hover { color: #ffc107; }
  .alert { padding: 0.85rem 1.1rem; border-radius: var(--radius); margin-bottom: 1.25rem; font-size: 0.9rem; text-align: center; }
  .alert-success { background: #d4edda; color: #2d5e34; }
  .alert-error   { background: #f5d7d2; color: #8a2c1f; }
  .form-error { color: var(--destructive); font-size: 0.8rem; margin-top: 0.3rem; }
  .form-group + .form-group { margin-top: 1rem; }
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
    <a href="feedback.php" class="nav-link active">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>Feedback</a>
    <a href="favourite.php" class="nav-link">
      <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M4.318 6.318a4.5 4.5 0 0 1 6.364 0L12 7.636l1.318-1.318a4.5 4.5 0 1 1 6.364 6.364L12 21l-7.682-7.682a4.5 4.5 0 0 1 0-6.364z"/></svg>Favourites</a>
    <a href="help.php" class="nav-link">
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
    <span class="topbar-title">Feedback</span>
    <div class="topbar-actions">
      <button class="btn btn-ghost" id="themeToggle" title="Toggle theme">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
    </div>
  </header>

  <div class="page-content">
    <p style="color:var(--muted-foreground);margin-bottom:1.25rem">
      Your opinion helps us make Basira better. Tell us what's working and what isn't.
    </p>

    <div class="card feedback-card">
      <div class="feedback-head">
        <h2>Share your feedback</h2>
        <div class="feedback-sub">Rate your experience and let us know what you think.</div>
      </div>

      <?php if ($successMessage): ?>
        <div class="alert alert-success"><?= htmlspecialchars($successMessage) ?></div>
      <?php endif; ?>
      <?php if ($errorMessage): ?>
        <div class="alert alert-error"><?= htmlspecialchars($errorMessage) ?></div>
      <?php endif; ?>

      <form method="POST">
        <?= csrfField() ?>

        <div class="form-group">
          <label class="form-label" style="display:block;text-align:center">How would you rate your experience?</label>
          <div class="rating-stars" id="ratingStars">
            <span class="star" data-rating="1">★</span>
            <span class="star" data-rating="2">★</span>
            <span class="star" data-rating="3">★</span>
            <span class="star" data-rating="4">★</span>
            <span class="star" data-rating="5">★</span>
          </div>
          <input type="hidden" name="rating" id="ratingInput" value="">
          <?php if (isset($errors['rating'])): ?>
            <p class="form-error" style="text-align:center"><?= htmlspecialchars($errors['rating']) ?></p>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label class="form-label">Message</label>
          <textarea name="message" id="feedbackMessage"
                    class="form-input <?= isset($errors['message']) ? 'is-invalid' : '' ?>"
                    rows="6"
                    placeholder="Tell us about your experience, suggestions, or any issues..."><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
          <?php if (isset($errors['message'])): ?>
            <p class="form-error"><?= htmlspecialchars($errors['message']) ?></p>
          <?php endif; ?>
        </div>

        <div class="form-actions" style="margin-top:1.25rem">
          <button type="submit" class="btn btn-primary w-full">Submit Feedback</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="<?= basePath('/js/app.js') ?>"></script>
<script>
  document.getElementById('themeToggle')?.addEventListener('click', function () {
    var isLight = document.documentElement.classList.toggle('light');
    localStorage.setItem('basira-theme', isLight ? 'light' : 'dark');
  });

  document.addEventListener('DOMContentLoaded', function () {
    var stars = document.querySelectorAll('.star');
    var ratingInput = document.getElementById('ratingInput');
    function paint(rating) {
      stars.forEach(function (s) {
        var n = parseInt(s.dataset.rating, 10);
        s.classList.toggle('active', n <= rating);
      });
    }
    stars.forEach(function (star) {
      star.addEventListener('click', function () {
        var r = parseInt(this.dataset.rating, 10);
        ratingInput.value = r;
        paint(r);
      });
      star.addEventListener('mouseenter', function () { paint(parseInt(this.dataset.rating, 10)); });
    });
    document.getElementById('ratingStars').addEventListener('mouseleave', function () {
      paint(parseInt(ratingInput.value, 10) || 0);
    });
  });
</script>
</body>
</html>