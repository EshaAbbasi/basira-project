<?php

require_once __DIR__ . '/db.php';

function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) return null;

    static $user = false;
    if ($user === false) {
        $user = queryOne('SELECT * FROM users WHERE id = :id', ['id' => $_SESSION['user_id']]);
    }
    return $user;
}

function currentAdmin(): ?array
{
    if (empty($_SESSION['admin_id'])) return null;

    static $admin = false;
    if ($admin === false) {
        $admin = queryOne('SELECT * FROM admins WHERE id = :id', ['id' => $_SESSION['admin_id']]);
    }
    return $admin;
}

function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']);
}

function isAdmin(): bool
{
    return !empty($_SESSION['admin_id']);
}

function requireAuth(): void
{
    if (!isLoggedIn()) {
        flash('error', 'Please log in to access this page.');
        redirect(basePath('/pages/user/login.php'));
    }
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        redirect(basePath('/pages/admin/login.php'));
    }
}

function loginUser(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
}

function logoutUser(): void
{
    unset($_SESSION['user_id']);
    session_regenerate_id(true);
}

function loginAdmin(array $admin): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $admin['id'];
}

function logoutAdmin(): void
{
    unset($_SESSION['admin_id']);
    session_regenerate_id(true);
}
