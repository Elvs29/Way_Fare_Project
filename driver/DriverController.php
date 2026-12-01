<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/FareCalculator.php';
require_once __DIR__ . '/../includes/Privacy.php';

final class DriverController
{
    public function __construct(private readonly PDO $db) {}

    public function dashboard(int $userId, string $period = 'day'): array
    {
        $profileQuery = $this->db->prepare('SELECT body_number,mtop_number,toda_affiliation,plate_number,license_number,verification_status,is_online,last_latitude,last_longitude FROM driver_profiles WHERE user_id=:user_id LIMIT 1');
        $profileQuery->execute(['user_id' => $userId]);
        $profile = $profileQuery->fetch() ?: null;
        $period = in_array($period, ['day', 'week', 'all'], true) ? $period : 'day';
        $logsSql = "SELECT fl.id,fl.ride_request_id,fl.created_at,fl.distance_km,fl.passenger_type,fl.fare_amount,COALESCE(fl.trip_label,r.route_name,'Fare trip') AS route_name,COALESCE(NULLIF(rb.start_location_label,''),NULLIF(fl.trip_origin,''),op.point_name,'Pickup location unavailable') AS origin_name,COALESCE(NULLIF(rb.end_location_label,''),NULLIF(fl.trip_destination,''),dp.point_name,'Drop-off location unavailable') AS destination_name
            FROM fare_logs fl LEFT JOIN ride_requests rb ON rb.id=fl.ride_request_id LEFT JOIN routes r ON r.id=fl.route_id
            LEFT JOIN route_passing_points op ON op.id=fl.origin_point_id
            LEFT JOIN route_passing_points dp ON dp.id=fl.destination_point_id
            WHERE fl.user_id=:user_id AND fl.user_role='driver' AND fl.ride_request_id IS NOT NULL";
        $logParams = ['user_id' => $userId];
        if ($period !== 'all') {
            [$from, $until] = FareCalculator::periodBounds($period);
            $logsSql .= ' AND fl.created_at>=:from_date AND fl.created_at<:until_date';
            $logParams += ['from_date' => $from, 'until_date' => $until];
        }
        $logsSql .= ' ORDER BY fl.created_at DESC LIMIT 500';
        $logs = $this->db->prepare($logsSql);
        $logs->execute($logParams);
        $summary = [];
        foreach (['day', 'week', 'month'] as $range) {
            [$from, $until] = FareCalculator::periodBounds($range);
            $total = $this->db->prepare("SELECT COALESCE(SUM(fare_amount),0) AS total,COUNT(*) AS trips,COALESCE(SUM(distance_km),0) AS distance_km FROM fare_logs WHERE user_id=:user_id AND user_role='driver' AND ride_request_id IS NOT NULL AND created_at>=:from_date AND created_at<:until_date");
            $total->execute(['user_id' => $userId, 'from_date' => $from, 'until_date' => $until]);
            $summary[$range] = $total->fetch();
        }
        $allTotal = $this->db->prepare("SELECT COALESCE(SUM(fare_amount),0) AS total,COUNT(*) AS trips,COALESCE(SUM(distance_km),0) AS distance_km FROM fare_logs WHERE user_id=:user_id AND user_role='driver' AND ride_request_id IS NOT NULL");
        $allTotal->execute(['user_id' => $userId]);
        $summary['all'] = $allTotal->fetch();
        $openRequests = [];
        $myRequests = [];
        if (($profile['verification_status'] ?? '') === 'verified' && (bool) ($profile['is_online'] ?? false)) {
            $open = $this->db->query("SELECT rr.id,rr.created_at,rr.distance_km,rr.passenger_type,rr.fare_amount,
                    r.route_name,op.point_name AS origin_name,dp.point_name AS destination_name,
                    u.name AS passenger_name
                FROM ride_requests rr JOIN routes r ON r.id=rr.route_id
                JOIN route_passing_points op ON op.id=rr.origin_point_id
                JOIN route_passing_points dp ON dp.id=rr.destination_point_id
                JOIN users u ON u.id=rr.passenger_id
                WHERE rr.status='pending' AND u.is_active=1 ORDER BY rr.created_at ASC LIMIT 50");
            $openRequests = $open->fetchAll();
            foreach ($openRequests as &$request) $request['passenger_name'] = wayfareMaskedName($request['passenger_name']);
            unset($request);
        }
        $my = $this->db->prepare("SELECT rr.id,rr.created_at,rr.updated_at,rr.status,rr.distance_km,rr.passenger_type,rr.fare_amount,
                r.route_name,op.point_name AS origin_name,dp.point_name AS destination_name,u.name AS passenger_name
            FROM ride_requests rr JOIN routes r ON r.id=rr.route_id
            JOIN route_passing_points op ON op.id=rr.origin_point_id
            JOIN route_passing_points dp ON dp.id=rr.destination_point_id
            JOIN users u ON u.id=rr.passenger_id
            WHERE rr.driver_id=:user_id ORDER BY rr.created_at DESC LIMIT 30");
        $my->execute(['user_id' => $userId]);
        $myRequests = $my->fetchAll();
        foreach ($myRequests as &$request) $request['passenger_name'] = wayfareMaskedName($request['passenger_name']);
        unset($request);
        return [
            'profile' => $profile,
            'routes' => FareCalculator::publishedRoutes($this->db),
            'matrix' => FareCalculator::activeMatrix($this->db),
            'logs' => $logs->fetchAll(),
            'summary' => $summary,
            'total' => (float) $summary[$period]['total'],
            'period' => $period,
            'open_requests' => $openRequests,
            'my_requests' => $myRequests,
        ];
    }
}
