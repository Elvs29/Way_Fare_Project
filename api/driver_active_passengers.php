<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/Privacy.php';

$driver = requireWayfareRole('driver', true);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') wayfareJsonError(405, 'GET is required.');
$db = wayfareDatabase();
$query = $db->prepare("SELECT rb.id AS ride_request_id,rb.trip_reference,rb.fare_type,rb.passenger_type,rb.total_km,rb.total_fare,
        rb.started_at,rb.updated_at,rb.route_id,rb.origin_point_id,rb.destination_point_id,rb.start_location_label,rb.end_location_label,
        p.name AS passenger_name,r.route_name,op.point_name AS origin_name,dp.point_name AS destination_name
    FROM ride_bookings rb JOIN users p ON p.id=rb.passenger_id
    LEFT JOIN routes r ON r.id=rb.route_id
    LEFT JOIN route_passing_points op ON op.id=rb.origin_point_id
    LEFT JOIN route_passing_points dp ON dp.id=rb.destination_point_id
    WHERE rb.driver_id=:driver_id AND rb.status IN ('in_transit','active')
    ORDER BY rb.started_at ASC,rb.id ASC");
$query->execute(['driver_id' => $driver['id']]);
$passengers = $query->fetchAll();
foreach ($passengers as &$passenger) {
    $passenger['passenger_name'] = wayfareMaskedName($passenger['passenger_name']);
    $passenger['ride_request_id'] = (int) $passenger['ride_request_id'];
    $passenger['total_km'] = (float) $passenger['total_km'];
    $passenger['total_fare'] = (float) $passenger['total_fare'];
    $passenger['fare_label'] = $passenger['fare_type'] === 'regular' ? 'Regular' : 'Student / Senior / PWD (20% Off)';
    $passenger['route_name'] = $passenger['route_name'] ?: 'GPS trip';
    $passenger['origin_name'] = $passenger['start_location_label'] ?: ($passenger['origin_name'] ?: 'Pickup location unavailable');
    $passenger['destination_name'] = $passenger['end_location_label'] ?: ($passenger['destination_name'] ?: 'Drop-off pending');
    unset($passenger['route_id'], $passenger['origin_point_id'], $passenger['destination_point_id']);
}
unset($passenger);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'passengers' => $passengers], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
