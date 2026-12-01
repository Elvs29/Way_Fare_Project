<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/FareCalculator.php';
require_once __DIR__ . '/../includes/PanaboLocations.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Keep the existing role-specific ride request feed available to the portals.
    require __DIR__ . '/ride-requests.php';
}

$passenger = requireWayfareRole('passenger', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') wayfareJsonError(405, 'POST is required.');
ensureWayfareCsrf(true);
$jsonInput = json_decode((string) file_get_contents('php://input'), true);
$input = array_merge($_POST, is_array($jsonInput) ? $jsonInput : []);
$rideId = filter_var($input['ride_request_id'] ?? null, FILTER_VALIDATE_INT);
$latitude = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
$longitude = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
$rebaseLocation = filter_var($input['rebase_location'] ?? false, FILTER_VALIDATE_BOOLEAN);
if (!$rideId || $rideId < 1) wayfareJsonError(422, 'Choose your active trip.');
if ($latitude === false || $longitude === false || $latitude < 7.15 || $latitude > 7.45 || $longitude < 125.50 || $longitude > 125.85) {
    wayfareJsonError(422, 'The location must remain inside the Panabo service area.');
}

$haversine = static function (float $lat1, float $lng1, float $lat2, float $lng2): float {
    $rad = static fn(float $degree): float => $degree * M_PI / 180;
    $a = sin($rad($lat2 - $lat1) / 2) ** 2 + cos($rad($lat1)) * cos($rad($lat2)) * sin($rad($lng2 - $lng1) / 2) ** 2;
    return 6371 * 2 * atan2(sqrt($a), sqrt(max(0, 1 - $a)));
};

try {
    $db = wayfareDatabase();
    $db->beginTransaction();
    $bookingQuery = $db->prepare("SELECT id,passenger_id,driver_id,passenger_type,total_km,start_lat,start_lng,start_location_label,current_lat,current_lng,status
        FROM ride_requests WHERE id=:id AND passenger_id=:passenger_id FOR UPDATE");
    $bookingQuery->execute(['id' => $rideId, 'passenger_id' => $passenger['id']]);
    $booking = $bookingQuery->fetch();
    if (!$booking || !in_array($booking['status'], ['in_transit', 'active'], true) || empty($booking['driver_id'])) {
        $db->rollBack();
        wayfareJsonError(403, 'Only your own active paired trip can sync location.');
    }

    $previousLat = (float) ($booking['current_lat'] ?? $booking['start_lat']);
    $previousLng = (float) ($booking['current_lng'] ?? $booking['start_lng']);
    $segment = $haversine($previousLat, $previousLng, (float) $latitude, (float) $longitude);
    if (!$rebaseLocation && $segment > 1) {
        $db->rollBack();
        wayfareJsonError(422, 'A location jump was too large to count as a trip segment.');
    }
    $totalKm = round((float) $booking['total_km'] + (!$rebaseLocation && $segment >= 0.003 ? $segment : 0), 4);
    if ($totalKm > 100) {
        $db->rollBack();
        wayfareJsonError(422, 'Trip distance is outside the supported Panabo range.');
    }
    $matrix = FareCalculator::activeMatrix($db);
    if (!$matrix) {
        $db->rollBack();
        wayfareJsonError(409, 'No active fare matrix is available.');
    }
    $quote = FareCalculator::quoteDistance($matrix, max(0.01, $totalKm), (string) $booking['passenger_type']);
    $pickupSync = '';
    $pickupParameters = [];
    if ($rebaseLocation && ($booking['start_lat'] === null || $booking['start_lng'] === null)) {
        $pickupSync = ',start_lat=:start_lat,start_lng=:start_lng,start_location_label=:start_label';
        $pickupParameters = [
            'start_lat' => $latitude, 'start_lng' => $longitude,
            'start_label' => wayfarePanaboTripLabel($db, (float) $latitude, (float) $longitude),
        ];
    }
    $sync = $db->prepare("UPDATE ride_requests SET current_lat=:latitude,current_lng=:longitude,location_updated_at=NOW(){$pickupSync},
        total_km=:total_km,distance_km=:distance_km,total_fare=:total_fare,fare_amount=:fare_amount,base_fare_applied=:base,
        succeeding_amount=:succeeding,discount_rate_applied=:discount,fare_matrix_id=:matrix
        WHERE id=:id AND passenger_id=:passenger_id AND driver_id=:driver_id AND status IN ('in_transit','active')");
    $sync->execute(array_merge([
        'latitude' => $latitude, 'longitude' => $longitude, 'total_km' => $totalKm, 'distance_km' => $totalKm,
        'total_fare' => $quote['fare_amount'], 'fare_amount' => $quote['fare_amount'], 'base' => $quote['base_fare'], 'succeeding' => $quote['succeeding_amount'],
        'discount' => $quote['discount_rate'], 'matrix' => (int) $matrix['id'], 'id' => $rideId,
        'passenger_id' => $passenger['id'], 'driver_id' => $booking['driver_id'],
    ], $pickupParameters));
    $lastPointQuery = $db->prepare('SELECT segment_number,latitude,longitude FROM ride_track_points WHERE ride_request_id=:ride_id ORDER BY id DESC LIMIT 1');
    $lastPointQuery->execute(['ride_id' => $rideId]);
    $lastPoint = $lastPointQuery->fetch();
    $differentPoint = !$lastPoint || abs((float) $lastPoint['latitude'] - (float) $latitude) > 0.0000001
        || abs((float) $lastPoint['longitude'] - (float) $longitude) > 0.0000001;
    if ($differentPoint && ($rebaseLocation || !$lastPoint || $segment >= 0.003)) {
        $segmentNumber = $lastPoint ? (int) $lastPoint['segment_number'] + ($rebaseLocation ? 1 : 0) : 0;
        $trackPoint = $db->prepare('INSERT INTO ride_track_points (ride_request_id,segment_number,latitude,longitude) VALUES (:ride_id,:segment_number,:latitude,:longitude)');
        $trackPoint->execute(['ride_id' => $rideId, 'segment_number' => $segmentNumber, 'latitude' => $latitude, 'longitude' => $longitude]);
    }
    $db->commit();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'ok' => true, 'total_km' => $totalKm, 'total_fare' => (float) $quote['fare_amount']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException|DomainException $exception) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    wayfareJsonError(422, $exception->getMessage());
} catch (Throwable $exception) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('WayFare trip location sync failed: ' . $exception->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'ok' => false, 'message' => 'Location sync is temporarily unavailable. Tracking will continue on this device.'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}
