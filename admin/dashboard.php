<?php
require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/AdminController.php';
header('Content-Type: text/html; charset=UTF-8');
$admin = requireWayfareRole('admin');
$db = wayfareDatabase();
$controller = new AdminController($db);
$pages = [
    'overview'=>['label'=>'Overview','description'=>'Panabo City transit totals and live ride-booking activity.'],
    'ride_requests'=>['label'=>'Ride requests','description'=>'Monitor passenger bookings, driver responses, and computed cash fares.'],
    'fare_matrix'=>['label'=>'Fare matrix','description'=>'Manage the active Panabo fare rules used throughout WayFare.'],
    'barangays'=>['label'=>'Barangays','description'=>'Reference list of Panabo City barangays.'],
    'accounts'=>['label'=>'Accounts','description'=>'Manage passenger and driver account access.'],
    'driver_approval'=>['label'=>'Driver approval','description'=>'Review driver MTOP, body number, and TODA verification.'],
    'reports'=>['label'=>'Reports','description'=>'Review and export fare records.'],
];
$activePage = isset($adminPage, $pages[$adminPage]) ? $adminPage : 'overview';
$pageTitle = $pages[$activePage]['label'];
$data = $controller->dashboard($_GET);
$rideBookings = $activePage === 'ride_requests' ? $controller->rideBookings() : [];
$bookingReport = $activePage === 'reports' ? $controller->bookingReportRows($data['filters']['start_date'], $data['filters']['end_date'], $data['filters']['route_id']) : [];
$bookingReportTotal = array_sum(array_map(static fn($row) => (float) $row['fare_amount'], $bookingReport));
$basePath = wayfareBasePath();
$token = wayfareCsrfToken();
$barangays = array_column($data['barangays'], 'name');
$success = htmlspecialchars((string) ($_SESSION['flash_success'] ?? ''), ENT_QUOTES, 'UTF-8');
$error = htmlspecialchars((string) ($_SESSION['flash_error'] ?? ''), ENT_QUOTES, 'UTF-8');
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
$routeJson = json_encode($data['routes'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
$reportTotal = array_sum(array_map(static fn($row) => (float) $row['fare_amount'], $data['report']));
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f5f6f2"><title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | WayFare</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet"><script>tailwind={config:{theme:{extend:{colors:{wayfare:{gold:"rgb(255 191 0)",cream:"rgb(255 247 141)",green:"rgb(70 114 53)",evergreen:"rgb(40 63 36)"}}}}}};</script><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/portal.css?v=account-profile-20261201-1"><link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/profile-editor.css?v=account-profile-20261201-1"></head><body class="portal admin-portal" data-role="admin">
<?php define('WAYFARE_ADMIN_LAYOUT', true); require __DIR__ . '/../includes/admin_header.php'; ?>
<div class="admin-layout"><?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>
<main class="admin-content" id="<?= htmlspecialchars($activePage, ENT_QUOTES, 'UTF-8') ?>"><div class="admin-page-heading"><div><p class="eyebrow">ADMINISTRATOR PORTAL &middot; PANABO CITY</p><h1><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1><p><?= htmlspecialchars($pages[$activePage]['description'], ENT_QUOTES, 'UTF-8') ?></p></div><span class="admin-live-badge"><i></i>System ready</span></div>
<?php if ($success !== ''): ?><div class="flash-message success-message" role="status"><?= $success ?></div><?php endif; ?><?php if ($error !== ''): ?><div class="flash-message error-message" role="alert"><?= $error ?></div><?php endif; ?>
<?php require __DIR__ . '/pages/' . $activePage . '.php'; ?>







<footer class="admin-footer">WayFare Transit Control · Panabo City, Davao del Norte <span>Cash fare records only · no GPS vehicle tracking</span></footer></main></div>
<?php if ($activePage === 'overview'): ?><script src="https://cdn.jsdelivr.net/npm/chart.js"></script><script>window.WayFareOverview={activityUrl:"<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/admin/booking_activity.php"};</script><script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/admin-overview.js?v=gps-trip-20261130" defer></script><?php endif; ?><?php if ($activePage === 'ride_requests'): ?><script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/admin-bookings.js?v=live-bookings-20261129" defer></script><?php endif; ?><script>window.WayFareAdmin={routes:<?= $routeJson ?>};</script><script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/admin.js" defer></script><script>window.WayFareProfile={url:"<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/api/update_profile.php",csrf:"<?= $token ?>",role:"admin"};</script><script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/profile-editor.js?v=account-profile-20261201-1" defer></script></body></html>

