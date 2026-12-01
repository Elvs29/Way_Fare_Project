<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';

$user = requireWayfareRole(null, true);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') wayfareJsonError(405, 'GET is required.');
if (!in_array($user['role'], ['passenger', 'driver'], true)) wayfareJsonError(403, 'Only a trip participant can view its trail.');
$rideId = filter_var($_GET['ride_request_id'] ?? null, FILTER_VALIDATE_INT);
if (!$rideId || $rideId < 1) wayfareJsonError(422, 'Choose a completed trip.');

try {
    $db = wayfareDatabase();
    $tripQuery = $db->prepare("SELECT rr.id,rr.total_km,rr.start_location_label,rr.end_location_label
        FROM ride_requests rr
        WHERE rr.id=:ride_id AND rr.status='completed'
          AND EXISTS (SELECT 1 FROM fare_logs fl WHERE fl.ride_request_id=rr.id AND fl.user_id=:user_id AND fl.user_role=:role)
        LIMIT 1");
    $tripQuery->execute(['ride_id' => $rideId, 'user_id' => $user['id'], 'role' => $user['role']]);
    $trip = $tripQuery->fetch();
    if (!$trip) wayfareJsonError(404, 'Completed trip trail was not found.');

    $pointsQuery = $db->prepare('SELECT segment_number,latitude,longitude FROM ride_track_points WHERE ride_request_id=:ride_id ORDER BY id ASC');
    $pointsQuery->execute(['ride_id' => $rideId]);
    $segments = [];
    foreach ($pointsQuery as $point) {
        $segmentNumber = (int) $point['segment_number'];
        $segments[$segmentNumber][] = [(float) $point['latitude'], (float) $point['longitude']];
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    echo json_encode(['ok' => true, 'segments' => array_values($segments), 'distance_km' => (float) $trip['total_km'],
        'origin' => (string) ($trip['start_location_label'] ?: 'Pickup location'),
        'destination' => (string) ($trip['end_location_label'] ?: 'Drop-off location')], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    error_log('WayFare trip trail failed: ' . $exception->getMessage());
    wayfareJsonError(500, 'The trip trail could not be loaded. Please try again.');
}
