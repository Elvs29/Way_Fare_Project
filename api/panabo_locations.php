<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/PanaboLocations.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') wayfareJsonError(405, 'This location directory is read-only.');

try {
    $db = wayfareDatabase();
    if (isset($_GET['lat'], $_GET['lng'])) {
        $lat = filter_var($_GET['lat'], FILTER_VALIDATE_FLOAT);
        $lng = filter_var($_GET['lng'], FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lng === false) wayfareJsonError(422, 'Provide valid latitude and longitude.');
        $location = wayfareNearestPanaboLocation($db, (float) $lat, (float) $lng);
        echo json_encode(['success' => true, 'location' => $location], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    $barangay = trim((string) ($_GET['barangay'] ?? ''));
    if ($barangay !== '') {
        $query = $db->prepare('SELECT barangay,purok_or_subdivision,street_or_landmark,lat,lng,is_urban FROM panabo_locations WHERE barangay=:barangay ORDER BY purok_or_subdivision,street_or_landmark');
        $query->execute(['barangay' => $barangay]);
    } else {
        $query = $db->query('SELECT barangay,purok_or_subdivision,street_or_landmark,lat,lng,is_urban FROM panabo_locations ORDER BY barangay,purok_or_subdivision,street_or_landmark');
    }
    $locations = $query->fetchAll();
    foreach ($locations as &$entry) {
        if (mb_strtolower(trim((string) $entry['street_or_landmark']), 'UTF-8') === mb_strtolower(trim((string) $entry['purok_or_subdivision']), 'UTF-8')) {
            $entry['street_or_landmark'] = '';
        }
    }
    unset($entry);
    echo json_encode(['success' => true, 'approximate_coordinates' => true, 'locations' => $locations], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    error_log('WayFare Panabo location lookup failed: ' . $exception->getMessage());
    wayfareJsonError(500, 'The Panabo location directory is temporarily unavailable.');
}
