<?php


require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

$token = $_GET['token'] ?? '';
$email = $_GET['email'] ?? '';

$errors = [];

/* =========================
   HANDLE FORM SUBMIT
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $token    = $_POST['token'] ?? '';
    $email    = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirmation'] ?? '';

    // Validation
    if (!$password) {
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters.';
    }

    if ($password !== $confirm) {
        $errors['password_confirmation'] = 'Passwords do not match.';
    }

    // Validate token
    if (empty($errors)) {
        $reset = queryOne(
            'SELECT * FROM password_reset_tokens WHERE email = :email AND token = :token',
            ['email' => $email, 'token' => $token]
        );

        if (!$reset) {
            $errors['token'] = 'Invalid or expired reset token.';
        } else {
            // expiry check (1 hour)
            $created = strtotime($reset['created_at']);
            if (time() - $created > 3600) {
                $errors['token'] = 'Reset token expired.';
                query('DELETE FROM password_reset_tokens WHERE email = :email', ['email' => $email]);
            }
        }
    }

    // Update password
    if (empty($errors)) {
        update(
            'users',
            ['password' => password_hash($password, PASSWORD_DEFAULT)],
            'email = :email',
            ['email' => $email]
        );

        query('DELETE FROM password_resets WHERE email = :email', ['email' => $email]);

        flash('success', 'Password reset successfully. Please log in.');
        redirect(basePath('/pages/user/login.php'));
    }
}

$pageTitle = 'Reset Password - Basira';
require_once __DIR__ . '/../../includes/header.php';
?>

<!-- NAVBAR (from HTML version) -->
<nav class="navbar">
    <div class="nav-container">
        <a href="<?= basePath('/index.php') ?>" class="nav-logo">
            <img src="<?= basePath('/images/basira-logo.png') ?>" class="nav-logo-img">
        </a>

        <div class="nav-links">
            <a href="<?= basePath('/pages/user/login.php') ?>" class="nav-link">Login</a>
            <a href="<?= basePath('/pages/user/register.php') ?>" class="nav-link btn btn-primary btn-sm">Register</a>
        </div>
    </div>
</nav>

<!-- PAGE -->
<div class="auth-wrapper">
    <div class="auth-card card">
        <div class="card-body">

            <div class="auth-logo">
                <img src="<?= basePath('/images/basira-logo.png') ?>" alt="Basira">
            </div>

            <h1 class="auth-title">Reset password</h1>
            <p class="auth-subtitle">Enter your new password below</p>

            <!-- TOKEN ERROR -->
            <?php if (isset($errors['token'])): ?>
                <div class="alert alert-error">
                    <?= sanitize($errors['token']) ?>
                </div>
            <?php endif; ?>

            <!-- FORM -->
            <form method="POST">
                <?= csrfField() ?>

                <input type="hidden" name="token" value="<?= sanitize($token) ?>">
                <input type="hidden" name="email" value="<?= sanitize($email) ?>">

                <div class="form-group">
                    <label class="form-label">New Password</label>
                    <input type="password"
                           name="password"
                           class="form-input <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                           required>

                    <?php if (isset($errors['password'])): ?>
                        <p class="form-error"><?= sanitize($errors['password']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label">Confirm Password</label>
                    <input type="password"
                           name="password_confirmation"
                           class="form-input <?= isset($errors['password_confirmation']) ? 'is-invalid' : '' ?>"
                           required>

                    <?php if (isset($errors['password_confirmation'])): ?>
                        <p class="form-error"><?= sanitize($errors['password_confirmation']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary w-full">
                        Reset Password
                    </button>
                </div>
            </form>

            <div class="auth-footer">
                <a href="<?= basePath('/pages/user/login.php') ?>">
                    Back to login
                </a>
            </div>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>