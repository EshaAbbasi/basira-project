<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

//session_save_path('/home/basiteyl/tmp');
//session_start();
set_exception_handler(function($e) {
    error_log($e->getMessage());
    die("Error: " . $e->getMessage());
});
function sanitize(?string $str): string
{
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function getFlash(string $key): ?string
{
    $msg = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $msg;
}

function old(string $field, $default = ''): string
{
    return sanitize($_SESSION['old'][$field] ?? $default);
}

function clearOld(): void
{
    unset($_SESSION['old']);
}

function keepOld(array $data, array $except = ['password', 'password_confirmation', 'current_password']): void
{
    foreach ($except as $key) {
        unset($data[$key]);
    }
    $_SESSION['old'] = $data;
}

function paginate(string $countSql, string $dataSql, array $params, int $page, int $perPage = 12): array
{
    $total = (int) queryOne($countSql, $params)['c'];
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;

    $params['limit_val'] = $perPage;
    $params['offset_val'] = $offset;
    $data = queryAll($dataSql . ' LIMIT :limit_val OFFSET :offset_val', $params);

    return [
        'data'       => $data,
        'total'      => $total,
        'page'       => $page,
        'totalPages' => $totalPages,
        'hasPrev'    => $page > 1,
        'hasNext'    => $page < $totalPages,
    ];
}

function trafficLightBadge(?string $value): string
{
    $v = strtolower($value ?? '');
    if ($v === 'safe') return '<span class="badge badge-safe">Safe</span>';
    if ($v === 'caution') return '<span class="badge badge-caution">Caution</span>';
    if ($v === 'unsafe') return '<span class="badge badge-unsafe">Unsafe</span>';
    return '<span class="badge">&mdash;</span>';
}

function formatDate(?string $date): string
{
    if (!$date) return '&mdash;';
    return date('M j, Y', strtotime($date));
}

if (!defined('BASE_PATH')) {
    define('BASE_PATH', '');
}

function basePath($path = '')
{
    return BASE_PATH . $path;
}