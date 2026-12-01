<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/FareCalculator.php';
require_once __DIR__ . '/../includes/Privacy.php';

final class PassengerController
{
    public function __construct(private readonly PDO $db) {}

    public function dashboard(int $userId, string $period = 'day'): array
    {
        $period = in_array($period, ['day', 'week', 'month', 'all'], true) ? $period : 'day';
        $summary = [];
        foreach (['day', 'week', 'month'] as $range) {
            [$from, $until] = FareCalculator::periodBounds($range);
            $query = $this->db->prepare("SELECT COALESCE(SUM(fare_amount),0) AS total,COUNT(*) AS trips,COALESCE(SUM(distance_km),0) AS distance_km FROM fare_logs WHERE user_id=:user_id AND user_role='passenger' AND ride_request_id IS NOT NULL AND created_at>=:from_date AND created_at<:until_date");
            $query->execute(['user_id' => $userId, 'from_date' => $from, 'until_date' => $until]);
            $summary[$range] = $query->fetch();
        }
        $rideRequests = $this->db->prepare("SELECT rr.id,rr.trip_reference,rr.fare_type,rr.body_number AS trip_body_number,rr.created_at,rr.started_at,rr.start_lat,rr.start_lng,rr.start_location_label,rr.end_location_label,rr.status,rr.distance_km,rr.total_km,rr.total_fare,rr.base_fare_applied,rr.succeeding_amount,rr.discount_rate_applied,rr.fare_matrix_id,fm.discounted_base_fare,rr.ended_at,rr.payment_confirmed_at,rr.passenger_type,rr.fare_amount,
                CASE WHEN rr.status IN ('in_transit','active') THEN rr.current_lat ELSE NULL END AS trip_current_lat,
                CASE WHEN rr.status IN ('in_transit','active') THEN rr.current_lng ELSE NULL END AS trip_current_lng,r.route_name,
                op.id AS origin_point_id,dp.id AS destination_point_id,rr.route_id,op.point_name AS origin_name,dp.point_name AS destination_name,du.name AS driver_name,d.body_number,d.toda_affiliation
            FROM ride_requests rr LEFT JOIN routes r ON r.id=rr.route_id JOIN fare_matrices fm ON fm.id=rr.fare_matrix_id
            LEFT JOIN route_passing_points op ON op.id=rr.origin_point_id
            LEFT JOIN route_passing_points dp ON dp.id=rr.destination_point_id
            LEFT JOIN users du ON du.id=rr.driver_id LEFT JOIN driver_profiles d ON d.user_id=rr.driver_id
            WHERE rr.passenger_id=:user_id ORDER BY rr.created_at DESC LIMIT 30");
        $rideRequests->execute(['user_id' => $userId]);
        $requests = $rideRequests->fetchAll();
        foreach ($requests as &$request) {
            if ($request['driver_name'] !== null) $request['driver_name'] = wayfareMaskedName($request['driver_name']);
            $request['route_name'] = $request['route_name'] ?: 'GPS trip';
            $request['origin_name'] = $request['origin_name'] ?: 'Panabo pickup';
            $request['destination_name'] = $request['destination_name'] ?: 'Passenger stop';
        }
        unset($request);
        $activeTripQuery = $this->db->prepare("SELECT rb.id,rb.trip_reference,rb.status,rb.body_number AS trip_body_number,rb.fare_type,
                rb.passenger_type,rb.total_km,rb.total_fare,rb.base_fare_applied,rb.succeeding_amount,rb.discount_rate_applied,
                rb.started_at,rb.ended_at,rb.start_lat,rb.start_lng,rb.start_location_label,rb.end_location_label,
                CASE WHEN rb.status IN ('in_transit','active') THEN rb.current_lat ELSE NULL END AS trip_current_lat,
                CASE WHEN rb.status IN ('in_transit','active') THEN rb.current_lng ELSE NULL END AS trip_current_lng,
                d.toda_affiliation,u.name AS driver_name
            FROM ride_requests rb
            LEFT JOIN driver_profiles d ON d.user_id=rb.driver_id
            LEFT JOIN users u ON u.id=rb.driver_id AND u.role='driver'
            WHERE rb.passenger_id=:passenger_id AND rb.status IN ('in_transit','active','awaiting_payment')
            ORDER BY CASE rb.status WHEN 'in_transit' THEN 0 ELSE 1 END,rb.started_at DESC,rb.id DESC LIMIT 1");
        $activeTripQuery->execute(['passenger_id' => $userId]);
        $activeTrip = $activeTripQuery->fetch() ?: null;
        if ($activeTrip && $activeTrip['driver_name'] !== null) $activeTrip['driver_name'] = wayfareMaskedName($activeTrip['driver_name']);
        if ($activeTrip) {
            $activeTrip['id'] = (int) $activeTrip['id'];
            $activeTrip['total_km'] = (float) $activeTrip['total_km'];
            $activeTrip['total_fare'] = (float) $activeTrip['total_fare'];
        }
        $historyRowsSql = "SELECT ride_request_id,created_at,distance_km,fare_type,fare_amount,body_number,trip_origin,trip_destination FROM fare_logs WHERE user_id=:user_id AND user_role='passenger' AND ride_request_id IS NOT NULL";
        $historyRowsParams = ['user_id' => $userId];
        if ($period !== 'all') {
            [$historyFrom, $historyUntil] = FareCalculator::periodBounds($period === 'month' ? 'month' : ($period === 'week' ? 'week' : 'day'));
            $historyRowsSql .= ' AND created_at>=:history_from AND created_at<:history_until';
            $historyRowsParams += ['history_from' => $historyFrom, 'history_until' => $historyUntil];
        }
        $historyRowsSql .= ' ORDER BY created_at DESC';
        $historyRows = $this->db->prepare($historyRowsSql);
        $historyRows->execute($historyRowsParams);
        $barangays = $this->db->query('SELECT name FROM barangays ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
        return [
            'routes' => FareCalculator::publishedRoutes($this->db),
            'barangays' => $barangays,
            'matrix' => FareCalculator::activeMatrix($this->db),
            'summary' => $summary,
            'history' => $historyRows->fetchAll(),
            'ride_requests' => $requests,
            'active_trip' => $activeTrip,
            'period' => $period,
        ];
    }
}
