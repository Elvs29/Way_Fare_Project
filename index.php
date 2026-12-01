<?php
header('Content-Type: text/html; charset=UTF-8');
$forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || $forwardedProto === 'https';
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if ($basePath === '.' || $basePath === '/') $basePath = '';
$basePath = htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8');
$panaboBarangays = require __DIR__ . '/database/panabo_barangays.php';
$authError = htmlspecialchars((string) ($_SESSION['auth_error'] ?? ''), ENT_QUOTES, 'UTF-8');
unset($_SESSION['auth_error']);
$oldRegistration = (array) ($_SESSION['register_old'] ?? []);
unset($_SESSION['register_old']);
$registerRoleValue = (string) ($oldRegistration['role'] ?? 'passenger');
$registerRole = in_array($registerRoleValue, ['passenger', 'driver', 'admin'], true) ? $registerRoleValue : 'passenger';
$oldValue = static fn(string $key): string => htmlspecialchars((string) ($oldRegistration[$key] ?? ''), ENT_QUOTES, 'UTF-8');
require_once __DIR__ . '/database/bootstrap.php';
try {
    $authDb = wayfareDatabase();
    $panaboBarangays = $authDb->query('SELECT DISTINCT barangay FROM panabo_locations ORDER BY barangay')->fetchAll(PDO::FETCH_COLUMN);
    $databaseError = '';
} catch (Throwable $exception) {
    error_log('WayFare database setup failed: ' . $exception->getMessage());
    $databaseError = 'WayFare could not connect to MySQL or create its database. Start MySQL in XAMPP and check the database credentials in database/bootstrap.php.';
}
$databaseError = htmlspecialchars($databaseError, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f8f8f5">
  <title>Sign in &middot; WayFare Panabo</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
  <script>tailwind = { config: { theme: { extend: { colors: { wayfare: { gold: 'rgb(255 191 0)', cream: 'rgb(255 247 141)', green: 'rgb(70 114 53)', evergreen: 'rgb(40 63 36)', paper: '#FAFAFA' } } } } };</script>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="<?= $basePath ?>/assets/styles.css?v=password-eye-profile-20261201-1">
</head>
<body>
  <main class="auth-shell">
    <aside class="brand-panel" aria-label="WayFare service information">
      <div class="brand-panel__inner">
        <a class="brand-lockup" href="<?= $basePath ?>/" aria-label="WayFare home">
          <img class="brand-mark brand-emblem" src="<?= $basePath ?>/assets/wayfare-emblem-mark.png" alt="">
          <span>WayFare<span class="brand-city">PANABO CITY</span></span>
        </a>

        <div class="brand-copy">
          <p class="eyebrow"><span class="live-dot"></span> LOCAL RIDES. CLEAR FARES.</p>
          <h1>Fair rides,<br>made <span>simpler.</span></h1>
          <p class="brand-description">Check Panabo tricycle routes and compute official regulated fares upfront - no guesswork, no haggling.</p>
        </div>

        <div class="logo-stage">
          <div class="logo-grid" aria-hidden="true"></div>
          <img class="hero-logo" src="<?= $basePath ?>/WayFare%20logo.png" alt="WayFare Panabo City tricycle, body number 0792, and one fare coin">
        </div>

        <div class="brand-footer">
          <div class="trust-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3.5 19 6v5.4c0 4.4-2.8 7.4-7 9.1-4.2-1.7-7-4.7-7-9.1V6l7-2.5Z"/><path d="m9 12 2 2 4-4"/></svg></div>
          <div><strong>Built for Panabo commuters &amp; drivers</strong><span>Standardized rates aligned with city ordinances</span></div>
        </div>
      </div>
    </aside>

    <section class="form-panel" aria-label="Account access">
      <header class="mobile-brand">
          <a class="brand-lockup" href="<?= $basePath ?>/" aria-label="WayFare home">
          <img class="brand-mark brand-emblem" src="<?= $basePath ?>/assets/wayfare-emblem-mark.png" alt=""><span>WayFare<span class="brand-city">PANABO CITY</span></span>
        </a>
        <span class="mobile-local">LOCAL RIDES. CLEAR FARES.</span>
      </header>

      <div class="auth-content">
        <div class="auth-heading">
          <p class="eyebrow form-eyebrow">WELCOME TO WAYFARE</p>
          <h2 id="form-title">Good to see you.</h2>
          <p id="form-subtitle">Sign in to continue to your account.</p>
        </div>
        <?php if ($authError !== ''): ?><div class="server-alert" role="alert"><?= $authError ?></div><?php endif; ?>
        <?php if ($databaseError !== ''): ?><div class="server-alert" role="alert"><?= $databaseError ?></div><?php endif; ?>

        <div class="view-switch" role="tablist" aria-label="Account action">
          <button class="view-tab is-active" id="login-tab" type="button" role="tab" aria-selected="true" aria-controls="login-view">Sign in</button>
          <button class="view-tab" id="register-tab" type="button" role="tab" aria-selected="false" aria-controls="register-view">Register</button>
          <span class="view-indicator" aria-hidden="true"></span>
        </div>

        <section class="auth-view is-current" id="login-view" role="tabpanel" aria-labelledby="login-tab">
          <form action="<?= $basePath ?>/auth.php" method="post" class="auth-form" id="login-form" novalidate>
            <input type="hidden" name="_token" value="<?= $csrfToken ?>">
            <input type="hidden" name="action" value="login">
            <fieldset class="role-fieldset">
              <legend>Continue as</legend>
              <div class="role-selector" role="group" aria-label="Choose account type">
                <button class="role-option is-selected" type="button" data-login-role="passenger" aria-pressed="true"><span class="role-icon passenger-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="7.5" r="3.3"/><path d="M5.3 20v-1.4a6.7 6.7 0 0 1 13.4 0V20Z"/></svg></span>Passenger</button>
                <button class="role-option" type="button" data-login-role="driver" aria-pressed="false"><span class="role-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 15.5 5.5 9h13l1.5 6.5M4 15.5h16v3H4zM7 19v1.5m10-1.5v1.5M7 12h.01M17 12h.01M8 9l1-3h6l1 3"/></svg></span>Driver</button>
                <button class="role-option" type="button" data-login-role="admin" aria-pressed="false"><span class="role-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3.5 19 6v5.4c0 4.4-2.8 7.4-7 9.1-4.2-1.7-7-4.7-7-9.1V6l7-2.5Z"/><path d="M12 8v4m0 3h.01"/></svg></span>Admin</button>
              </div>
              <input type="hidden" name="role" id="login-role" value="passenger">
            </fieldset>

            <div class="field-group">
              <label for="login-identity">Email or mobile number</label>
              <div class="input-wrap"><span class="input-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="14" rx="2.4"/><path d="m4.5 7 7.5 5.5L19.5 7"/></svg></span><input id="login-identity" name="identity" type="text" autocomplete="username" placeholder="name@example.com or 09XX XXX XXXX" required aria-describedby="login-identity-error"></div>
              <p class="field-error" id="login-identity-error" aria-live="polite"></p>
            </div>

            <div class="field-group">
              <div class="label-row"><label for="login-password">Password</label><a class="text-link forgot-link" href="mailto:support@wayfare.ph?subject=Password%20help">Forgot password?</a></div>
              <div class="input-wrap"><span class="input-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4.5" y="10" width="15" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v2"/></svg></span><input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required minlength="8" aria-describedby="login-password-error"><button class="password-toggle" type="button" data-toggle-password="login-password" aria-label="Show password"><svg class="icon-eye" viewBox="0 0 24 24"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg><svg class="icon-eye-off" viewBox="0 0 24 24"><path d="M3 3l18 18M10.6 6.2A10.8 10.8 0 0 1 12 6c6.2 0 9.5 6 9.5 6a16 16 0 0 1-3.1 3.8M6.2 6.7C3.8 8.2 2.5 12 2.5 12s3.3 6 9.5 6a10 10 0 0 0 3-.5"/></svg></button></div>
              <p class="field-error" id="login-password-error" aria-live="polite"></p>
            </div>

            <label class="check-row"><input type="checkbox" name="remember" value="1"><span class="custom-check" aria-hidden="true"></span><span>Remember me</span></label>
            <button class="submit-button" type="submit">Sign in <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
            <p class="form-note">Your account is protected with secure sign-in.</p>
          </form>
        </section>

        <section class="auth-view" id="register-view" role="tabpanel" aria-labelledby="register-tab" hidden>
          <div class="signup-intro">Create a passenger or driver account. Admin registration requires the current password of an active Admin.</div>
          <form action="<?= $basePath ?>/auth.php" method="post" class="auth-form register-form" id="register-form" novalidate>
            <input type="hidden" name="_token" value="<?= $csrfToken ?>">
            <input type="hidden" name="action" value="register">
            <fieldset class="role-fieldset">
              <legend>Create account as</legend>
              <div class="role-selector signup-role-selector" role="group" aria-label="Choose registration type">
                <button class="role-option <?= $registerRole === 'passenger' ? 'is-selected' : '' ?>" type="button" data-register-role="passenger" aria-pressed="<?= $registerRole === 'passenger' ? 'true' : 'false' ?>"><span class="role-icon passenger-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="7.5" r="3.3"/><path d="M5.3 20v-1.4a6.7 6.7 0 0 1 13.4 0V20Z"/></svg></span>Passenger</button>
                <button class="role-option <?= $registerRole === 'driver' ? 'is-selected' : '' ?>" type="button" data-register-role="driver" aria-pressed="<?= $registerRole === 'driver' ? 'true' : 'false' ?>"><span class="role-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 15.5 5.5 9h13l1.5 6.5M4 15.5h16v3H4zM7 19v1.5m10-1.5v1.5M7 12h.01M17 12h.01M8 9l1-3h6l1 3"/></svg></span>Driver</button>
                <button class="role-option <?= $registerRole === 'admin' ? 'is-selected' : '' ?>" type="button" data-register-role="admin" aria-pressed="<?= $registerRole === 'admin' ? 'true' : 'false' ?>"><span class="role-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3.5 19 6v5.4c0 4.4-2.8 7.4-7 9.1-4.2-1.7-7-4.7-7-9.1V6l7-2.5Z"/><path d="M12 8v4m0 3h.01"/></svg></span>Admin</button>
              </div>
              <input type="hidden" name="role" id="register-role" value="<?= htmlspecialchars($registerRole, ENT_QUOTES, 'UTF-8') ?>">
            </fieldset>

            <div class="field-grid">
              <div class="field-group field-full"><label for="full-name">Full name</label><div class="input-wrap"><input id="full-name" name="name" type="text" autocomplete="name" placeholder="e.g. Maria Santos" value="<?= $oldValue('name') ?>" required minlength="2" aria-describedby="full-name-error"></div><p class="field-error" id="full-name-error" aria-live="polite"></p></div>
              <div class="field-group"><label for="mobile">Mobile number</label><div class="input-wrap"><input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" placeholder="09XX XXX XXXX" value="<?= $oldValue('mobile') ?>" pattern="^(09[\d\s()-]{9,14}|\+639[\d\s()-]{9,14})$" required aria-describedby="mobile-error"></div><p class="field-error" id="mobile-error" aria-live="polite"></p></div>
              <div class="field-group"><label for="email">Email <span class="optional">Optional</span></label><div class="input-wrap"><input id="email" name="email" type="email" autocomplete="email" placeholder="you@example.com" value="<?= $oldValue('email') ?>" aria-describedby="email-error"></div><p class="field-error" id="email-error" aria-live="polite"></p></div>
              <div class="field-group"><label for="barangay">Barangay</label><div class="input-wrap"><input id="barangay" name="barangay" type="text" list="panabo-barangays" autocomplete="off" placeholder="Type to search barangays" value="<?= $oldValue('barangay') ?>" required aria-describedby="barangay-error"><datalist id="panabo-barangays"><?php foreach ($panaboBarangays as $barangayOption): ?><option value="<?= htmlspecialchars($barangayOption, ENT_QUOTES, 'UTF-8') ?>"></option><?php endforeach; ?></datalist></div><p class="field-error" id="barangay-error" aria-live="polite"></p></div>
              <div class="field-group"><label for="address">Street / purok <span class="optional">Optional</span></label><div class="input-wrap"><input id="address" name="address" type="text" list="panabo-place-options" autocomplete="street-address" placeholder="Select a purok, street, or landmark" value="<?= $oldValue('address') ?>"><datalist id="panabo-place-options"></datalist></div></div>
              <div class="driver-fields field-full" id="driver-fields" <?= $registerRole === 'driver' ? '' : 'hidden' ?>>
                <div class="driver-fields-heading"><span class="driver-badge">DRIVER DETAILS</span><span>For local operator verification</span></div>
                <div class="field-grid">
                  <div class="field-group"><label for="body-number">Tricycle body number</label><div class="input-wrap"><input id="body-number" name="body_number" type="text" placeholder="e.g. 0792" value="<?= $oldValue('body_number') ?>" autocomplete="off" aria-describedby="body-number-error"></div><p class="field-error" id="body-number-error" aria-live="polite"></p></div>
                  <div class="field-group"><label for="mtop-number">MTOP number</label><div class="input-wrap"><input id="mtop-number" name="mtop_number" type="text" placeholder="Enter your MTOP number" value="<?= $oldValue('mtop_number') ?>" autocomplete="off" aria-describedby="mtop-number-error"></div><p class="field-error" id="mtop-number-error" aria-live="polite"></p></div>
                  <div class="field-group"><label for="toda">TODA affiliation</label><div class="input-wrap"><input id="toda" name="toda_affiliation" type="text" placeholder="Your Panabo TODA" value="<?= $oldValue('toda_affiliation') ?>" autocomplete="organization" aria-describedby="toda-error"></div><p class="field-error" id="toda-error" aria-live="polite"></p></div>
                  <div class="field-group"><label for="plate-number">Plate number</label><div class="input-wrap"><input id="plate-number" name="plate_number" type="text" placeholder="e.g. LXY 1234" value="<?= $oldValue('plate_number') ?>" autocomplete="off" aria-describedby="plate-number-error"></div><p class="field-error" id="plate-number-error" aria-live="polite"></p></div>
                  <div class="field-group field-full"><label for="license-number">Driver's license number</label><div class="input-wrap"><input id="license-number" name="license_number" type="text" placeholder="Enter your license number" value="<?= $oldValue('license_number') ?>" autocomplete="off" aria-describedby="license-number-error"></div><p class="field-error" id="license-number-error" aria-live="polite"></p></div>
                </div>
              </div>
              <div class="driver-fields field-full" id="admin-fields" <?= $registerRole === 'admin' ? '' : 'hidden' ?>>
                <div class="driver-fields-heading"><span class="driver-badge">ADMIN AUTHORIZATION</span><span>Verify with an existing active Admin</span></div>
                <div class="field-group"><label for="admin-authorization">Current Admin password</label><div class="input-wrap"><input id="admin-authorization" name="admin_authorization" type="password" autocomplete="current-password" placeholder="Enter an existing Admin password" aria-describedby="admin-authorization-error"></div><p class="field-error" id="admin-authorization-error" aria-live="polite"></p></div>
              </div>
              <div class="field-group field-full"><label for="register-password">Create password</label><div class="input-wrap"><input id="register-password" name="password" type="password" autocomplete="new-password" placeholder="At least 8 characters" required minlength="8" aria-describedby="register-password-error"><button class="password-toggle" type="button" data-toggle-password="register-password" aria-label="Show password"><svg class="icon-eye" viewBox="0 0 24 24"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg><svg class="icon-eye-off" viewBox="0 0 24 24"><path d="M3 3l18 18M10.6 6.2A10.8 10.8 0 0 1 12 6c6.2 0 9.5 6 9.5 6a16 16 0 0 1-3.1 3.8M6.2 6.7C3.8 8.2 2.5 12 2.5 12s3.3 6 9.5 6a10 10 0 0 0 3-.5"/></svg></button></div><p class="field-error" id="register-password-error" aria-live="polite"></p></div>
            </div>
            <p class="privacy-notice">Data privacy notice: WayFare uses your account details and trip records to provide Panabo ride matching, fare calculations, and personal fare history. Location is shared only during an active assigned trip.</p><label class="check-row terms-row"><input type="checkbox" name="terms" value="1" required><span class="custom-check" aria-hidden="true"></span><span>I agree to WayFare's <a class="text-link" href="#terms">Terms of Service</a> and privacy practices.</span></label>
            <button class="submit-button" type="submit">Create my account <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
          </form>
        </section>

        <footer class="auth-footer"><span>&copy; <?= date('Y') ?> WayFare Panabo</span><span class="footer-divider">&middot;</span><span>Panabo City, Davao del Norte</span></footer>
      </div>
    </section>
  </main>
  <script>window.WayFareLocationDirectory={url:"<?= $basePath ?>/api/panabo_locations.php"};</script><script src="<?= $basePath ?>/assets/app.js?v=panabo-locations-20261130-1" defer></script>
</body>
</html>
