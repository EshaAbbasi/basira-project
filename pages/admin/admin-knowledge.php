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
// --- Logic for Knowledge Base Content (Real-Time) ---
$articles = [];
$ingredients = [];

try {
    $stmt = $pdo->query("SELECT * FROM knowledge_base ORDER BY updated_at DESC");
    $articles = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt2 = $pdo->query("SELECT name, status, concern FROM restricted_ingredients LIMIT 5");
    $ingredients = $stmt2->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log($e->getMessage());
}

$adminName = $_SESSION['admin_name'] ?? 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Knowledge Base – Basira Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../styles.css">
    <script>(function(){var t=localStorage.getItem('basira-theme')||'dark';if(t==='light')document.documentElement.classList.add('light');})()</script>
    <style>
        .knowledge-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.25rem; }
        .article-card { background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.25rem; transition: all 0.2s; position: relative; }
        .article-card:hover { transform: translateY(-3px); border-color: var(--accent); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .search-bar { background: var(--bg2); border: 1px solid var(--border); border-radius: 8px; padding: 0.6rem 1rem; color: var(--fg); width: 100%; max-width: 400px; margin-bottom: 2rem; }
        .logic-insight { background: var(--bg2); border-left: 4px solid var(--accent); padding: 1rem; border-radius: 4px; margin-bottom: 2rem; }
        
        /* Modal Styles */
        .modal { display: none; position: fixed; z-index: 2000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); backdrop-filter: blur(5px); }
        .modal-content { background: var(--bg); border: 1px solid var(--border); width: 90%; max-width: 500px; margin: 10% auto; padding: 2rem; border-radius: 12px; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; font-size: 0.85rem; margin-bottom: 0.4rem; color: var(--fg); }
        .form-input { width: 100%; padding: 0.6rem; border-radius: 6px; background: var(--bg2); border: 1px solid var(--border); color: var(--fg); }
    </style>
</head>
<body>

<!-- MODAL POPUP -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <h2 style="font-size: 1.2rem; margin-bottom: 1.5rem; color: var(--fg);">Add New Documentation</h2>
        <form method="POST">
            <div class="form-group">
                <label>Title</label>
                <input type="text" name="title" class="form-input" required>
            </div>
            <div class="form-group">
                <label>Category</label>
                <select name="category" class="form-input">
                    <option value="System">System</option>
                    <option value="Health">Health</option>
                    <option value="Sustainability">Sustainability</option>
                </select>
            </div>
            <div class="form-group">
                <label>Description</label>
                <textarea name="description" class="form-input" rows="4" required></textarea>
            </div>
            <div style="display:flex; gap: 10px; margin-top: 1.5rem;">
                <button type="submit" name="save_doc" class="btn btn-primary" style="flex:1">Save Document</button>
                <button type="button" class="btn btn-ghost" style="flex:1" onclick="closeModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<aside class="sidebar">
    <div class="sidebar-logo"><img src="../../images/basira-logo.png"></div>
    <nav class="sidebar-nav">
        <a href="Admindashboard.php" class="nav-link">Dashboard</a>
        <a href="Adminuser.php" class="nav-link">User Management</a>
        <a href="Adminproduct.php" class="nav-link">Product Oversight</a>
        <a href="admin-knowledge.php" class="nav-link active">Knowledge Base</a>
        <a href="Adminanalytics.php" class="nav-link">Analytics & Reports</a>
    </nav>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="avatar" style="background:var(--rose-bg);color:var(--rose)">
                <?php
                $words = explode(' ', $adminName);
                $initials = '';
                foreach ($words as $w) { $initials .= strtoupper(substr($w, 0, 1)); if (strlen($initials) >= 2) break; }
                echo htmlspecialchars($initials);
                ?>
            </div>
            <div>
                <div style="font-size:0.8rem;color:var(--fg);font-weight:500"><?= htmlspecialchars($adminName) ?></div>
                <div style="font-size:0.72rem;color:var(--fg3)">System Administrator</div>
            </div>
        </div>
    </div>
</aside>

