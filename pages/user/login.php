<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);


require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

if (isLoggedIn()) redirect(basePath('/pages/user/dashboard.php'));

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$email) $errors['email'] = 'Email is required.';
    if (!$password) $errors['password'] = 'Password is required.';

    if (empty($errors)) {
        $user = queryOne('SELECT * FROM users WHERE email = :email', ['email' => $email]);

        if ($user && password_verify($password, $user['password'])) {
            loginUser($user);
            redirect(basePath('/pages/user/dashboard.php'));
        }

        $errors['email'] = 'Invalid email or password.';
    }

    keepOld($_POST);
}

$pageTitle = 'Login - Basira';
require_once __DIR__ . '/../../includes/header.php';

?>

<nav class="navbar">
    <div class="nav-container">
        <a href="<?= basePath('/index.php') ?>" class="nav-logo">
            <img src="<?= basePath('/images/basira-logo.png') ?>" class="nav-logo-img">
        </a>
        <div class="nav-links">
            <a href="<?= basePath('/pages/user/login.php') ?>" class="nav-link">Login</a>
            <a href="<?= basePath('/pages/user/register.php') ?>" class="nav-link btn btn-primary btn-sm">Register</a>
            <div class="dropdown">
                <a href="<?= basePath('/pages/admin/registration.php') ?>" class="icon-btn" title="Admin Login">
                    <i class="fa-solid fa-key"></i>
                </a>
            </div>
        </div>
    </div>
</nav>
<div class="auth-wrapper">
    <div class="auth-card card">
        <div class="card-body">

            <div class="auth-logo">
                <img src="<?= basePath('/images/basira-logo.png') ?>">
            </div>

            <h1 class="auth-title">Welcome back</h1>
            <p class="auth-subtitle">Log in to your Basira account</p>

            <?php if (isset($errors['email'])): ?>
                <div class="alert alert-error"><?= sanitize($errors['email']) ?></div>
            <?php endif; ?>

            <form method="POST">
                <?= csrfField() ?>

                <!-- Email -->
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="email"
                           class="form-input <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                           value="<?= old('email') ?>" required autofocus>
                </div>

                <!-- Password -->
                <div class="form-group">
                    <label class="form-label">Password</label>
                    <input type="password" name="password"
                           class="form-input <?= isset($errors['password']) ? 'is-invalid' : '' ?>" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary w-full">Log in</button>
                </div>

            </form>

            <div class="auth-footer">
                <a href="<?= basePath('/pages/user/forgot-password.php') ?>">Forgot password?</a>
                <span style="margin:0 0.5rem">&middot;</span>
                <a href="<?= basePath('/pages/user/register.php') ?>">Create account</a>
            </div>

        </div>
    </div>
</div>

<?php
clearOld();
require_once __DIR__ . '/../../includes/footer.php';
?>
