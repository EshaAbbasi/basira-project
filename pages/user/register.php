<?php
ini_set('log_errors', 1);
ini_set('error_log', '/home/basiteyl/public_html/php_errors.log');
// Store popup data BEFORE unsetting
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';

$popupStatus  = $_SESSION['registration_status'] ?? null;
$popupMessage = $_SESSION['registration_message'] ?? null;
unset($_SESSION['registration_status'], $_SESSION['registration_message']);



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

    // Check existing email
    if (empty($errors)) {
        $existing = queryOne('SELECT id FROM users WHERE email = :email', ['email' => $email]);
        if ($existing) {
            $_SESSION['registration_status'] = 'error';
            $_SESSION['registration_message'] = 'This email is already registered';
            redirect(basePath('/pages/user/register.php'));
            exit;
        }
    }

    // Insert user
    if (empty($errors)) {
        $id = insert('users', [
            'name'     => $name,
            'email'    => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'role'     => 'consumer',
        ]);

        $user = queryOne('SELECT * FROM users WHERE id = :id', ['id' => $id]);

        loginUser($user);

        $_SESSION['user_name'] = $name;
        $_SESSION['registration_status'] = 'success';
        $_SESSION['registration_message'] = 'Your account has been created successfully';

        redirect(basePath('/pages/user/dashboard.php'));
    }

    keepOld($_POST);
}

$pageTitle = 'Register - Basira';
require_once __DIR__ . '/../../includes/header.php';
?>

<?php if ($popupStatus === 'error'): ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener("DOMContentLoaded", function() {
        Swal.fire({
            icon: "error",
            title: "Sorry :(",
            text: "<?= addslashes($popupMessage) ?>",
            confirmButtonText: "TRY AGAIN",
            confirmButtonColor: "#d33"
        });
    });
</script>
<?php endif; ?>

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
            <h1 class="auth-title">Create your account</h1>
            <p class="auth-subtitle">Join Basira and shop smarter</p>

            <form method="POST">
                <?= csrfField() ?>

                <div class="form-group">
                    <label class="form-label">Name</label>
                    <input type="text" name="name"
                           class="form-input <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                           value="<?= old('name') ?>" required>
                    <?php if (isset($errors['name'])): ?>
                        <p class="form-error"><?= sanitize($errors['name']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="email"
                           class="form-input <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                           value="<?= old('email') ?>" required>
                    <?php if (isset($errors['email'])): ?>
                        <p class="form-error"><?= sanitize($errors['email']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label">Password</label>
                    <input type="password" name="password"
                           class="form-input <?= isset($errors['password']) ? 'is-invalid' : '' ?>" required>
                    <p class="form-hint">Minimum 8 characters</p>
                    <?php if (isset($errors['password'])): ?>
                        <p class="form-error"><?= sanitize($errors['password']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label">Confirm Password</label>
                    <input type="password" name="password_confirmation"
                           class="form-input <?= isset($errors['password_confirmation']) ? 'is-invalid' : '' ?>" required>
                    <?php if (isset($errors['password_confirmation'])): ?>
                        <p class="form-error"><?= sanitize($errors['password_confirmation']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary w-full">Create account</button>
                </div>
            </form>

            <div class="auth-footer">
                Already have an account?
                <a href="<?= basePath('/pages/user/login.php') ?>">Log in</a>
            </div>
        </div>
    </div>
</div>

<?php
clearOld();
require_once __DIR__ . '/../../includes/footer.php';
?>
