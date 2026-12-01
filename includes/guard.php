<?php
declare(strict_types=1);

require_once __DIR__ . '/../database/bootstrap.php';

function startWayfareSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    $secure = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || $forwardedProto === 'https';
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function wayfareBasePath(): string
{
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    foreach (['/passenger', '/driver', '/admin', '/api'] as $section) {
        if (str_ends_with($path, $section)) $path = substr($path, 0, -strlen($section));
    }
    return ($path === '.' || $path === '/') ? '' : $path;
}

function wayfareRolePath(string $role): string
{
    return match ($role) {
        'passenger' => wayfareBasePath() . '/passenger/dashboard.php',
        'driver' => wayfareBasePath() . '/driver/dashboard.php',
        'admin' => wayfareBasePath() . '/admin/dashboard.php',
        default => wayfareBasePath() . '/index.php',
    };
}

function wayfareJsonError(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function requireWayfareRole(?string $requiredRole = null, bool $json = false): array
{
    startWayfareSession();
    $database = wayfareDatabase();
    $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$userId) {
        if ($json) wayfareJsonError(401, 'Please sign in to continue.');
        header('Location: ' . wayfareBasePath() . '/index.php');
        exit;
    }

    $statement = $database->prepare('SELECT id,name,email,mobile,barangay,address,role,is_active,must_change_password FROM users WHERE id=:id LIMIT 1');
    $statement->execute(['id' => $userId]);
    $user = $statement->fetch();
    if (!$user || !(bool) $user['is_active']) {
        $_SESSION = [];
        session_destroy();
        if ($json) wayfareJsonError(403, 'This account is inactive. Contact the WayFare administrator.');
        header('Location: ' . wayfareBasePath() . '/index.php?account=inactive');
        exit;
    }
    $_SESSION['role'] = $user['role'];
    $_SESSION['name'] = $user['name'];
    if ((bool) $user['must_change_password'] && basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'change-password.php') {
        if ($json) wayfareJsonError(403, 'Change the seeded password before continuing.');
        header('Location: ' . wayfareBasePath() . '/change-password.php');
        exit;
    }

    if ($requiredRole !== null && $user['role'] !== $requiredRole) {
        if ($json) wayfareJsonError(403, 'You are not authorized to access this role portal.');
        header('Location: ' . wayfareRolePath($user['role']));
        exit;
    }
    return $user;
}

function ensureWayfareCsrf(bool $json = false): void
{
    startWayfareSession();
    $token = (string) ($_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $token)) {
        if ($json) wayfareJsonError(419, 'Your session expired. Reload and try again.');
        http_response_code(419);
        exit('Your session expired. Reload and try again.');
    }
}

function wayfareCsrfToken(): string
{
    startWayfareSession();
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return htmlspecialchars((string) $_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8');
}
