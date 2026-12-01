<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/FareCalculator.php';
require_once __DIR__ . '/../includes/FareSummary.php';

$driver = requireWayfareRole('driver', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') wayfareJsonError(405, 'POST is required.');
ensureWayfareCsrf(true);
$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) $payload = $_POST;
$rideId = filter_var($payload['ride_request_id'] ?? null, FILTER_VALIDATE_INT);
if (!$rideId || $rideId < 1) wayfareJsonError(422, 'Choose a valid completed ride.');

try {
    $db = wayfareDatabase();
    $db->beginTransaction();
    $query = $db->prepare("SELECT rb.*,r.route_name,op.point_name AS origin_name,dp.point_name AS destination_name,p.name AS passenger_name
        FROM ride_bookings rb LEFT JOIN routes r ON r.id=rb.route_id
        LEFT JOIN route_passing_points op ON op.id=rb.origin_point_id LEFT JOIN route_passing_points dp ON dp.id=rb.destination_point_id
        JOIN users p ON p.id=rb.passenger_id WHERE rb.id=:id AND rb.driver_id=:driver_id FOR UPDATE");
    $query->execute(['id' => $rideId, 'driver_id' => $driver['id']]);
    $trip = $query->fetch();
    if (!$trip) {
        $db->rollBack();
        wayfareJsonError(403, 'This trip is not assigned to your account.');
    }
    if ($trip['status'] !== 'awaiting_payment') {
        $db->rollBack();
        wayfareJsonError(409, 'This ride is not waiting for your cash confirmation.');
    }
    $update = $db->prepare("UPDATE ride_bookings SET status='completed',payment_confirmed_at=NOW(),completed_at=NOW() WHERE id=:id AND driver_id=:driver_id AND status='awaiting_payment'");
    $update->execute(['id' => $rideId, 'driver_id' => $driver['id']]);
    if (!$update->rowCount()) throw new DomainException('The cash confirmation was already recorded.');

    $routeName = $trip['route_name'] ?: 'GPS trip';
    $originName = $trip['origin_name'] ?: ($trip['start_location_label'] ?: 'Pickup location unavailable');
    $destinationName = $trip['destination_name'] ?: ($trip['end_location_label'] ?: 'Drop-off location unavailable');
    $log = $db->prepare("INSERT INTO fare_logs
        (user_id,user_role,ride_request_id,body_number,fare_type,route_id,origin_point_id,destination_point_id,passenger_type,distance_km,base_fare_applied,succeeding_amount,discount_rate_applied,fare_amount,fare_matrix_id,trip_label,trip_origin,trip_destination)
        VALUES (:user_id,:role,:ride_request_id,:body_number,:fare_type,:route_id,:origin_id,:destination_id,:passenger_type,:distance,:base,:succeeding,:discount,:fare,:matrix,:label,:origin_name,:destination_name)");
    foreach ([['id' => $trip['passenger_id'], 'role' => 'passenger'], ['id' => $trip['driver_id'], 'role' => 'driver']] as $owner) {
        $log->execute([
            'user_id' => $owner['id'], 'role' => $owner['role'], 'ride_request_id' => $rideId, 'body_number' => $trip['body_number'], 'fare_type' => $trip['fare_type'], 'route_id' => $trip['route_id'],
            'origin_id' => $trip['origin_point_id'], 'destination_id' => $trip['destination_point_id'],
            'passenger_type' => $trip['passenger_type'], 'distance' => $trip['total_km'],
            'base' => $trip['base_fare_applied'], 'succeeding' => $trip['succeeding_amount'],
            'discount' => $trip['discount_rate_applied'], 'fare' => $trip['total_fare'], 'matrix' => $trip['fare_matrix_id'],
            'label' => $routeName, 'origin_name' => $originName, 'destination_name' => $destinationName,
        ]);
    }
    $remainingTrips = $db->prepare("SELECT 1 FROM ride_requests WHERE driver_id=:driver_id AND status IN ('in_progress','in_transit') LIMIT 1");
    $remainingTrips->execute(['driver_id' => $driver['id']]);
    if (!$remainingTrips->fetchColumn()) {
        $clearLocation = $db->prepare('UPDATE driver_profiles SET last_latitude=NULL,last_longitude=NULL,location_updated_at=NULL WHERE user_id=:driver_id');
        $clearLocation->execute(['driver_id' => $driver['id']]);
    }
    $db->commit();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => true, 'message' => 'Trip Completed & Logged. Cash payment confirmed.',
        'record' => ['id' => (int) $rideId, 'created_at' => date('Y-m-d H:i:s'), 'route_name' => $routeName, 'origin_name' => $originName, 'destination_name' => $destinationName, 'distance_km' => (float) $trip['total_km'], 'passenger_type' => $trip['passenger_type'], 'fare_type' => $trip['fare_type'], 'body_number' => $trip['body_number'], 'fare_amount' => (float) $trip['total_fare']],
        'summary' => wayfareFareSummary($db, (int) $driver['id'], 'driver'),
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (DomainException $exception) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    wayfareJsonError(409, $exception->getMessage());
} catch (Throwable $exception) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('WayFare cash confirmation failed: ' . $exception->getMessage());
    wayfareJsonError(500, 'Cash confirmation could not be saved. Please try again.');
}
