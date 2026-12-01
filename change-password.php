<?php
require_once __DIR__ . '/includes/guard.php';
$user = requireWayfareRole();
$basePath = wayfareBasePath();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ensureWayfareCsrf();
    $current = (string) ($_POST['current_password'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirmation'] ?? '');
    $query = wayfareDatabase()->prepare('SELECT password FROM users WHERE id=:id');
    $query->execute(['id' => $user['id']]);
    $hash = (string) $query->fetchColumn();
    if (!password_verify($current, $hash)) $error = 'Current password does not match.';
    elseif (strlen($password) < 8) $error = 'Use a password with at least 8 characters.';
    elseif ($password !== $confirm) $error = 'The new passwords do not match.';
    else {
        $update = wayfareDatabase()->prepare('UPDATE users SET password=:password,must_change_password=0 WHERE id=:id');
        $update->execute(['password' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user['id']]);
        header('Location: ' . wayfareRolePath($user['role']));
        exit;
    }
}
$token = wayfareCsrfToken();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Change password · WayFare</title><link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/portal.css"></head><body class="auth-body"><main class="auth-card"><a class="portal-brand" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/"><span class="brand-mark">W</span><span>WayFare<small>PANABO CITY</small></span></a><span class="eyebrow">ACCOUNT SECURITY</span><h1>Set a new password</h1><p>Replace the seeded first-login password before continuing to the portal.</p><?php if ($error !== ''): ?><div class="form-alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?><form method="post"><input type="hidden" name="_token" value="<?= $token ?>"><label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label><label>New password<input type="password" name="password" autocomplete="new-password" minlength="8" required></label><label>Confirm new password<input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></label><button class="primary-button" type="submit">Update password</button></form></main></body></html>
