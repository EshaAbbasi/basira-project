<?php


require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

$errors = [];
$resetLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $email = trim($_POST['email'] ?? '');

    // ✅ Validation (kept exactly like your PHP)
    if (!$email) {
        $errors['email'] = 'Email is required.';
    }

    if (empty($errors)) {
        $user = queryOne(
            'SELECT id FROM users WHERE email = :email',
            ['email' => $email]
        );

        if ($user) {
            $token = bin2hex(random_bytes(32));

            // remove old tokens
            query(
                'DELETE FROM password_reset_tokens WHERE email = :email',
                ['email' => $email]
            );

            insert('password_reset_tokens', [
                'email' => $email,
                'token' => $token
            ]);

            // dev link
            $resetLink = APP_URL . basePath('/pages/user/reset-password.php')
                . '?token=' . $token
                . '&email=' . urlencode($email);
        }

        // ✅ Flash alert (important)
        flash('success', 'If an account with that email exists, a reset link has been generated.');
    }

    keepOld($_POST);
}

$pageTitle = 'Forgot Password - Basira';
require_once __DIR__ . '/../../includes/header.php';
?>

<!-- Navbar -->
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

<div class="auth-wrapper">
    <div class="auth-card card">
        <div class="card-body">

            <div class="auth-logo">
                <img src="<?= basePath('/images/basira-logo.png') ?>" alt="Basira">
            </div>

            <h1 class="auth-title">Forgot password?</h1>
            <p class="auth-subtitle">
                Enter your email and we'll send you a reset link
            </p>

            <!-- ✅ Flash Success Alert -->
            <?php if ($msg = getFlash('success')): ?>
                <div class="alert alert-success">
                    <?= sanitize($msg) ?>
                    <button class="alert-dismiss">&times;</button>
                </div>
            <?php endif; ?>

            <!-- ✅ Reset Link (DEV MODE) -->
            <?php if ($resetLink): ?>
                <div class="alert alert-info" style="flex-direction:column;align-items:flex-start;gap:0.5rem">
                    <strong>Reset Link (dev mode):</strong>
                    <a href="<?= sanitize($resetLink) ?>" style="word-break:break-all;font-size:0.8125rem">
                        <?= sanitize($resetLink) ?>
                    </a>
                </div>
            <?php endif; ?>

            <!-- ✅ FORM -->
            <form method="POST">
                <?= csrfField() ?>

                <div class="form-group">
                    <label class="form-label" for="email">Email</label>

                    <input type="email"
                           id="email"
                           name="email"
                           class="form-input <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                           value="<?= old('email') ?>"
                           required autofocus>

                    <!-- ✅ Validation Error -->
                    <?php if (isset($errors['email'])): ?>
                        <p class="form-error">
                            <?= sanitize($errors['email']) ?>
                        </p>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary w-full">
                        Send Reset Link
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

<?php
clearOld();
require_once __DIR__ . '/../../includes/footer.php';
?>