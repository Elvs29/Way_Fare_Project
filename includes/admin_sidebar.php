<?php
if (!defined('WAYFARE_ADMIN_LAYOUT')) { http_response_code(404); exit; }
$adminNavigation = [
  'overview'=>['Overview','overview.php','O'],
  'ride_requests'=>['Ride requests','ride_requests.php','B'],
  'fare_matrix'=>['Fare matrix','fare_matrix.php','F'],
  'barangays'=>['Barangays','barangays.php','40'],
  'accounts'=>['Accounts','accounts.php','A'],
  'driver_approval'=>['Driver approval','driver_approval.php','D'],
  'reports'=>['Reports','reports.php','#'],
];
?>
<aside class="admin-sidebar" aria-label="Admin navigation"><a class="admin-sidebar-brand" href="overview.php"><img src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/wayfare-emblem-mark.png" alt=""><span>WayFare<small>PANABO CITY</small></span></a><span class="sidebar-label">CONTROL CENTER</span>
<?php foreach ($adminNavigation as $key=>$item): ?><a class="sidebar-link <?= $activePage === $key ? 'is-current' : '' ?>" href="<?= htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8') ?>" <?= $activePage === $key ? 'aria-current="page"' : '' ?>><span><?= $item[2] ?></span><?= $item[0] ?></a><?php endforeach; ?>
<div class="sidebar-bottom"><span class="sidebar-dot"></span><span>Panabo City Transit<br>Static route system</span></div></aside>
