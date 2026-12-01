<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/AdminController.php';
$admin = requireWayfareRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: dashboard.php'); exit; }
ensureWayfareCsrf();
$controller = new AdminController(wayfareDatabase());
$action = (string) ($_POST['action'] ?? '');
try {
    switch ($action) {
        case 'save_matrix':
            $controller->saveMatrix($_POST, (int) $admin['id']);
            $_SESSION['flash_success'] = 'Fare matrix updated and activated across all dashboards.';
            break;
        case 'toggle_route_status':
            $controller->setRouteStatus((int) ($_POST['route_id'] ?? 0), (string) ($_POST['status'] ?? ''));
            $_SESSION['flash_success'] = 'Route availability updated.';
            break;
        case 'save_route':
            $controller->saveRoute($_POST, (int) $admin['id']);
            $_SESSION['flash_success'] = 'Validated route saved and published to passenger and driver portals.';
            break;
        case 'delete_route':
            $controller->deleteRoute((int) ($_POST['route_id'] ?? 0));
            $_SESSION['flash_success'] = 'Unused route and its passing points were removed.';
            break;
        case 'toggle_user':
            $controller->setUserActive((int) ($_POST['user_id'] ?? 0), (string) ($_POST['is_active'] ?? '') === '1', (int) $admin['id']);
            $_SESSION['flash_success'] = 'Account access updated.';
            break;
        case 'verify_driver':
            $controller->setDriverVerification((int) ($_POST['user_id'] ?? 0), (string) ($_POST['verification_status'] ?? ''));
            $_SESSION['flash_success'] = 'Driver verification status updated.';
            break;
        case 'add_location_reference':
            $controller->addLocationReference($_POST);
            $_SESSION['flash_success'] = 'Panabo location reference added.';
            break;
        case 'create_account':
            $controller->createAccount($_POST);
            $_SESSION['flash_success'] = 'Passenger or driver account created.';
            break;
        case 'update_account':
            $controller->updateAccount($_POST);
            $_SESSION['flash_success'] = 'Account details updated.';
            break;
        default:
            throw new InvalidArgumentException('Choose a valid administration action.');
    }
} catch (PDOException $exception) {
    error_log('WayFare admin database action failed: ' . $exception->getMessage());
    $_SESSION['flash_error'] = $exception->getCode() === '23000'
        ? 'That email, mobile, route code, driver identifier, or location reference is already in use.'
        : 'The requested change could not be saved.';
} catch (Throwable $exception) {
    $_SESSION['flash_error'] = $exception->getMessage();
}
$returnPage = match ($action) {
    'save_matrix' => 'fare_matrix.php',
    'toggle_route_status', 'save_route', 'delete_route' => 'routes.php',
    'toggle_user', 'create_account', 'update_account' => 'accounts.php',
    'verify_driver' => 'driver_approval.php',
    'add_location_reference' => 'barangays.php',
    default => 'dashboard.php',
};
header('Location: ' . $returnPage);