<div class="main">
    <header class="topbar">
        <span class="topbar-title">Knowledge Base</span>
        <div class="topbar-actions">
            <button class="btn btn-ghost" onclick="window.print()">Export PDF</button>
            <!-- UPDATED BUTTON: Now triggers JavaScript to open modal -->
            <button class="btn btn-primary" onclick="openModal()">+ New Documentation</button>
        </div>
    </header>

    <div class="page-content">
        <div class="mb-6">
            <h1 style="font-size:1.375rem;font-weight:600;margin-bottom:0.25rem">Internal Resources & System Logic</h1>
            <p class="text-muted">Documentation for auditing standards, ingredient flagging, and system health protocols.</p>
        </div>

        <div class="logic-insight">
            <h4 style="font-size: 0.9rem; color: var(--accent); margin-bottom: 0.5rem;">✨ System Intelligence Note</h4>
            <p class="fs-sm text-muted">The Sustainability Index is currently weighted: <strong>Carbon (40%)</strong>, <strong>Packaging (30%)</strong>, and <strong>Ethical Sourcing (30%)</strong>.</p>
        </div>

        <div style="display:flex; justify-content: space-between; align-items: center;">
            <input type="text" class="search-bar" id="kbSearch" placeholder="Search knowledge articles..." onkeyup="filterArticles()">
        </div>

        <div class="knowledge-grid" id="kbGrid">
            <?php if (empty($articles)): ?>
                <p class="text-muted">No documents found. Click "+ New Documentation" to add one.</p>
            <?php else: ?>
                <?php foreach ($articles as $art): ?>
                <div class="article-card" data-title="<?= strtolower($art['title']) ?>">
                    <div style="display:flex; justify-content: space-between; margin-bottom: 0.75rem;">
                        <span class="badge <?= $art['category'] === 'Health' ? 'badge-rose' : 'badge-amber' ?>">
                            <?= htmlspecialchars($art['category']) ?>
                        </span>
                        <span class="fs-xs text-muted">Rev: <?= date('M d, Y', strtotime($art['updated_at'] ?? '')) ?></span>
                    </div>
                    <h3 style="font-size: 1.1rem; font-weight: 600; margin-bottom: 0.5rem; color: var(--fg);"><?= htmlspecialchars($art['title']) ?></h3>
                    <p class="fs-sm text-muted" style="line-height: 1.5; margin-bottom: 1rem;">
                        <?= htmlspecialchars($art['description']) ?>
                    </p>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="card" style="margin-top: 2.5rem;">
            <div class="card-header" style="display:flex; justify-content: space-between;">
                <span class="card-title">Restricted Ingredients Registry</span>
                <span class="fs-xs text-muted">Sync Status: Real-time ✅</span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Ingredient Name</th><th>Risk Level</th><th>Primary Concern</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($ingredients)): ?>
                            <tr><td colspan="3" class="text-muted" style="text-align:center; padding: 2rem;">No restricted ingredients found in database.</td></tr>
                        <?php else: ?>
                            <?php foreach ($ingredients as $ing): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($ing['name']) ?></strong></td>
                                <td>
                                    <span class="badge <?= ($ing['status'] ?? '') === 'Banned' ? 'badge-red' : 'badge-amber' ?>">
                                        <?= htmlspecialchars($ing['status'] ?? 'Caution') ?>
                                    </span>
                                </td>
                                <td class="text-muted fs-sm"><?= htmlspecialchars($ing['concern'] ?? 'No data') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function openModal() { document.getElementById('addModal').style.display = 'block'; }
function closeModal() { document.getElementById('addModal').style.display = 'none'; }

function filterArticles() {
    let input = document.getElementById('kbSearch').value.toLowerCase();
    let cards = document.querySelectorAll('.article-card');
    cards.forEach(card => {
        let title = card.getAttribute('data-title');
        card.style.display = title.includes(input) ? 'block' : 'none';
    });
}

// Close modal if user clicks outside of the content
window.onclick = function(event) {
    let modal = document.getElementById('addModal');
    if (event.target == modal) closeModal();
}
</script>

</body>
</html>