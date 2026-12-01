<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/FareCalculator.php';
require_once __DIR__ . '/../includes/Privacy.php';

final class AdminController
{
    public function __construct(private readonly PDO $db) {}

    public function dashboard(array $filters = []): array
    {
        $matrix = $this->db->query('SELECT * FROM fare_matrices ORDER BY is_active DESC,effective_from DESC,id DESC LIMIT 1')->fetch() ?: null;
        $metrics = [
            'active_routes' => (int) $this->db->query("SELECT COUNT(*) FROM routes WHERE status='active' AND is_validated=1")->fetchColumn(),
            'bookings' => (int) $this->db->query('SELECT COUNT(*) FROM ride_requests')->fetchColumn(),
            'active_trips' => (int) $this->db->query("SELECT COUNT(*) FROM ride_requests WHERE status IN ('accepted','arrived','in_progress','in_transit','awaiting_payment')")->fetchColumn(),
            'passengers' => (int) $this->db->query("SELECT COUNT(*) FROM users WHERE role='passenger'")->fetchColumn(),
            'drivers' => (int) $this->db->query("SELECT COUNT(*) FROM users WHERE role='driver'")->fetchColumn(),
        ];
        $routeRows = $this->db->query("SELECT * FROM routes WHERE is_validated=1 ORDER BY route_name,id")->fetchAll();
        $points = $this->db->query('SELECT route_id,point_name,point_order,km_from_origin FROM route_passing_points ORDER BY route_id,point_order')->fetchAll();
        $pointsByRoute = [];
        foreach ($points as $point) $pointsByRoute[(int) $point['route_id']][] = $point;
        foreach ($routeRows as &$route) $route['points'] = $pointsByRoute[(int) $route['id']] ?? [];
        unset($route);
        if ($matrix && $matrix['is_active']) {
            foreach ($routeRows as &$route) {
                $quote = FareCalculator::quoteDistance($matrix, (float) $route['distance_km'], 'regular');
                $discountedQuote = FareCalculator::quoteDistance($matrix, (float) $route['distance_km'], 'student');
                $route['regular_fare'] = $quote['fare_amount'];
                $route['discounted_fare'] = $discountedQuote['fare_amount'];
            }
            unset($route);
        }

        $users = $this->db->query("SELECT u.id,u.name,u.email,u.mobile,u.barangay,u.role,u.is_active,u.created_at,d.body_number,d.mtop_number,d.toda_affiliation,d.license_number,d.verification_status
            FROM users u LEFT JOIN driver_profiles d ON d.user_id=u.id
            WHERE u.role IN ('passenger','driver') ORDER BY u.created_at DESC,u.id DESC")->fetchAll();

        $barangays = $this->db->query('SELECT psgc_code,name,classification FROM barangays ORDER BY name')->fetchAll();


        $start = $this->validDate($filters['start_date'] ?? '') ?: date('Y-m-01');
        $end = $this->validDate($filters['end_date'] ?? '') ?: date('Y-m-d');
        $routeId = filter_var($filters['route_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $report = $this->reportRows($start, $end, $routeId);
        return ['metrics' => $metrics, 'matrix' => $matrix, 'routes' => $routeRows, 'barangays' => $barangays, 'users' => $users, 'report' => $report, 'filters' => ['start_date' => $start, 'end_date' => $end, 'route_id' => $routeId]];
    }

    public function rideBookings(int $limit = 300): array
    {
        $limit = max(1, min(1000, $limit));
        $sql = "SELECT rr.id,rr.route_id,rr.origin_point_id,rr.destination_point_id,rr.created_at,rr.status,rr.distance_km,rr.passenger_type,rr.fare_amount,
                passenger.name AS passenger_name,driver.name AS driver_name,profile.body_number,profile.mtop_number,
                r.route_code,r.route_name,origin.point_name AS origin_name,destination.point_name AS destination_name,
                (SELECT GROUP_CONCAT(stops.point_name ORDER BY stops.point_order SEPARATOR ' → ')
                 FROM route_passing_points stops WHERE stops.route_id=rr.route_id
                   AND stops.point_order BETWEEN origin.point_order AND destination.point_order) AS passing_stops
            FROM ride_requests rr
            JOIN users passenger ON passenger.id=rr.passenger_id
            LEFT JOIN users driver ON driver.id=rr.driver_id
            LEFT JOIN driver_profiles profile ON profile.user_id=driver.id
            JOIN routes r ON r.id=rr.route_id
            JOIN route_passing_points origin ON origin.id=rr.origin_point_id
            JOIN route_passing_points destination ON destination.id=rr.destination_point_id
            ORDER BY rr.created_at DESC,rr.id DESC LIMIT {$limit}";
        return $this->db->query($sql)->fetchAll();
    }

    public function bookedRouteSegments(int $limit = 500): array
    {
        $segments = [];
        foreach ($this->rideBookings($limit) as $booking) {
            $key = implode(':', [$booking['route_id'], $booking['origin_point_id'], $booking['destination_point_id']]);
            if (!isset($segments[$key])) {
                $segments[$key] = [
                    'route_code' => $booking['route_code'], 'route_name' => $booking['route_name'],
                    'origin_name' => $booking['origin_name'], 'destination_name' => $booking['destination_name'],
                    'passing_stops' => $booking['passing_stops'], 'distance_km' => (float) $booking['distance_km'],
                    'fare_amount' => (float) $booking['fare_amount'], 'bookings' => 0,
                    'latest_booking' => $booking['created_at'],
                ];
            }
            $segments[$key]['bookings']++;
        }
        return array_values($segments);
    }

    public function reportRows(string $start, string $end, ?int $routeId = null): array
    {
        $sql = "SELECT fl.id,fl.created_at,fl.user_role,fl.passenger_type,fl.distance_km,fl.fare_amount,u.name AS user_name,u.mobile,r.route_code,
                COALESCE(fl.trip_label,r.route_name,'Fare trip') AS route_name,COALESCE(fl.trip_origin,op.point_name,'GPS start') AS origin_name,COALESCE(fl.trip_destination,dp.point_name,'GPS stop') AS destination_name
            FROM fare_logs fl JOIN users u ON u.id=fl.user_id LEFT JOIN routes r ON r.id=fl.route_id
            LEFT JOIN route_passing_points op ON op.id=fl.origin_point_id LEFT JOIN route_passing_points dp ON dp.id=fl.destination_point_id
            WHERE fl.created_at>=:start_date AND fl.created_at<DATE_ADD(:end_date,INTERVAL 1 DAY)";
        $params = ['start_date' => $start . ' 00:00:00', 'end_date' => $end . ' 00:00:00'];
        if ($routeId) { $sql .= ' AND fl.route_id=:route_id'; $params['route_id'] = $routeId; }
        $sql .= ' ORDER BY fl.created_at DESC LIMIT 5000';
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function bookingReportRows(string $start, string $end, ?int $routeId = null): array
    {
        $sql = "SELECT rr.id,rr.created_at,rr.status AS booking_status,rr.passenger_type,rr.distance_km,rr.fare_amount,
                passenger.name AS user_name,passenger.mobile,'Passenger' AS user_role,r.route_code,r.route_name,
                origin.point_name AS origin_name,destination.point_name AS destination_name,driver.name AS driver_name,profile.body_number
            FROM ride_requests rr JOIN users passenger ON passenger.id=rr.passenger_id
            LEFT JOIN users driver ON driver.id=rr.driver_id LEFT JOIN driver_profiles profile ON profile.user_id=driver.id
            JOIN routes r ON r.id=rr.route_id
            JOIN route_passing_points origin ON origin.id=rr.origin_point_id
            JOIN route_passing_points destination ON destination.id=rr.destination_point_id
            WHERE rr.created_at>=:start_date AND rr.created_at<DATE_ADD(:end_date,INTERVAL 1 DAY)";
        $params = ['start_date' => $start . ' 00:00:00', 'end_date' => $end . ' 00:00:00'];
        if ($routeId) { $sql .= ' AND rr.route_id=:route_id'; $params['route_id'] = $routeId; }
        $sql .= ' ORDER BY rr.created_at DESC LIMIT 5000';
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function saveMatrix(array $input, int $adminId): int
    {
        $baseFare = $this->decimal($input['base_fare'] ?? null, 0.01, 500);
        $baseDistance = $this->decimal($input['base_distance_km'] ?? null, 0.1, 100);
        $succeedingRate = $this->decimal($input['succeeding_rate'] ?? null, 0, 500);
        $discountRate = $this->decimal($input['discount_rate'] ?? null, 0, 100);
        $effective = $this->validDate($input['effective_from'] ?? '');
        if ($baseFare === null || $baseDistance === null || $succeedingRate === null || $discountRate === null || !$effective) {
            throw new InvalidArgumentException('Enter valid base fare, base distance, per-kilometer rate, discount, and effective date.');
        }
        if ($effective > date('Y-m-d')) throw new InvalidArgumentException('The fare matrix effective date cannot be in the future when it is activated immediately.');
        $discountedBase = round($baseFare * (1 - $discountRate / 100), 2);
        $note = trim((string) ($input['source_note'] ?? '')) ?: 'Fare matrix updated by administrator.';
        $this->db->beginTransaction();
        try {
            $this->db->exec('UPDATE fare_matrices SET is_active=0 WHERE is_active=1');
            $insert = $this->db->prepare('INSERT INTO fare_matrices (base_fare,discounted_base_fare,base_distance_km,succeeding_rate,discount_rate,fuel_price_per_liter,effective_from,is_active,source_note,updated_by) VALUES (:base,:discounted,:distance,:rate,:discount,NULL,:effective,1,:note,:admin)');
            $insert->execute(['base' => $baseFare, 'discounted' => $discountedBase, 'distance' => $baseDistance, 'rate' => $succeedingRate, 'discount' => $discountRate, 'effective' => $effective, 'note' => $note, 'admin' => $adminId]);
            $id = (int) $this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function setRouteStatus(int $routeId, string $status): void
    {
        if (!in_array($status, ['active', 'suspended'], true)) throw new InvalidArgumentException('Choose active or temporarily suspended.');
        $query = $this->db->prepare('SELECT id,is_validated FROM routes WHERE id=:id LIMIT 1');
        $query->execute(['id' => $routeId]);
        $route = $query->fetch();
        if (!$route) throw new DomainException('Route was not found.');
        if ($status === 'active' && !(bool) $route['is_validated']) {
            throw new DomainException('This route must be validated before it can be activated.');
        }
        $update = $this->db->prepare('UPDATE routes SET status=:status WHERE id=:id');
        $update->execute(['status' => $status, 'id' => $routeId]);
    }

    public function saveRoute(array $input, int $adminId): int
    {
        $routeId = filter_var($input['route_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $code = strtoupper(trim((string) ($input['route_code'] ?? '')));
        $name = trim((string) ($input['route_name'] ?? ''));
        $origin = trim((string) ($input['origin_name'] ?? ''));
        $destination = trim((string) ($input['destination_name'] ?? ''));
        $distance = $this->decimal($input['distance_km'] ?? null, 0.1, 500);
        $note = trim((string) ($input['validation_note'] ?? ''));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,19}$/', $code) || mb_strlen($name) < 3 || mb_strlen($name) > 120 || mb_strlen($origin) < 2 || mb_strlen($origin) > 120 || mb_strlen($destination) < 2 || mb_strlen($destination) > 120 || $distance === null || mb_strlen($note) > 255) {
            throw new InvalidArgumentException('Enter a valid route code, route name, endpoints, distance, and validation note.');
        }
        $points = $this->parsePoints((string) ($input['passing_points'] ?? ''), $origin, $destination, $distance);
        $this->db->beginTransaction();
        try {
            if ($routeId) {
                $existing = $this->db->prepare('SELECT id FROM routes WHERE id=:id FOR UPDATE');
                $existing->execute(['id' => $routeId]);
                if (!$existing->fetchColumn()) throw new DomainException('Route was not found.');
                $usage = $this->db->prepare('SELECT (SELECT COUNT(*) FROM fare_logs WHERE route_id=:fare_route)+(SELECT COUNT(*) FROM ride_requests WHERE route_id=:ride_route)');
                $usage->execute(['fare_route' => $routeId, 'ride_route' => $routeId]);
                if ((int) $usage->fetchColumn() > 0) throw new DomainException('This route has saved fares or bookings. Deactivate it and add a replacement route to preserve its history.');
                $update = $this->db->prepare('UPDATE routes SET route_code=:code,route_name=:name,origin_name=:origin,destination_name=:destination,distance_km=:distance,is_validated=1,validation_note=:note,updated_by=:admin WHERE id=:id');
                $update->execute(['code' => $code, 'name' => $name, 'origin' => $origin, 'destination' => $destination, 'distance' => $distance, 'note' => $note ?: 'Validated by administrator.', 'admin' => $adminId, 'id' => $routeId]);
                $this->db->prepare('DELETE FROM route_passing_points WHERE route_id=:id')->execute(['id' => $routeId]);
            } else {
                $insert = $this->db->prepare("INSERT INTO routes (route_code,route_name,origin_name,destination_name,distance_km,status,is_validated,validation_note,created_by,updated_by) VALUES (:code,:name,:origin,:destination,:distance,'active',1,:note,:created_by,:updated_by)");
                $insert->execute(['code' => $code, 'name' => $name, 'origin' => $origin, 'destination' => $destination, 'distance' => $distance, 'note' => $note ?: 'Validated by administrator.', 'created_by' => $adminId, 'updated_by' => $adminId]);
                $routeId = (int) $this->db->lastInsertId();
            }
            $pointInsert = $this->db->prepare('INSERT INTO route_passing_points (route_id,point_name,point_order,km_from_origin) VALUES (:route_id,:name,:point_order,:km)');
            foreach ($points as $index => $point) {
                $pointInsert->execute(['route_id' => $routeId, 'name' => $point['name'], 'point_order' => $index + 1, 'km' => $point['km']]);
            }
            $this->db->commit();
            return $routeId;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function deleteRoute(int $routeId): void
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT id FROM routes WHERE id=:id FOR UPDATE');
            $query->execute(['id' => $routeId]);
            if (!$query->fetchColumn()) throw new DomainException('Route was not found.');
            $usage = $this->db->prepare('SELECT (SELECT COUNT(*) FROM fare_logs WHERE route_id=:fare_route)+(SELECT COUNT(*) FROM ride_requests WHERE route_id=:ride_route)');
            $usage->execute(['fare_route' => $routeId, 'ride_route' => $routeId]);
            if ((int) $usage->fetchColumn() > 0) throw new DomainException('This route has saved fares or bookings. Deactivate it instead so its history remains available.');
            $this->db->prepare('DELETE FROM route_passing_points WHERE route_id=:id')->execute(['id' => $routeId]);
            $this->db->prepare('DELETE FROM routes WHERE id=:id')->execute(['id' => $routeId]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function setUserActive(int $userId, bool $active, int $adminId): void
    {
        if ($userId === $adminId) throw new DomainException('You cannot deactivate your own administrator account.');
        $update = $this->db->prepare("UPDATE users SET is_active=:active WHERE id=:id AND role IN ('passenger','driver')");
        $update->execute(['active' => $active ? 1 : 0, 'id' => $userId]);
        if (!$update->rowCount()) throw new DomainException('Passenger or driver account was not found.');
    }

    public function setDriverVerification(int $userId, string $status): void
    {
        if (!in_array($status, ['verified', 'rejected', 'pending'], true)) throw new InvalidArgumentException('Choose a valid driver verification status.');
        $update = $this->db->prepare("UPDATE driver_profiles d JOIN users u ON u.id=d.user_id SET d.verification_status=:status WHERE u.id=:id AND u.role='driver'");
        $update->execute(['status' => $status, 'id' => $userId]);
        if (!$update->rowCount()) {
            $exists = $this->db->prepare("SELECT 1 FROM driver_profiles d JOIN users u ON u.id=d.user_id WHERE u.id=:id AND u.role='driver'");
            $exists->execute(['id' => $userId]);
            if (!$exists->fetchColumn()) throw new DomainException('Driver account was not found.');
        }
    }

    public function addLocationReference(array $input): void
    {
        $barangay = trim((string) ($input['barangay'] ?? ''));
        $purok = trim(preg_replace('/\s+/u', ' ', (string) ($input['purok_or_subdivision'] ?? '')) ?? '');
        $street = trim(preg_replace('/\s+/u', ' ', (string) ($input['street_or_landmark'] ?? '')) ?? '');
        $latitude = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $longitude = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($purok === '' || mb_strlen($purok) > 140 || mb_strlen($street) > 180
            || $latitude === false || $longitude === false
            || $latitude < 7.15 || $latitude > 7.45 || $longitude < 125.50 || $longitude > 125.85) {
            throw new InvalidArgumentException('Enter a purok and checked coordinates inside the Panabo service area.');
        }
        $barangayQuery = $this->db->prepare('SELECT classification FROM barangays WHERE name=:name');
        $barangayQuery->execute(['name' => $barangay]);
        $classification = $barangayQuery->fetchColumn();
        if ($classification === false) throw new InvalidArgumentException('Choose an official Panabo barangay.');
        $placeholderQuery = $this->db->prepare("SELECT id FROM panabo_locations WHERE barangay=:barangay AND purok_or_subdivision=:purok AND (street_or_landmark=purok_or_subdivision OR street_or_landmark='') LIMIT 1");
        $placeholderQuery->execute(['barangay' => $barangay, 'purok' => $purok]);
        $placeholderId = $placeholderQuery->fetchColumn();
        if ($placeholderId !== false) {
            $update = $this->db->prepare('UPDATE panabo_locations SET street_or_landmark=:street,lat=:latitude,lng=:longitude,is_urban=:urban WHERE id=:id');
            $update->execute([
                'street' => $street,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'urban' => $classification === 'urban' ? 1 : 0,
                'id' => $placeholderId,
            ]);
            return;
        }
        $insert = $this->db->prepare('INSERT INTO panabo_locations (barangay,purok_or_subdivision,street_or_landmark,lat,lng,is_urban) VALUES (:barangay,:purok,:street,:latitude,:longitude,:urban)');
        $insert->execute([
            'barangay' => $barangay,
            'purok' => $purok,
            'street' => $street,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'urban' => $classification === 'urban' ? 1 : 0,
        ]);
    }

    public function createAccount(array $input): int
    {
        $name = trim((string) ($input['name'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $mobile = self::normalizeMobile((string) ($input['mobile'] ?? ''));
        $barangay = trim((string) ($input['barangay'] ?? ''));
        $role = (string) ($input['role'] ?? '');
        $password = (string) ($input['password'] ?? '');
        $barangays = $this->db->query('SELECT name FROM barangays')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array($role, ['passenger', 'driver'], true)) throw new InvalidArgumentException('Admins are system-issued; create only passenger or driver accounts here.');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\+639\d{9}$/', $mobile) || !in_array($barangay, $barangays, true) || strlen($password) < 8) throw new InvalidArgumentException('Enter valid account details and a password of at least 8 characters.');
        $this->db->beginTransaction();
        try {
            $user = $this->db->prepare('INSERT INTO users (name,email,mobile,barangay,address,role,password,is_active,must_change_password) VALUES (:name,:email,:mobile,:barangay,:address,:role,:password,1,0)');
            $user->execute(['name' => $name, 'email' => $email, 'mobile' => $mobile, 'barangay' => $barangay, 'address' => trim((string) ($input['address'] ?? '')) ?: null, 'role' => $role, 'password' => password_hash($password, PASSWORD_BCRYPT)]);
            $id = (int) $this->db->lastInsertId();
            if ($role === 'passenger') {
                $this->db->prepare('INSERT INTO passengers (user_id) VALUES (:id)')->execute(['id' => $id]);
            } else {
                $profile = [
                    'body_number' => trim((string) ($input['body_number'] ?? '')),
                    'mtop_number' => trim((string) ($input['mtop_number'] ?? '')),
                    'toda_affiliation' => trim((string) ($input['toda_affiliation'] ?? '')),
                    'plate_number' => strtoupper(trim((string) ($input['plate_number'] ?? ''))),
                    'license_number' => strtoupper(trim((string) ($input['license_number'] ?? ''))),
                ];
                foreach ($profile as $value) if ($value === '') throw new InvalidArgumentException('Complete all driver profile fields.');
                $driver = $this->db->prepare("INSERT INTO driver_profiles (user_id,body_number,mtop_number,toda_affiliation,plate_number,license_number,verification_status) VALUES (:user_id,:body_number,:mtop_number,:toda_affiliation,:plate_number,:license_number,'pending')");
                $driver->execute(['user_id' => $id] + $profile);
            }
            $this->db->commit();
            return $id;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function updateAccount(array $input): void
    {
        $id = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($input['name'] ?? ''));
        $emailInput = strtolower(trim((string) ($input['email'] ?? '')));
        $email = $emailInput === '' ? null : $emailInput;
        if (!$id) throw new InvalidArgumentException('Choose a valid passenger or driver account.');
        $mobileInput = trim((string) ($input['mobile'] ?? ''));
        if ($mobileInput === '') {
            $currentMobile = $this->db->prepare("SELECT mobile FROM users WHERE id=:id AND role IN ('passenger','driver')");
            $currentMobile->execute(['id' => $id]);
            $mobile = (string) $currentMobile->fetchColumn();
            if ($mobile === '') throw new DomainException('Passenger or driver account was not found.');
        } else $mobile = self::normalizeMobile($mobileInput);
        $barangay = trim((string) ($input['barangay'] ?? ''));
        $barangays = $this->db->query('SELECT name FROM barangays')->fetchAll(PDO::FETCH_COLUMN);
        if (!$id || mb_strlen($name) < 2 || ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) || !preg_match('/^\+639\d{9}$/', $mobile) || !in_array($barangay, $barangays, true)) throw new InvalidArgumentException('Enter valid name, email, mobile, and Panabo barangay.');
        $update = $this->db->prepare("UPDATE users SET name=:name,email=:email,mobile=:mobile,barangay=:barangay WHERE id=:id AND role IN ('passenger','driver')");
        $update->execute(['name' => $name, 'email' => $email, 'mobile' => $mobile, 'barangay' => $barangay, 'id' => $id]);
        if (!$update->rowCount()) {
            $exists = $this->db->prepare("SELECT 1 FROM users WHERE id=:id AND role IN ('passenger','driver')");
            $exists->execute(['id' => $id]);
            if (!$exists->fetchColumn()) throw new DomainException('Passenger or driver account was not found.');
        }
    }

    private function parsePoints(string $raw, string $origin, string $destination, float $routeDistance): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', trim($raw)) ?: [], static fn(string $line): bool => trim($line) !== ''));
        $points = [];
        $previousKm = -1.0;
        foreach ($lines as $index => $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            if (count($parts) !== 2 || $parts[0] === '') throw new InvalidArgumentException('Use one passing point per line in the format: Point name | km from origin. Leave an interior km blank only when it is not supplied.');
            $km = $parts[1] === '' || $parts[1] === '?' ? null : (is_numeric($parts[1]) ? (float) $parts[1] : false);
            if ($km === false) throw new InvalidArgumentException('Passing-point distances must be numeric or blank for an unknown interior marker.');
            $isFirst = $index === 0;
            $isLast = $index === count($lines) - 1;
            if (($isFirst && $km !== 0.0) || ($isLast && ($km === null || abs($km - $routeDistance) > 0.01))) throw new InvalidArgumentException('The origin must be at 0 km and the final point must match the route distance.');
            if ($km !== null) {
                if ($km < 0 || $km > $routeDistance || $km <= $previousKm) throw new InvalidArgumentException('Known passing-point distances must increase in route order and stay within the route distance.');
                $previousKm = $km;
            }
            $points[] = ['name' => $parts[0], 'km' => $km === null ? null : round($km, 2)];
        }
        if (count($points) < 2 || count($points) > 100) throw new InvalidArgumentException('Add at least two and no more than 100 passing points.');
        if (mb_strtolower($points[0]['name']) !== mb_strtolower($origin) || mb_strtolower($points[count($points) - 1]['name']) !== mb_strtolower($destination)) throw new InvalidArgumentException('Passing points must begin at the origin and end at the destination.');
        if ($points[0]['km'] !== 0.0 || abs($points[count($points) - 1]['km'] - $routeDistance) > 0.01) throw new InvalidArgumentException('The origin must be 0 km and the final point must match route distance.');
        return $points;
    }

    private function decimal(mixed $value, float $minimum, float $maximum): ?float
    {
        if (!is_numeric($value)) return null;
        $number = (float) $value;
        return ($number < $minimum || $number > $maximum) ? null : round($number, 2);
    }

    private function validDate(mixed $date): ?string
    {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return null;
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date ? $date : null;
    }

    private static function normalizeMobile(string $mobile): string
    {
        $mobile = preg_replace('/[\s()-]/', '', $mobile) ?? '';
        return str_starts_with($mobile, '09') ? '+63' . substr($mobile, 1) : $mobile;
    }
}
