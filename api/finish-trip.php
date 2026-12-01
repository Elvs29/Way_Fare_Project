<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/FareCalculator.php';
require_once __DIR__ . '/../includes/PanaboLocations.php';

$actor = requireWayfareRole(null, true);
if (!in_array($actor['role'], ['passenger', 'driver'], true)) wayfareJsonError(403, 'Only a paired passenger or driver can end this trip.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') wayfareJsonError(405, 'POST is required.');
ensureWayfareCsrf(true);
$jsonInput = json_decode((string) file_get_contents('php://input'), true);
$input = array_merge($_POST, is_array($jsonInput) ? $jsonInput : []);
$rideId = filter_var($input['ride_request_id'] ?? null, FILTER_VALIDATE_INT);
$finalLatitude = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
$finalLongitude = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
$reportedDistance = filter_var($input['total_km'] ?? null, FILTER_VALIDATE_FLOAT);
if (!$rideId || $rideId < 1) wayfareJsonError(422, 'Choose your active trip before stopping.');

try {
    $db = wayfareDatabase();
    $db->beginTransaction();
    $ownerColumn = $actor['role'] === 'passenger' ? 'passenger_id' : 'driver_id';
    $bookingQuery = $db->prepare("SELECT rb.*,r.route_name,op.point_name AS origin_name,dp.point_name AS destination_name
        FROM ride_requests rb LEFT JOIN routes r ON r.id=rb.route_id
        LEFT JOIN route_passing_points op ON op.id=rb.origin_point_id
        LEFT JOIN route_passing_points dp ON dp.id=rb.destination_point_id
        WHERE rb.id=:id AND rb." . $ownerColumn . "=:owner_id FOR UPDATE");
    $bookingQuery->execute(['id' => $rideId, 'owner_id' => $actor['id']]);
    $booking = $bookingQuery->fetch();
    if (!$booking || !in_array($booking['status'], ['in_transit', 'active'], true) || empty($booking['driver_id'])) {
        $db->rollBack();
        wayfareJsonError(403, 'Only your own active paired trip can be stopped.');
    }
    $distance = (float) ($booking['total_km'] ?? 0);
    $lastSegment = null;
    // Include the passenger's latest coordinate directly in the end request. This
    // captures the final segment even when the last background sync is still pending.
    if ($actor['role'] === 'passenger' && $finalLatitude !== false && $finalLongitude !== false
        && $finalLatitude >= 7.15 && $finalLatitude <= 7.45 && $finalLongitude >= 125.50 && $finalLongitude <= 125.85) {
        $previousLatitude = $booking['current_lat'] ?? $booking['start_lat'];
        $previousLongitude = $booking['current_lng'] ?? $booking['start_lng'];
        if ($previousLatitude !== null && $previousLongitude !== null) {
            $rad = static fn(float $degree): float => $degree * M_PI / 180;
            $a = sin($rad((float) $finalLatitude - (float) $previousLatitude) / 2) ** 2
                + cos($rad((float) $previousLatitude)) * cos($rad((float) $finalLatitude))
                * sin($rad((float) $finalLongitude - (float) $previousLongitude) / 2) ** 2;
            $lastSegment = 6371 * 2 * atan2(sqrt($a), sqrt(max(0, 1 - $a)));
            if ($lastSegment >= 0.003 && $lastSegment <= 1) $distance += $lastSegment;
        }
    }
    // The browser keeps a cumulative Haversine total while sync calls are queued.
    // Use that bounded total as a fallback if one or more location posts failed.
    if ($actor['role'] === 'passenger' && $reportedDistance !== false && is_finite((float) $reportedDistance)
        && $reportedDistance >= $distance && $reportedDistance <= 100) {
        $distance = (float) $reportedDistance;
    }
    $hasFinalLocation = $finalLatitude !== false && $finalLongitude !== false
        && $finalLatitude >= 7.15 && $finalLatitude <= 7.45 && $finalLongitude >= 125.50 && $finalLongitude <= 125.85;
    $storedLat = $booking['current_lat'] ?? $booking['start_lat'] ?? null;
    $storedLng = $booking['current_lng'] ?? $booking['start_lng'] ?? null;
    $hasStoredLocation = $storedLat !== null && $storedLng !== null;
    $endLabel = ($hasFinalLocation || $hasStoredLocation)
        ? wayfarePanaboTripLabel($db, $hasFinalLocation ? (float) $finalLatitude : (float) $storedLat, $hasFinalLocation ? (float) $finalLongitude : (float) $storedLng)
        : 'Drop-off location unavailable - GPS not recorded';
    $distance = round(max(0.01, $distance), 4);
    $matrix = FareCalculator::activeMatrix($db);
    if ($matrix) {
        $quote = FareCalculator::quoteDistance($matrix, $distance, (string) $booking['passenger_type']);
        $matrixId = (int) $matrix['id'];
    } else {
        // An unavailable tariff must not strand a trip. Preserve the last server-
        // calculated fare and matrix snapshot already stored on this booking.
        $quote = [
            'fare_amount' => (float) ($booking['total_fare'] ?? $booking['fare_amount'] ?? 0),
            'base_fare' => (float) ($booking['base_fare_applied'] ?? 0),
            'succeeding_amount' => (float) ($booking['succeeding_amount'] ?? 0),
            'discount_rate' => (float) ($booking['discount_rate_applied'] ?? 0),
            'discount_amount' => 0.0,
        ];
        $matrixId = (int) $booking['fare_matrix_id'];
    }
    $update = $db->prepare("UPDATE ride_requests SET status='awaiting_payment',distance_km=:distance,total_km=:total_km,
        fare_amount=:fare,total_fare=:total_fare,base_fare_applied=:base,succeeding_amount=:succeeding,end_location_label=:end_label,
        discount_rate_applied=:discount,fare_matrix_id=:matrix,ended_at=NOW(),current_lat=NULL,current_lng=NULL,location_updated_at=NULL
        WHERE id=:id AND passenger_id=:passenger_id AND driver_id=:driver_id AND status IN ('in_transit','active')");
    $update->execute([
        'distance' => $distance, 'total_km' => $distance, 'fare' => $quote['fare_amount'], 'total_fare' => $quote['fare_amount'],
        'base' => $quote['base_fare'], 'succeeding' => $quote['succeeding_amount'], 'end_label' => $endLabel, 'discount' => $quote['discount_rate'],
        'matrix' => $matrixId, 'id' => $rideId, 'passenger_id' => $booking['passenger_id'], 'driver_id' => $booking['driver_id'],
    ]);
    if (!$update->rowCount()) {
        $db->rollBack();
        wayfareJsonError(409, 'This trip has already been stopped. Refresh its status.');
    }
    if ($actor['role'] === 'passenger' && $hasFinalLocation && ($lastSegment === null || $lastSegment <= 1)) {
        $lastPointQuery = $db->prepare('SELECT segment_number,latitude,longitude FROM ride_track_points WHERE ride_request_id=:ride_id ORDER BY id DESC LIMIT 1');
        $lastPointQuery->execute(['ride_id' => $rideId]);
        $lastPoint = $lastPointQuery->fetch();
        $differentPoint = !$lastPoint || abs((float) $lastPoint['latitude'] - (float) $finalLatitude) > 0.0000001
            || abs((float) $lastPoint['longitude'] - (float) $finalLongitude) > 0.0000001;
        if ($differentPoint && (!$lastPoint || $lastSegment === null || $lastSegment >= 0.003)) {
            $trackEnd = $db->prepare('INSERT INTO ride_track_points (ride_request_id,segment_number,latitude,longitude) VALUES (:ride_id,:segment_number,:latitude,:longitude)');
            $trackEnd->execute(['ride_id' => $rideId, 'segment_number' => $lastPoint ? (int) $lastPoint['segment_number'] : 0,
                'latitude' => $finalLatitude, 'longitude' => $finalLongitude]);
        }
    }
    $remainingTrips = $db->prepare("SELECT 1 FROM ride_requests WHERE driver_id=:driver_id AND status IN ('in_progress','in_transit') LIMIT 1");
    $remainingTrips->execute(['driver_id' => $booking['driver_id']]);
    if (!$remainingTrips->fetchColumn()) {
        $clearLocation = $db->prepare('UPDATE driver_profiles SET last_latitude=NULL,last_longitude=NULL,location_updated_at=NULL WHERE user_id=:driver_id');
        $clearLocation->execute(['driver_id' => $booking['driver_id']]);
    }
    $db->commit();

    $seconds = max(0, time() - strtotime((string) $booking['started_at']));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true, 'ok' => true, 'awaiting_payment' => true, 'ride_request_id' => (int) $rideId,
        'message' => 'Waiting for Driver Cash Confirmation.',
        'elapsed_label' => sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60),
        'record' => ['id' => (int) $rideId, 'created_at' => date('Y-m-d H:i:s'), 'route_name' => $booking['route_name'] ?: 'GPS trip',
            'origin_name' => $booking['origin_name'] ?: ($booking['start_location_label'] ?: 'Panabo pickup'), 'destination_name' => $booking['destination_name'] ?: $endLabel, 'distance_km' => $distance,
            'start_location_label' => $booking['start_location_label'] ?: 'Panabo City - pickup point', 'end_location_label' => $endLabel,
            'passenger_type' => $booking['passenger_type'], 'fare_type' => $booking['fare_type'], 'body_number' => $booking['body_number'], 'fare_amount' => (float) $quote['fare_amount']],
        'breakdown' => ['base_fare' => $quote['base_fare'], 'succeeding_amount' => $quote['succeeding_amount'],
            'discount_amount' => $quote['discount_amount'], 'discount_rate' => $quote['discount_rate'], 'total_fare' => $quote['fare_amount']],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException|DomainException $exception) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    wayfareJsonError(422, $exception->getMessage());
} catch (Throwable $exception) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('WayFare trip end failed: ' . $exception->getMessage());
    wayfareJsonError(500, 'Trip could not be stopped. Please try again.');
}
