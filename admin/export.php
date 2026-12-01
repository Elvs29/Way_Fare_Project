<?php
require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/AdminController.php';
requireWayfareRole('admin');
$start = (string) ($_GET['start_date'] ?? date('Y-m-01'));
$end = (string) ($_GET['end_date'] ?? date('Y-m-d'));
$route = filter_var($_GET['route_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $start > $end) {
    http_response_code(422);
    exit('Choose a valid date range.');
}
$controller = new AdminController(wayfareDatabase());
$rows = $controller->reportRows($start, $end, $route);
$bookings = $controller->bookingReportRows($start, $end, $route);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="wayfare-fare-report-' . $start . '-to-' . $end . '.csv"');
$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Record type', 'Date and time', 'User', 'Mobile', 'Role', 'Route code', 'Route', 'Origin', 'Destination', 'Distance km', 'Passenger type', 'Status', 'Assigned driver', 'Driver body number', 'Fare PHP']);
foreach ($rows as $row) {
    fputcsv($out, [
        'Fare log', $row['created_at'], $row['user_name'], $row['mobile'], $row['user_role'], $row['route_code'],
        $row['route_name'], $row['origin_name'], $row['destination_name'], $row['distance_km'], $row['passenger_type'], 'Logged', '', '', $row['fare_amount'],
    ]);
}
foreach ($bookings as $row) {
    fputcsv($out, [
        'Ride booking', $row['created_at'], $row['user_name'], $row['mobile'], 'Passenger', $row['route_code'],
        $row['route_name'], $row['origin_name'], $row['destination_name'], $row['distance_km'], $row['passenger_type'],
        $row['booking_status'], $row['driver_name'] ?? '', $row['body_number'] ?? '', $row['fare_amount'],
    ]);
}
fclose($out);
