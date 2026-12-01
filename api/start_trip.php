<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/FareCalculator.php';
require_once __DIR__ . '/../includes/Privacy.php';
require_once __DIR__ . '/../includes/PanaboLocations.php';

$passenger = requireWayfareRole('passenger', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') wayfareJsonError(405, 'POST is required.');
ensureWayfareCsrf(true);
$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

$bodyNumber = trim((string) ($input['body_number'] ?? ''));
$fareType = (string) ($input['fare_type'] ?? 'regular');
$latitude = filter_var($input['start_lat'] ?? null, FILTER_VALIDATE_FLOAT);
$longitude = filter_var($input['start_lng'] ?? null, FILTER_VALIDATE_FLOAT);
$hasStartLocation = $latitude !== false && $longitude !== false;
$invalidStartLocation = (($input['start_lat'] ?? null) !== null && $latitude === false)
    || (($input['start_lng'] ?? null) !== null && $longitude === false);

try {
    $db = wayfareDatabase();
    $db->beginTransaction();
    $passengerLock = $db->prepare('SELECT id FROM users WHERE id=:passenger_id AND role=\'passenger\' AND is_active=1 FOR UPDATE');
    $passengerLock->execute(['passenger_id' => $passenger['id']]);
    $active = $db->prepare("SELECT rb.id,rb.trip_reference,rb.status,rb.body_number AS trip_body_number,rb.fare_type,rb.passenger_type,
            rb.total_km,rb.total_fare,rb.base_fare_applied,rb.succeeding_amount,rb.discount_rate_applied,rb.started_at,rb.start_lat,rb.start_lng,rb.start_location_label,rb.end_location_label,
            CASE WHEN rb.status='in_transit' THEN rb.current_lat ELSE NULL END AS trip_current_lat,
            CASE WHEN rb.status='in_transit' THEN rb.current_lng ELSE NULL END AS trip_current_lng,d.toda_affiliation
        FROM ride_requests rb LEFT JOIN driver_profiles d ON d.user_id=rb.driver_id
        WHERE rb.passenger_id=:passenger_id AND rb.status IN ('in_transit','active','awaiting_payment')
        ORDER BY CASE rb.status WHEN 'in_transit' THEN 0 ELSE 1 END,rb.started_at DESC,rb.id DESC LIMIT 1 FOR UPDATE");
    $active->execute(['passenger_id' => $passenger['id']]);
    $activeTrip = $active->fetch();
    if ($activeTrip) {
        $activeTrip['id'] = (int) $activeTrip['id'];
        $activeTrip['total_km'] = (float) $activeTrip['total_km'];
        $activeTrip['total_fare'] = (float) $activeTrip['total_fare'];
        $db->rollBack();
        http_response_code(409);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'You already have an active trip.', 'active_trip' => $activeTrip], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }
    if ($bodyNumber === '' || mb_strlen($bodyNumber) > 20) {
        $db->rollBack();
        wayfareJsonError(422, 'Enter the tricycle body or MTOP number.');
    }
    if (!in_array($fareType, ['regular', 'discounted'], true)) {
        $db->rollBack();
        wayfareJsonError(422, 'Choose Regular or Student / Senior / PWD (20% discount).');
    }
    if ($invalidStartLocation || ($latitude !== false xor $longitude !== false)
        || ($hasStartLocation && ($latitude < 7.15 || $latitude > 7.45 || $longitude < 125.50 || $longitude > 125.85))) {
        $db->rollBack();
        wayfareJsonError(422, 'The GPS coordinates are incomplete or outside the Panabo service area.');
    }
    $driverQuery = $db->prepare("SELECT u.id AS driver_id,dp.body_number,dp.toda_affiliation
        FROM driver_profiles dp JOIN users u ON u.id=dp.user_id
        WHERE (dp.body_number=:body_number OR dp.mtop_number=:mtop_number)
          AND dp.verification_status='verified' AND dp.is_online=1 AND u.role='driver' AND u.is_active=1
        LIMIT 1 FOR UPDATE");
    $driverQuery->execute(['body_number' => $bodyNumber, 'mtop_number' => $bodyNumber]);
    $driver = $driverQuery->fetch();
    if (!$driver) {
        $db->rollBack();
        wayfareJsonError(422, 'That body / MTOP number is not verified and online. Check the number with the driver.');
    }

    $matrix = FareCalculator::activeMatrix($db);
    if (!$matrix) {
        $db->rollBack();
        wayfareJsonError(409, 'No active fare matrix is available. Ask an administrator to activate current rates.');
    }
    $passengerType = $fareType === 'regular' ? 'regular' : 'student';
    $initialQuote = FareCalculator::quoteDistance($matrix, 0.01, $passengerType);
    $initialFare = (float) $initialQuote['fare_amount'];
    $insert = $db->prepare("INSERT INTO ride_requests
        (passenger_id,driver_id,body_number,route_id,origin_point_id,destination_point_id,passenger_type,fare_type,distance_km,
         base_fare_applied,succeeding_amount,discount_rate_applied,fare_amount,fare_matrix_id,status,started_at,start_lat,start_lng,
         start_location_label,current_lat,current_lng,location_updated_at,total_km,total_fare)
        VALUES (:passenger_id,:driver_id,:body_number,NULL,NULL,NULL,:passenger_type,:fare_type,0,:base,:succeeding,:discount,
         :fare,:matrix,'in_transit',NOW(),:start_lat,:start_lng,:start_label,:current_lat,:current_lng,NOW(),0,:total_fare)");
    $startLabel = $hasStartLocation
        ? wayfarePanaboTripLabel($db, (float) $latitude, (float) $longitude)
        : 'Pickup location unavailable - awaiting GPS fix';
    $insert->execute([
        'passenger_id' => $passenger['id'], 'driver_id' => $driver['driver_id'], 'body_number' => $driver['body_number'],
        'passenger_type' => $passengerType, 'fare_type' => $fareType, 'base' => $initialQuote['base_fare'],
        'succeeding' => 0, 'discount' => $initialQuote['discount_rate'], 'fare' => $initialFare, 'matrix' => $matrix['id'],
        'start_lat' => $hasStartLocation ? $latitude : null, 'start_lng' => $hasStartLocation ? $longitude : null, 'start_label' => $startLabel,
        'current_lat' => $hasStartLocation ? $latitude : null, 'current_lng' => $hasStartLocation ? $longitude : null,
        'total_fare' => $initialFare,
    ]);
    $rideId = (int) $db->lastInsertId();
    if ($hasStartLocation) {
        $trackStart = $db->prepare('INSERT INTO ride_track_points (ride_request_id,segment_number,latitude,longitude) VALUES (:ride_id,0,:latitude,:longitude)');
        $trackStart->execute(['ride_id' => $rideId, 'latitude' => $latitude, 'longitude' => $longitude]);
    }
    $reference = 'TRP-' . date('Ymd') . '-' . str_pad((string) $rideId, 6, '0', STR_PAD_LEFT);
    $setReference = $db->prepare('UPDATE ride_requests SET trip_reference=:reference WHERE id=:id AND passenger_id=:passenger_id');
    $setReference->execute(['reference' => $reference, 'id' => $rideId, 'passenger_id' => $passenger['id']]);
    $nameQuery = $db->prepare("SELECT name FROM users WHERE id=:id AND role='driver' LIMIT 1");
    $nameQuery->execute(['id' => $driver['driver_id']]);
    $maskedName = wayfareMaskedName($nameQuery->fetchColumn() ?: null);
    $db->commit();

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'message' => $hasStartLocation
        ? 'Passenger boarded. Live trip tracking has started.'
        : 'Passenger boarded. Waiting for a valid GPS fix to measure distance.', 'ride' => [
        'id' => $rideId, 'trip_reference' => $reference, 'status' => 'in_transit', 'driver_name' => $maskedName,
        'body_number' => (string) $driver['body_number'], 'toda_affiliation' => (string) $driver['toda_affiliation'],
        'fare_type' => $fareType, 'passenger_type' => $passengerType, 'total_km' => 0.0, 'total_fare' => $initialFare,
        'started_at' => date('Y-m-d H:i:s'), 'start_lat' => $hasStartLocation ? (float) $latitude : null, 'start_lng' => $hasStartLocation ? (float) $longitude : null,
        'trip_current_lat' => $hasStartLocation ? (float) $latitude : null, 'trip_current_lng' => $hasStartLocation ? (float) $longitude : null, 'start_location_label' => $startLabel,
    ]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException|DomainException $exception) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    wayfareJsonError(422, $exception->getMessage());
} catch (Throwable $exception) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('WayFare direct boarding failed: ' . $exception->getMessage());
    wayfareJsonError(500, 'Boarding could not be confirmed. Please check the number and try again.');
}
