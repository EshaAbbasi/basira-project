<?php
session_start();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

$db = getDb();

// If no admins exist, redirect to registration
$stmt = $db->query("SELECT COUNT(*) FROM admins");
if ($stmt->fetchColumn() == 0) {
    header('Location: registration.php');
    exit;
}

// Prefill email for convenience
$adminData   = $db->query("SELECT email FROM admins LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$prefillEmail = $adminData['email'] ?? '';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    $stmt = $db->prepare("SELECT * FROM admins WHERE email = ? OR username = ? LIMIT 1");
    $stmt->execute([$identifier, $identifier]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($admin && !empty($admin['password']) && password_verify($password, $admin['password'])) {
        $_SESSION['admin_id']   = $admin['id'];
        $_SESSION['admin_name'] = $admin['full_name'] ?? $admin['name'] ?? 'Admin';
        $_SESSION['admin_role'] = 'Super Admin';
        // ✅ Redirect to admin dashboard
        header('Location: ' . basePath('/pages/admin/Admindashboard.php'));
        exit;
    } else {
        $error = 'Invalid credentials. Please try again.';
    }
}

$pageTitle = 'Admin Login - Basira';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card card">
        <div class="card-body">

            <div class="auth-logo">
                <img src="<?= basePath('/images/basira-logo.png') ?>">
            </div>

            <h1 class="auth-title">Admin Login</h1>
            <p class="auth-subtitle">Restricted access — admins only</p>

            <?php if ($error): ?>
                <div class="form-error" style="text-align:center;margin-bottom:1rem;padding:0.75rem;background:#fff0f3;border-radius:8px;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <?= csrfField() ?>

                <div class="form-group">
                    <label class="form-label">Email or Username</label>
                    <input type="text" name="identifier"
                           class="form-input"
                           value="<?= htmlspecialchars($prefillEmail) ?>" required autofocus>
                </div>

                <div class="form-group">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-input" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary w-full">Sign In as Admin</button>
                </div>
            </form>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>