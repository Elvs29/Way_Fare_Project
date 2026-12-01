<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/Privacy.php';

$driver = requireWayfareRole('driver', true);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') wayfareJsonError(405, 'GET is required.');
$db = wayfareDatabase();
$query = $db->prepare("SELECT rb.id AS ride_request_id,rb.total_km,rb.total_fare,rb.base_fare_applied,rb.succeeding_amount,rb.discount_rate_applied,rb.passenger_type,rb.ended_at,rb.fare_matrix_id,rb.start_location_label,rb.end_location_label,
        CASE WHEN rb.passenger_type='regular' THEN 0 ELSE GREATEST(rb.base_fare_applied-fm.discounted_base_fare,0) END AS discount_amount,
        p.name AS passenger_name,r.route_name,op.point_name AS origin_name,dp.point_name AS destination_name
    FROM ride_bookings rb JOIN users p ON p.id=rb.passenger_id LEFT JOIN routes r ON r.id=rb.route_id JOIN fare_matrices fm ON fm.id=rb.fare_matrix_id
    LEFT JOIN route_passing_points op ON op.id=rb.origin_point_id LEFT JOIN route_passing_points dp ON dp.id=rb.destination_point_id
    WHERE rb.driver_id=:driver_id AND rb.status='awaiting_payment' ORDER BY rb.ended_at ASC");
$query->execute(['driver_id' => $driver['id']]);
$notifications = $query->fetchAll();
foreach ($notifications as &$notification) {
    $notification['passenger_name'] = wayfareMaskedName($notification['passenger_name']);
    $notification['route_name'] = $notification['route_name'] ?: 'GPS trip';
    $notification['origin_name'] = $notification['origin_name'] ?: ($notification['start_location_label'] ?: 'Pickup location unavailable');
    $notification['destination_name'] = $notification['destination_name'] ?: ($notification['end_location_label'] ?: 'Drop-off location unavailable');
    $notification['total_fare'] = (float) $notification['total_fare'];
    $notification['total_km'] = (float) $notification['total_km'];
}
unset($notification);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'notifications' => $notifications], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
