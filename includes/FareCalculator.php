<?php
declare(strict_types=1);

final class FareCalculator
{
    public static function activeMatrix(PDO $db): ?array
    {
        $row = $db->query('SELECT * FROM fare_matrices WHERE is_active = 1 AND effective_from <= CURDATE() ORDER BY effective_from DESC, id DESC LIMIT 1')->fetch();
        return $row ?: null;
    }

    public static function publishedRoutes(PDO $db): array
    {
        $statement = $db->query("SELECT r.id,r.route_code,r.route_name,r.origin_name,r.destination_name,r.distance_km,p.id AS point_id,p.point_name,p.point_order,p.km_from_origin
            FROM routes r INNER JOIN route_passing_points p ON p.route_id=r.id
            WHERE r.status='active' AND r.is_validated=1
            ORDER BY r.route_name,p.point_order");
        $routes = [];
        foreach ($statement as $row) {
            $id = (int) $row['id'];
            if (!isset($routes[$id])) {
                $routes[$id] = [
                    'id' => $id, 'code' => $row['route_code'], 'name' => $row['route_name'],
                    'origin' => $row['origin_name'], 'destination' => $row['destination_name'],
                    'distance' => (float) $row['distance_km'], 'points' => [],
                ];
            }
            $routes[$id]['points'][] = [
                'id' => (int) $row['point_id'], 'name' => $row['point_name'],
                'order' => (int) $row['point_order'],
                'km' => $row['km_from_origin'] === null ? null : (float) $row['km_from_origin'],
                'selectable' => $row['km_from_origin'] !== null,
            ];
        }
        $routes = array_values($routes);
        $matrix = self::activeMatrix($db);
        if ($matrix) {
            foreach ($routes as &$route) {
                $route['regular_fare'] = self::quoteDistance($matrix, (float) $route['distance'], 'regular')['fare_amount'];
                $route['discounted_fare'] = self::quoteDistance($matrix, (float) $route['distance'], 'student')['fare_amount'];
            }
            unset($route);
        }
        return $routes;
    }

    public static function calculate(PDO $db, int $routeId, int $originPointId, int $destinationPointId, string $passengerType): array
    {
        if (!in_array($passengerType, ['regular', 'student', 'senior', 'pwd'], true)) {
            throw new InvalidArgumentException('Choose a valid passenger type.');
        }
        $routeQuery = $db->prepare("SELECT id,route_code,route_name,distance_km FROM routes WHERE id=:id AND status='active' AND is_validated=1 LIMIT 1");
        $routeQuery->execute(['id' => $routeId]);
        $route = $routeQuery->fetch();
        if (!$route) throw new DomainException('This route is not currently published.');

        $pointsQuery = $db->prepare('SELECT id,point_name,point_order,km_from_origin FROM route_passing_points WHERE route_id=:route_id AND id IN (:origin_id,:destination_id) ORDER BY point_order');
        $pointsQuery->execute(['route_id' => $routeId, 'origin_id' => $originPointId, 'destination_id' => $destinationPointId]);
        $points = $pointsQuery->fetchAll();
        if (count($points) !== 2 || (int) $points[0]['id'] !== $originPointId || (int) $points[1]['id'] !== $destinationPointId || $points[0]['km_from_origin'] === null || $points[1]['km_from_origin'] === null) {
            throw new DomainException('Choose two passing points in route order.');
        }
        $distance = round((float) $points[1]['km_from_origin'] - (float) $points[0]['km_from_origin'], 2);
        if ($distance <= 0) throw new DomainException('Origin must come before the destination.');

        $matrix = self::activeMatrix($db);
        if (!$matrix) throw new DomainException('Fare rates have not been activated by the administrator.');
        $quote = self::quoteDistance($matrix, $distance, $passengerType);

        return [
            'route' => $route,
            'origin' => $points[0], 'destination' => $points[1],
            ...$quote, 'matrix_id' => (int) $matrix['id'],
        ];
    }

    public static function quoteDistance(array $matrix, float $distance, string $passengerType = 'regular'): array
    {
        if (!in_array($passengerType, ['regular', 'student', 'senior', 'pwd'], true)) {
            throw new InvalidArgumentException('Choose a valid passenger type.');
        }
        if ($distance <= 0) throw new InvalidArgumentException('Trip distance must be greater than zero.');

        $baseFare = (float) $matrix['base_fare'];
        $baseDistance = (float) $matrix['base_distance_km'];
        $succeedingRate = (float) $matrix['succeeding_rate'];
        $discountRate = $passengerType === 'regular' ? 0.0 : (float) $matrix['discount_rate'];
        $succeedingUnits = (int) ceil(max(0, $distance - $baseDistance) - 0.000001);
        $succeedingAmount = round($succeedingUnits * $succeedingRate, 2);
        $regularFare = round($baseFare + $succeedingAmount, 2);
        // The published Panabo matrix uses a discounted first-tier fare;
        // succeeding kilometer charges remain at the matrix rate.
        $discountedBaseFare = (float) ($matrix['discounted_base_fare'] ?? $baseFare * (1 - $discountRate / 100));
        $discountAmount = $passengerType === 'regular' ? 0.0 : round(max(0, $baseFare - $discountedBaseFare), 2);
        $fareAmount = max(0, round($regularFare - $discountAmount, 2));

        return [
            'distance_km' => round($distance, 2),
            'base_fare' => $baseFare,
            'base_distance_km' => $baseDistance,
            'succeeding_units' => $succeedingUnits,
            'succeeding_rate' => $succeedingRate,
            'succeeding_amount' => $succeedingAmount,
            'regular_fare' => $regularFare,
            'discount_rate' => $discountRate,
            'discount_amount' => $discountAmount,
            'fare_amount' => $fareAmount,
        ];
    }

    public static function periodBounds(string $period): array
    {
        $today = new DateTimeImmutable('today');
        $start = match ($period) {
            'week' => $today->modify('monday this week'),
            'month' => $today->modify('first day of this month'),
            default => $today,
        };
        return [$start->format('Y-m-d 00:00:00'), $today->modify('+1 day')->format('Y-m-d 00:00:00')];
    }
}
