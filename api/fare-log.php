<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/FareCalculator.php';
$user = requireWayfareRole(null, true);
if (!in_array($user['role'], ['passenger', 'driver'], true)) wayfareJsonError(403, 'Only passengers and drivers can save fare checks.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') wayfareJsonError(405, 'POST is required.');
ensureWayfareCsrf(true);

try {
    $routeId = filter_var($_POST['route_id'] ?? null, FILTER_VALIDATE_INT);
    $originId = filter_var($_POST['origin_point_id'] ?? null, FILTER_VALIDATE_INT);
    $destinationId = filter_var($_POST['destination_point_id'] ?? null, FILTER_VALIDATE_INT);
    $type = (string) ($_POST['passenger_type'] ?? 'regular');
    if (!$routeId || !$originId || !$destinationId) wayfareJsonError(422, 'Choose an active route, origin, and destination.');
    $db = wayfareDatabase();
    $calculation = FareCalculator::calculate($db, $routeId, $originId, $destinationId, $type);
    $insert = $db->prepare("INSERT INTO fare_logs (user_id,user_role,route_id,origin_point_id,destination_point_id,passenger_type,distance_km,base_fare_applied,succeeding_amount,discount_rate_applied,fare_amount,fare_matrix_id)
        VALUES (:user_id,:user_role,:route_id,:origin_id,:destination_id,:type,:distance,:base_fare,:succeeding,:discount_rate,:fare,:matrix_id)");
    $insert->execute([
        'user_id' => $user['id'], 'user_role' => $user['role'], 'route_id' => $routeId,
        'origin_id' => $originId, 'destination_id' => $destinationId, 'type' => $type,
        'distance' => $calculation['distance_km'], 'base_fare' => $calculation['base_fare'],
        'succeeding' => $calculation['succeeding_amount'], 'discount_rate' => $calculation['discount_rate'],
        'fare' => $calculation['fare_amount'], 'matrix_id' => $calculation['matrix_id'],
    ]);
    $record = [
        'id' => (int) $db->lastInsertId(), 'created_at' => date('Y-m-d H:i:s'),
        'route_name' => $calculation['route']['route_name'],
        'origin_name' => $calculation['origin']['point_name'], 'destination_name' => $calculation['destination']['point_name'],
        'distance_km' => $calculation['distance_km'], 'passenger_type' => $type, 'fare_amount' => $calculation['fare_amount'],
    ];
    $summaries = [];
    foreach (['day', 'week', 'month'] as $period) {
        [$periodStart, $periodEnd] = FareCalculator::periodBounds($period);
        $sumQuery = $db->prepare('SELECT COALESCE(SUM(fare_amount),0) total,COUNT(*) trips FROM fare_logs WHERE user_id=:id AND created_at>=:from_date AND created_at<:until_date');
        $sumQuery->execute(['id' => $user['id'], 'from_date' => $periodStart, 'until_date' => $periodEnd]);
        $summaries[$period] = $sumQuery->fetch();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'message' => 'Fare log saved.', 'record' => $record, 'summary' => $summaries], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException|DomainException $exception) {
    wayfareJsonError(422, $exception->getMessage());
} catch (Throwable $exception) {
    error_log('WayFare fare log failed: ' . $exception->getMessage());
    wayfareJsonError(500, 'Fare could not be saved. Please retry.');
}
