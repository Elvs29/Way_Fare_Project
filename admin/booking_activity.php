<?php
require_once __DIR__ . '/../includes/guard.php';

requireWayfareRole('admin', true);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') wayfareJsonError(405, 'GET is required.');

$db = wayfareDatabase();
$today = new DateTimeImmutable('today');
$start = $today->setTime(4, 0, 0);
$end = $today->setTime(22, 0, 0);
$query = $db->prepare("SELECT HOUR(activity_at) AS booking_hour,COUNT(*) AS booking_count FROM (
    SELECT created_at AS activity_at FROM ride_requests WHERE created_at >= :booking_start AND created_at < :booking_end
    UNION ALL
    SELECT created_at AS activity_at FROM fare_logs WHERE route_id IS NULL AND user_role='passenger' AND created_at >= :trip_start AND created_at < :trip_end
) AS trip_activity GROUP BY HOUR(activity_at)");
$query->execute(['booking_start' => $start->format('Y-m-d H:i:s'), 'booking_end' => $end->format('Y-m-d H:i:s'), 'trip_start' => $start->format('Y-m-d H:i:s'), 'trip_end' => $end->format('Y-m-d H:i:s')]);
$counts = [];
foreach ($query->fetchAll() as $row) $counts[(int) $row['booking_hour']] = (int) $row['booking_count'];
$labels = $values = [];
for ($hour = 4; $hour < 22; $hour++) {
    $labels[] = $hour < 12 ? $hour . ' AM' : ($hour === 12 ? '12 PM' : ($hour - 12) . ' PM');
    $values[] = $counts[$hour] ?? 0;
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
echo json_encode(['ok' => true, 'date' => $today->format('Y-m-d'), 'labels' => $labels, 'counts' => $values, 'updated_at' => (new DateTimeImmutable())->format(DATE_ATOM)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
