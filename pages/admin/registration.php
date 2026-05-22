<?php

session_start();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

$db = getDb();

// Count admins
$stmt = $db->query("SELECT COUNT(*) FROM admins");
$adminCount = $stmt->fetchColumn();

// If 5 admins already exist, redirect to login
if ($adminCount >= 5) {
    header('Location: login.php');
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirmation'] ?? '';

    // Validation
    if (!$name) $errors['name'] = 'Name is required.';
    if (strlen($name) > 255) $errors['name'] = 'Name is too long.';
    if (!$email) $errors['email'] = 'Email is required.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Invalid email format.';
    if (!$password) $errors['password'] = 'Password is required.';
    elseif (strlen($password) < 8) $errors['password'] = 'Password must be at least 8 characters.';
    if ($password !== $confirm) $errors['password_confirmation'] = 'Passwords do not match.';

    // Check duplicate email
    if (empty($errors)) {
        $existing = queryOne('SELECT id FROM admins WHERE email = :email', ['email' => $email]);
        if ($existing) {
            $errors['email'] = 'This email is already registered.';
        }
    }

    // Insert into admins table
    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO admins (full_name, email, password) VALUES (?, ?, ?)");
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);

        // Redirect to login page (not dashboard)
        header('Location: ' . basePath('/pages/admin/login.php'));
        exit;
    }

    keepOld($_POST);
}

$pageTitle = 'Register Admin - Basira';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card card">
        <div class="card-body">

            <div class="auth-logo">
                <img src="<?= basePath('/images/basira-logo.png') ?>">
            </div>

            <h1 class="auth-title">Create Admin Account</h1>
            <p class="auth-subtitle">Restricted — admin setup only</p>

            <form method="POST">
                <?= csrfField() ?>

                <!-- Full Name -->
                <div class="form-group">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="name"
                           class="form-input <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                           value="<?= old('name') ?>" required>
                    <?php if (isset($errors['name'])): ?>
                        <p class="form-error"><?= sanitize($errors['name']) ?></p>
                    <?php endif; ?>
                </div>

                <!-- Email -->
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="email"
                           class="form-input <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                           value="<?= old('email') ?>" required>
                    <?php if (isset($errors['email'])): ?>
                        <p class="form-error"><?= sanitize($errors['email']) ?></p>
                    <?php endif; ?>
                </div>

                <!-- Password -->
                <div class="form-group">
                    <label class="form-label">Password</label>
                    <input type="password" name="password"
                           class="form-input <?= isset($errors['password']) ? 'is-invalid' : '' ?>" required>
                    <p class="form-hint">Minimum 8 characters</p>
                    <?php if (isset($errors['password'])): ?>
                        <p class="form-error"><?= sanitize($errors['password']) ?></p>
                    <?php endif; ?>
                </div>

                <!-- Confirm Password -->
                <div class="form-group">
                    <label class="form-label">Confirm Password</label>
                    <input type="password" name="password_confirmation"
                           class="form-input <?= isset($errors['password_confirmation']) ? 'is-invalid' : '' ?>" required>
                    <?php if (isset($errors['password_confirmation'])): ?>
                        <p class="form-error"><?= sanitize($errors['password_confirmation']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary w-full">Create Admin Account</button>
                </div>
            </form>

            <div class="auth-footer">
                Already have an account?
                <a href="<?= basePath('/pages/admin/login.php') ?>">Admin Login</a>
            </div>

        </div>
    </div>
</div>

<?php
clearOld();
require_once __DIR__ . '/../../includes/footer.php';
?>