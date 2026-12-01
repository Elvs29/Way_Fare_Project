<?php
declare(strict_types=1);

$forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || $forwardedProto === 'https';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function fail(string $message): never
{
    $_SESSION['auth_error'] = $message;
    $view = (string) ($_SESSION['auth_error_view'] ?? 'login');
    if ($view === 'register') {
        $keep = ['role', 'name', 'email', 'mobile', 'barangay', 'address', 'body_number', 'mtop_number', 'toda_affiliation', 'plate_number', 'license_number'];
        $_SESSION['register_old'] = array_intersect_key($_POST, array_flip($keep));
    }
    unset($_SESSION['auth_error_view']);
    header('Location: index.php' . ($view === 'register' ? '?view=register' : ''));
    exit;
}

function normalizeMobile(string $mobile): string
{
    $mobile = preg_replace('/[\s()-]/', '', $mobile) ?? '';
    if (str_starts_with($mobile, '09')) return '+63' . substr($mobile, 1);
    return $mobile;
}

function goToRole(string $role): never
{
    $destinations = [
        'passenger' => 'passenger/dashboard.php',
        'driver' => 'driver/dashboard.php',
        'admin' => 'admin/dashboard.php',
    ];
    header('Location: ' . ($destinations[$role] ?? 'index.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$requestedAction = (string) ($_POST['action'] ?? '');
$_SESSION['auth_error_view'] = $requestedAction === 'register' ? 'register' : 'login';

$postedToken = (string) ($_POST['_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
    fail('Your session expired. Please try again.');
}

require_once __DIR__ . '/database/bootstrap.php';
try {
    $pdo = wayfareDatabase();
} catch (Throwable $exception) {
    error_log('WayFare database connection failed: ' . $exception->getMessage());
    fail('WayFare is temporarily unavailable. Please try again shortly.');
}

$action = $requestedAction;
$role = (string) ($_POST['role'] ?? '');
$allowedRoles = ['passenger', 'driver', 'admin'];
if (!in_array($role, $allowedRoles, true)) fail('Choose a valid account type.');

try {
    if ($action === 'login') {
        $identity = trim((string) ($_POST['identity'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($identity === '' || $password === '') fail('Enter your email or mobile number and password.');
        $lookup = filter_var($identity, FILTER_VALIDATE_EMAIL) ? strtolower($identity) : normalizeMobile($identity);
        $statement = $pdo->prepare('SELECT id, name, role, password, is_active, must_change_password FROM users WHERE email = :email OR mobile = :mobile LIMIT 1');
        $statement->execute(['email' => $lookup, 'mobile' => $lookup]);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, $user['password'])) fail('Those sign-in details did not match an account.');
        if ($user['role'] !== $role) fail('Choose the account type registered to this account.');
        if (!(bool) $user['is_active']) fail('This account is inactive. Contact the WayFare administrator.');

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['role'] = $user['role'];
        if ((bool) $user['must_change_password']) {
            header('Location: change-password.php');
            exit;
        }
        if (!empty($_POST['remember'])) {
            setcookie(session_name(), session_id(), [
                'expires' => time() + 60 * 60 * 24 * 30,
                'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        unset($_SESSION['auth_error_view']);
        goToRole($user['role']);
    }

    if ($action !== 'register') fail('That request could not be completed. Please try again.');
    $name = trim((string) ($_POST['name'] ?? ''));
    $mobile = normalizeMobile((string) ($_POST['mobile'] ?? ''));
    $emailInput = trim((string) ($_POST['email'] ?? ''));
    $email = $emailInput === '' ? null : strtolower($emailInput);
    $barangay = trim((string) ($_POST['barangay'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $barangays = require __DIR__ . '/database/panabo_barangays.php';

    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) fail('Enter your full name (2 to 120 characters).');
    if (!preg_match('/^\+639\d{9}$/', $mobile)) fail('Enter a valid Philippine mobile number, such as 09XX XXX XXXX.');
    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
    if (!in_array($barangay, $barangays, true)) fail('Choose a barangay in Panabo City.');
    if (strlen($password) < 8) fail('Your password must contain at least 8 characters.');
    if (empty($_POST['terms'])) fail('Please agree to the terms to create an account.');

    if ($role === 'admin') {
        $authorization = (string) ($_POST['admin_authorization'] ?? '');
        $activeAdmins = $pdo->query("SELECT password FROM users WHERE role='admin' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN);
        $authorized = false;
        foreach ($activeAdmins as $adminHash) {
            if (password_verify($authorization, (string) $adminHash)) { $authorized = true; break; }
        }
        if (!$authorized) fail('Enter the current password of an active Admin to authorize this account.');
    }

    $driver = null;
    if ($role === 'driver') {
        $driver = [
            'body_number' => trim((string) ($_POST['body_number'] ?? '')),
            'mtop_number' => trim((string) ($_POST['mtop_number'] ?? '')),
            'toda_affiliation' => trim((string) ($_POST['toda_affiliation'] ?? '')),
            'plate_number' => strtoupper(trim((string) ($_POST['plate_number'] ?? ''))),
            'license_number' => strtoupper(trim((string) ($_POST['license_number'] ?? ''))),
        ];
        foreach ($driver as $value) if ($value === '') fail('Complete all driver verification details.');
        if (mb_strlen($driver['body_number']) > 20 || mb_strlen($driver['mtop_number']) > 50 || mb_strlen($driver['toda_affiliation']) > 120 || mb_strlen($driver['plate_number']) > 20 || mb_strlen($driver['license_number']) > 50) fail('One or more driver details are too long.');
    }

    $pdo->beginTransaction();
    $insertUser = $pdo->prepare('INSERT INTO users (name, email, mobile, barangay, address, role, password) VALUES (:name, :email, :mobile, :barangay, :address, :role, :password)');
    $insertUser->execute([
        'name' => $name, 'email' => $email, 'mobile' => $mobile,
        'barangay' => $barangay, 'address' => $address !== '' ? $address : null,
        'role' => $role, 'password' => password_hash($password, PASSWORD_BCRYPT),
    ]);
    $userId = (int) $pdo->lastInsertId();
    if ($role === 'driver' && $driver !== null) {
        $insertDriver = $pdo->prepare('INSERT INTO driver_profiles (user_id, body_number, mtop_number, toda_affiliation, plate_number, license_number) VALUES (:user_id, :body_number, :mtop_number, :toda_affiliation, :plate_number, :license_number)');
        $insertDriver->execute(['user_id' => $userId] + $driver);
    } elseif ($role === 'passenger') {
        $insertPassenger = $pdo->prepare('INSERT INTO passengers (user_id) VALUES (:user_id)');
        $insertPassenger->execute(['user_id' => $userId]);
    }
    $pdo->commit();

    unset($_SESSION['auth_error_view'], $_SESSION['register_old']);
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['name'] = $name;
    $_SESSION['role'] = $role;
    goToRole($role);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if ($exception->getCode() === '23000') fail('That email, mobile, or driver identification number is already registered.');
    error_log('WayFare authentication database error: ' . $exception->getMessage());
    fail('We could not save your account. Please try again.');
}
