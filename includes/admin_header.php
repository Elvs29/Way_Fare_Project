<?php
if (!defined('WAYFARE_ADMIN_LAYOUT')) { http_response_code(404); exit; }
require_once __DIR__ . '/ProfilePhotos.php';
$profileUser = $admin;
$profilePhoto = wayfareProfilePhotoUrl((int) $admin['id']);
?>
<header class="admin-header">
  <a class="portal-brand" href="overview.php"><img class="brand-mark brand-emblem" src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/wayfare-emblem-mark.png" alt=""><span>WayFare<small>PANABO CITY</small></span></a>
  <div class="admin-header-title"><span>TRANSIT CONTROL</span><strong>Panabo City</strong></div>
  <div class="admin-account"><button type="button" class="admin-profile-trigger" id="account-profile-open" aria-haspopup="dialog" aria-controls="account-profile-dialog"><span class="admin-shield"><?php if ($profilePhoto): ?><img src="<?= htmlspecialchars($profilePhoto, ENT_QUOTES, 'UTF-8') ?>" alt=""><?php else: ?>&#10003;<?php endif; ?></span><span><strong id="account-profile-name"><?= htmlspecialchars($admin['name'], ENT_QUOTES, 'UTF-8') ?></strong><small id="account-profile-meta">System administrator - Edit profile</small></span></button><form action="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/logout.php" method="post"><input type="hidden" name="_token" value="<?= $token ?>"><button class="logout-button" type="submit">Logout</button></form></div>
</header>
<?php require __DIR__ . '/account_profile_dialog.php'; ?>
