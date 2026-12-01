<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/FareCalculator.php';
require_once __DIR__ . '/../includes/FareSummary.php';
require_once __DIR__ . '/../includes/Privacy.php';

$user = requireWayfareRole(null, true);
$db = wayfareDatabase();

function rideRequestRows(PDO $db, array $user): array
{
    $common = "SELECT rr.id,rr.route_id,rr.origin_point_id,rr.destination_point_id,rr.created_at,rr.updated_at,rr.status,rr.passenger_type,rr.distance_km,rr.total_km,rr.fare_amount,rr.total_fare,rr.base_fare_applied,rr.succeeding_amount,rr.discount_rate_applied,rr.fare_matrix_id,fm.discounted_base_fare,rr.ended_at,rr.payment_confirmed_at,rr.started_at,rr.completed_at,rr.start_lat,rr.start_lng,rr.start_location_label,rr.end_location_label,rr.body_number AS trip_body_number,
            r.route_name,op.point_name AS origin_name,dp.point_name AS destination_name,
            pu.name AS passenger_name,du.name AS driver_name,d.body_number,d.toda_affiliation,
            rr.trip_reference,rr.fare_type,rr.body_number AS trip_body_number,rr.current_lat AS trip_current_lat,rr.current_lng AS trip_current_lng,
            CASE WHEN rr.status IN ('in_progress','in_transit','active') AND d.location_updated_at >= NOW() - INTERVAL 45 SECOND THEN d.last_latitude ELSE NULL END AS driver_latitude,
            CASE WHEN rr.status IN ('in_progress','in_transit','active') AND d.location_updated_at >= NOW() - INTERVAL 45 SECOND THEN d.last_longitude ELSE NULL END AS driver_longitude
        FROM ride_requests rr LEFT JOIN routes r ON r.id=rr.route_id
        JOIN fare_matrices fm ON fm.id=rr.fare_matrix_id
        LEFT JOIN route_passing_points op ON op.id=rr.origin_point_id
        LEFT JOIN route_passing_points dp ON dp.id=rr.destination_point_id
        JOIN users pu ON pu.id=rr.passenger_id
        LEFT JOIN users du ON du.id=rr.driver_id LEFT JOIN driver_profiles d ON d.user_id=rr.driver_id";
    if ($user['role'] === 'passenger') {
        $query = $db->prepare($common . ' WHERE rr.passenger_id=:id ORDER BY rr.created_at DESC LIMIT 30');
        $query->execute(['id' => $user['id']]);
        $rows = $query->fetchAll();
        foreach ($rows as &$row) {
            $row['driver_name'] = $row['driver_name'] === null ? null : wayfareMaskedName($row['driver_name']);
            $row['route_name'] = $row['route_name'] ?: 'GPS trip';
            $row['origin_name'] = $row['origin_name'] ?: 'Panabo pickup';
            $row['destination_name'] = $row['destination_name'] ?: 'Passenger stop';
            unset($row['passenger_name']);
            if (!in_array($row['status'], ['in_transit', 'active'], true)) unset($row['trip_current_lat'], $row['trip_current_lng']);
        }
        unset($row);
        return $rows;
    }
    if ($user['role'] === 'driver') {
        $profile = $db->prepare('SELECT verification_status FROM driver_profiles WHERE user_id=:id');
        $profile->execute(['id' => $user['id']]);
        if ($profile->fetchColumn() !== 'verified') return ['available' => [], 'mine' => []];
        $online = $db->prepare('SELECT is_online FROM driver_profiles WHERE user_id=:id');
        $online->execute(['id' => $user['id']]);
        $available = $online->fetchColumn() ? $db->query($common . " WHERE rr.status='pending' AND pu.is_active=1 ORDER BY rr.created_at ASC LIMIT 50")->fetchAll() : [];
        $mine = $db->prepare($common . ' WHERE rr.driver_id=:id ORDER BY rr.created_at DESC LIMIT 30');
        $mine->execute(['id' => $user['id']]);
        $mineRows = $mine->fetchAll();
        foreach ($available as &$row) {
            $row['passenger_name'] = wayfareMaskedName($row['passenger_name'] ?? null);
            unset($row['barangay'], $row['driver_name'], $row['trip_current_lat'], $row['trip_current_lng']);
        }
        unset($row);
        foreach ($mineRows as &$row) {
            $row['passenger_name'] = wayfareMaskedName($row['passenger_name'] ?? null);
            unset($row['barangay'], $row['driver_name'], $row['trip_current_lat'], $row['trip_current_lng']);
        }
        unset($row);
        return ['available' => $available, 'mine' => $mineRows];
    }
    wayfareJsonError(403, 'Only passengers and drivers can view ride requests.');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    $availableDrivers = [];
    $period = (string) ($_GET['period'] ?? 'all');
    if (!in_array($period, ['day', 'week', 'month', 'all'], true)) $period = 'all';
    $historySql = "SELECT ride_request_id,created_at,distance_km,fare_type,fare_amount,body_number,trip_origin,trip_destination FROM fare_logs WHERE user_id=:id AND user_role=:role AND ride_request_id IS NOT NULL";
    $historyParams = ['id' => $user['id'], 'role' => $user['role']];
    if ($period !== 'all') {
        [$historyFrom, $historyUntil] = FareCalculator::periodBounds($period);
        $historySql .= ' AND created_at>=:from_date AND created_at<:until_date';
        $historyParams += ['from_date' => $historyFrom, 'until_date' => $historyUntil];
    }
    $historySql .= ' ORDER BY created_at DESC LIMIT 100';
    $historyQuery = $db->prepare($historySql);
    $historyQuery->execute($historyParams);
    // Driver locations are returned only inside the passenger's assigned in-progress booking row.
    $response = ['ok' => true, 'requests' => rideRequestRows($db, $user), 'available_drivers' => $availableDrivers, 'history' => $historyQuery->fetchAll()];
    $response['summary'] = wayfareFareSummary($db, (int) $user['id'], (string) $user['role']);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') wayfareJsonError(405, 'POST is required.');
ensureWayfareCsrf(true);
$action = (string) ($_POST['action'] ?? '');

try {
    if ($action === 'create') {
        if ($user['role'] !== 'passenger') wayfareJsonError(403, 'Only passengers can request a ride.');
        $routeId = filter_var($_POST['route_id'] ?? null, FILTER_VALIDATE_INT);
        $originId = filter_var($_POST['origin_point_id'] ?? null, FILTER_VALIDATE_INT);
        $destinationId = filter_var($_POST['destination_point_id'] ?? null, FILTER_VALIDATE_INT);
        $type = (string) ($_POST['passenger_type'] ?? 'regular');
        if (!$routeId || !$originId || !$destinationId) wayfareJsonError(422, 'Choose a route, origin, and destination first.');
        $quote = FareCalculator::calculate($db, $routeId, $originId, $destinationId, $type);
        $db->beginTransaction();
        $passengerLock = $db->prepare('SELECT id FROM users WHERE id=:id FOR UPDATE');
        $passengerLock->execute(['id' => $user['id']]);
        $existing = $db->prepare("SELECT id FROM ride_requests WHERE passenger_id=:id AND status IN ('pending','accepted','arrived','in_progress','awaiting_payment') LIMIT 1 FOR UPDATE");
        $existing->execute(['id' => $user['id']]);
        if ($existing->fetchColumn()) {
            $db->rollBack();
            wayfareJsonError(409, 'You already have a ride request or active trip. Finish or cancel it before booking again.');
        }
        $insert = $db->prepare("INSERT INTO ride_requests (passenger_id,route_id,origin_point_id,destination_point_id,passenger_type,distance_km,base_fare_applied,succeeding_amount,discount_rate_applied,fare_amount,fare_matrix_id)
            VALUES (:passenger,:route,:origin,:destination,:type,:distance,:base,:succeeding,:discount,:fare,:matrix)");
        $insert->execute([
            'passenger' => $user['id'], 'route' => $routeId, 'origin' => $originId, 'destination' => $destinationId,
            'type' => $type, 'distance' => $quote['distance_km'], 'base' => $quote['base_fare'],
            'succeeding' => $quote['succeeding_amount'], 'discount' => $quote['discount_rate'],
            'fare' => $quote['fare_amount'], 'matrix' => $quote['matrix_id'],
        ]);
        $db->commit();
        $requestId = (int) $db->lastInsertId();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'message' => 'Ride request sent to available drivers.', 'request_id' => $requestId, 'requests' => rideRequestRows($db, $user)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'availability') {
        if ($user['role'] !== 'driver') wayfareJsonError(403, 'Only drivers can change ride availability.');
        $online = (string) ($_POST['is_online'] ?? '') === '1';
        if (!$online) {
            $active = $db->prepare("SELECT id FROM ride_requests WHERE driver_id=:id AND status IN ('accepted','arrived','in_progress','in_transit','awaiting_payment') LIMIT 1");
            $active->execute(['id' => $user['id']]);
            if ($active->fetchColumn()) wayfareJsonError(409, 'Complete your active trip before going offline.');
        }
        $profile = $db->prepare("UPDATE driver_profiles d JOIN users u ON u.id=d.user_id SET d.is_online=:online WHERE d.user_id=:id AND u.is_active=1 AND d.verification_status='verified'");
        $profile->execute(['online' => $online ? 1 : 0, 'id' => $user['id']]);
        if (!$profile->rowCount()) {
            $check = $db->prepare("SELECT verification_status FROM driver_profiles WHERE user_id=:id");
            $check->execute(['id' => $user['id']]);
            if ($online && $check->fetchColumn() !== 'verified') wayfareJsonError(403, 'Your MTOP profile must be verified before going online.');
        }
        if (!$online) {
            $clearLocation = $db->prepare('UPDATE driver_profiles SET last_latitude=NULL,last_longitude=NULL,location_updated_at=NULL WHERE user_id=:id');
            $clearLocation->execute(['id' => $user['id']]);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'is_online' => $online, 'requests' => rideRequestRows($db, $user)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'location') {
        if ($user['role'] !== 'driver') wayfareJsonError(403, 'Only drivers can publish their location.');
        $latitude = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $longitude = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($latitude === false || $longitude === false || $latitude < 7.15 || $latitude > 7.45 || $longitude < 125.50 || $longitude > 125.85) wayfareJsonError(422, 'The location must be inside the Panabo service area.');
        $update = $db->prepare("UPDATE driver_profiles d SET d.last_latitude=:lat,d.last_longitude=:lng,d.location_updated_at=NOW()
            WHERE d.user_id=:id AND d.is_online=1 AND EXISTS (SELECT 1 FROM ride_requests rr WHERE rr.driver_id=d.user_id AND rr.status IN ('in_progress','in_transit'))");
        $update->execute(['lat' => $latitude, 'lng' => $longitude, 'id' => $user['id']]);
        if (!$update->rowCount()) {
            $active = $db->prepare("SELECT 1 FROM driver_profiles WHERE user_id=:driver AND is_online=1 AND EXISTS (SELECT 1 FROM ride_requests WHERE driver_id=:ride_driver AND status IN ('in_progress','in_transit'))");
            $active->execute(['driver' => $user['id'], 'ride_driver' => $user['id']]);
            if (!$active->fetchColumn()) wayfareJsonError(409, 'Location sharing requires an active assigned ride.');
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true], JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'respond') {
        if ($user['role'] !== 'driver') wayfareJsonError(403, 'Only drivers can respond to ride requests.');
        $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
        $decision = (string) ($_POST['decision'] ?? '');
        if (!$requestId || !in_array($decision, ['accept', 'decline'], true)) wayfareJsonError(422, 'Choose accept or decline for a valid ride request.');
        $verified = $db->prepare("SELECT 1 FROM driver_profiles d JOIN users u ON u.id=d.user_id WHERE d.user_id=:id AND d.verification_status='verified' AND u.is_active=1");
        $verified->execute(['id' => $user['id']]);
        if (!$verified->fetchColumn()) wayfareJsonError(403, 'Your driver account must be active and verified before accepting rides.');
        $online = $db->prepare('SELECT is_online FROM driver_profiles WHERE user_id=:id');
        $online->execute(['id' => $user['id']]);
        if (!$online->fetchColumn()) wayfareJsonError(403, 'Go online before accepting a ride.');
        if ($decision === 'decline') {
            $respond = $db->prepare("UPDATE ride_requests SET status='declined',driver_response_at=NOW() WHERE id=:id AND status='pending'");
            $respond->execute(['id' => $requestId]);
            if (!$respond->rowCount()) wayfareJsonError(409, 'This request has already been answered or cancelled. Refresh the requests list.');
        } else {
            $db->beginTransaction();
            try {
                $driverLock = $db->prepare('SELECT user_id FROM driver_profiles WHERE user_id=:id AND is_online=1 FOR UPDATE');
                $driverLock->execute(['id' => $user['id']]);
                if (!$driverLock->fetchColumn()) throw new DomainException('Go online before accepting a ride.');
                $respond = $db->prepare("UPDATE ride_requests SET status='accepted',driver_id=:driver,driver_response_at=NOW() WHERE id=:id AND status='pending'");
                $respond->execute(['driver' => $user['id'], 'id' => $requestId]);
                if (!$respond->rowCount()) throw new DomainException('This request has already been answered or cancelled. Refresh the requests list.');
                $db->commit();
            } catch (Throwable $exception) {
                if ($db->inTransaction()) $db->rollBack();
                throw $exception;
            }
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'message' => $decision === 'accept' ? 'Ride accepted. The passenger can now see your driver details.' : 'Ride declined.', 'requests' => rideRequestRows($db, $user)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'progress') {
        if ($user['role'] !== 'driver') wayfareJsonError(403, 'Only the assigned driver can update trip progress.');
        $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
        $step = (string) ($_POST['step'] ?? '');
        if (!$requestId || !in_array($step, ['arrived', 'start'], true)) wayfareJsonError(422, 'The passenger ends the trip from their tracker; the driver cannot close it here.');
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT * FROM ride_requests WHERE id=:id AND driver_id=:driver FOR UPDATE');
            $lock->execute(['id' => $requestId, 'driver' => $user['id']]);
            $trip = $lock->fetch();
            if (!$trip) {
                $db->rollBack();
                wayfareJsonError(403, 'This ride is not assigned to your account.');
            }
            $transition = [
                'arrived' => ['accepted', "UPDATE ride_requests SET status='arrived',arrived_at=NOW() WHERE id=:id"],
                'start' => ['arrived', "UPDATE ride_requests SET status='in_progress',started_at=NOW() WHERE id=:id"],
            ][$step];
            if ($trip['status'] !== $transition[0]) throw new DomainException('Complete the previous trip step before continuing.');
            $update = $db->prepare($transition[1]);
            $update->execute(['id' => $requestId]);
            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) $db->rollBack();
            throw $exception;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'message' => ['arrived' => 'Passenger pickup marked as arrived.', 'start' => 'Trip started. The passenger can track and stop the ride.'][$step], 'requests' => rideRequestRows($db, $user)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    if ($action === 'cancel') {
        if ($user['role'] !== 'passenger') wayfareJsonError(403, 'Only the passenger who created a request can cancel it.');
        $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$requestId) wayfareJsonError(422, 'Choose a valid ride request.');
        $cancel = $db->prepare("UPDATE ride_requests SET status='cancelled' WHERE id=:id AND passenger_id=:passenger AND status='pending'");
        $cancel->execute(['id' => $requestId, 'passenger' => $user['id']]);
        if (!$cancel->rowCount()) {
            $owner = $db->prepare('SELECT passenger_id,status FROM ride_requests WHERE id=:id');
            $owner->execute(['id' => $requestId]);
            $record = $owner->fetch();
            if ($record && (int) $record['passenger_id'] !== (int) $user['id']) wayfareJsonError(403, 'This ride request does not belong to your account.');
            wayfareJsonError(409, 'Only a pending ride request can be cancelled.');
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'message' => 'Ride request cancelled.', 'requests' => rideRequestRows($db, $user)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }
    wayfareJsonError(422, 'Choose a valid ride request action.');
} catch (InvalidArgumentException|DomainException $exception) {
    wayfareJsonError(422, $exception->getMessage());
} catch (Throwable $exception) {
    error_log('WayFare ride request failed: ' . $exception->getMessage());
    wayfareJsonError(500, 'The ride request could not be processed. Please try again.');
}
