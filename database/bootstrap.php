<?php
declare(strict_types=1);

function wayfareExecuteMigrationSql(PDO $connection, string $sql): void
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($sql)) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement === '' || preg_match('/^(CREATE\s+DATABASE|USE\s+)/i', $statement)) continue;

        if (str_contains(strtoupper($statement), 'IF NOT EXISTS')
            && preg_match('/^ALTER\s+TABLE\s+`?([A-Za-z0-9_]+)`?\s+(.+)$/is', $statement, $matches)) {
            $table = $matches[1];
            $clauses = preg_split('/,\s*(?=(?:ADD|MODIFY|CHANGE|DROP)\s)/i', $matches[2]) ?: [];
            $pending = [];
            foreach ($clauses as $clause) {
                $clause = trim($clause);
                if (preg_match('/^ADD\s+COLUMN\s+IF\s+NOT\s+EXISTS\s+`?([A-Za-z0-9_]+)`?/i', $clause, $column)) {
                    $check = $connection->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=:table_name AND column_name=:column_name LIMIT 1');
                    $check->execute(['table_name' => $table, 'column_name' => $column[1]]);
                    if ($check->fetchColumn()) continue;
                    $clause = preg_replace('/\bIF\s+NOT\s+EXISTS\b/i', '', $clause, 1) ?? $clause;
                } elseif (preg_match('/^ADD\s+(?:UNIQUE\s+)?INDEX\s+IF\s+NOT\s+EXISTS\s+`?([A-Za-z0-9_]+)`?/i', $clause, $index)) {
                    $check = $connection->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=:table_name AND index_name=:index_name LIMIT 1');
                    $check->execute(['table_name' => $table, 'index_name' => $index[1]]);
                    if ($check->fetchColumn()) continue;
                    $clause = preg_replace('/\bIF\s+NOT\s+EXISTS\b/i', '', $clause, 1) ?? $clause;
                }
                $pending[] = $clause;
            }
            if (!$pending) continue;
            $statement = 'ALTER TABLE `' . $table . '` ' . implode(', ', $pending);
        }
        $connection->exec($statement);
    }
}

function wayfareDatabase(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) return $connection;

    date_default_timezone_set('Asia/Manila');

    $host = getenv('WAYFARE_DB_HOST') ?: '127.0.0.1';
    $name = getenv('WAYFARE_DB_NAME') ?: 'wayfare';
    $user = getenv('WAYFARE_DB_USER') ?: 'root';
    $pass = getenv('WAYFARE_DB_PASS') ?: '';
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        throw new RuntimeException('Invalid WayFare database name.');
    }

    $server = new PDO("mysql:host={$host};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $server->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $connection = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $connection->exec("SET time_zone = '+08:00'");

    $migrationReady = false;
    try {
        $check = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version = :version');
        $check->execute(['version' => '2026-11-role-portals-v1']);
        $migrationReady = (bool) $check->fetchColumn();
    } catch (PDOException) {
        $migrationReady = false;
    }

    if (!$migrationReady) {
        $schemaFile = __DIR__ . '/database.sql';
        $schema = file_get_contents($schemaFile);
        if ($schema === false) throw new RuntimeException('WayFare database schema could not be read.');
        $schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? $schema;
        $statements = preg_split('/;\s*(?:\r?\n|$)/', trim($schema)) ?: [];
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement === '' || preg_match('/^(CREATE\s+DATABASE|USE\s+)/i', $statement)) continue;
            wayfareExecuteMigrationSql($connection, $statement);
        }
    }

    $rideRequestsReady = false;
    try {
        $check = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version = :version');
        $check->execute(['version' => '2026-11-ride-requests-v1']);
        $rideRequestsReady = (bool) $check->fetchColumn();
    } catch (PDOException) {
        $rideRequestsReady = false;
    }
    if (!$rideRequestsReady) {
        $migration = file_get_contents(__DIR__ . '/ride_requests.sql');
        if ($migration === false) throw new RuntimeException('WayFare ride request migration could not be read.');
        wayfareExecuteMigrationSql($connection, $migration);
        $connection->exec("INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-ride-requests-v1')");
    }

    $trackingVersion = '2026-11-live-trip-tracking-v1';
    $trackingCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $trackingCheck->execute(['version' => $trackingVersion]);
    if (!$trackingCheck->fetchColumn()) {
        $trackingSql = file_get_contents(__DIR__ . '/ride_tracking.sql');
        if ($trackingSql === false) throw new RuntimeException('WayFare live tracking migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($trackingSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    $gpsTripsVersion = '2026-11-passenger-gps-trips-v1';
    $gpsTripsCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $gpsTripsCheck->execute(['version' => $gpsTripsVersion]);
    if (!$gpsTripsCheck->fetchColumn()) {
        $gpsTripsSql = file_get_contents(__DIR__ . '/passenger_gps_trips.sql');
        if ($gpsTripsSql === false) throw new RuntimeException('WayFare passenger GPS trip migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($gpsTripsSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    $directionsVersion = '2026-11-passenger-trip-directions-v1';
    $directionsCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $directionsCheck->execute(['version' => $directionsVersion]);
    if (!$directionsCheck->fetchColumn()) {
        $directionsSql = file_get_contents(__DIR__ . '/passenger_trip_directions.sql');
        if ($directionsSql === false) throw new RuntimeException('WayFare trip directions migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($directionsSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
        $mark = $connection->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (:version)');
        $mark->execute(['version' => $directionsVersion]);
    }

    $cashConfirmationVersion = '2026-11-ride-cash-confirmation-v1';
    $cashConfirmationCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $cashConfirmationCheck->execute(['version' => $cashConfirmationVersion]);
    if (!$cashConfirmationCheck->fetchColumn()) {
        $cashConfirmationSql = file_get_contents(__DIR__ . '/ride_cash_confirmation.sql');
        if ($cashConfirmationSql === false) throw new RuntimeException('WayFare cash confirmation migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($cashConfirmationSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    $fareBookingLinkVersion = '2026-11-fare-log-booking-link-v1';
    $fareBookingLinkCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $fareBookingLinkCheck->execute(['version' => $fareBookingLinkVersion]);
    if (!$fareBookingLinkCheck->fetchColumn()) {
        $fareBookingLinkSql = file_get_contents(__DIR__ . '/fare_log_booking_link.sql');
        if ($fareBookingLinkSql === false) throw new RuntimeException('WayFare fare-log booking migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($fareBookingLinkSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    $sharedRideVersion = '2026-11-shared-ride-boarding-v1';
    $sharedRideCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $sharedRideCheck->execute(['version' => $sharedRideVersion]);
    if (!$sharedRideCheck->fetchColumn()) {
        $sharedRideSql = file_get_contents(__DIR__ . '/shared_ride_boarding.sql');
        if ($sharedRideSql === false) throw new RuntimeException('WayFare shared-ride boarding migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($sharedRideSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    $sharedRideBodyVersion = '2026-11-shared-ride-body-field-v1';
    $sharedRideBodyCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $sharedRideBodyCheck->execute(['version' => $sharedRideBodyVersion]);
    if (!$sharedRideBodyCheck->fetchColumn()) {
        $legacyBodyColumn = $connection->query("SHOW COLUMNS FROM ride_requests LIKE 'boarded_body_number'")->fetch();
        $canonicalBodyColumn = $connection->query("SHOW COLUMNS FROM ride_requests LIKE 'body_number'")->fetch();
        if ($legacyBodyColumn && !$canonicalBodyColumn) {
            $connection->exec('ALTER TABLE ride_requests CHANGE COLUMN boarded_body_number body_number VARCHAR(20) NULL AFTER driver_id');
        }
        $sharedRideBodySql = file_get_contents(__DIR__ . '/shared_ride_body_field.sql');
        if ($sharedRideBodySql === false) throw new RuntimeException('WayFare shared-ride body-number migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($sharedRideBodySql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    $distancePrecisionVersion = '2026-11-shared-ride-distance-precision-v1';
    $distancePrecisionCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $distancePrecisionCheck->execute(['version' => $distancePrecisionVersion]);
    if (!$distancePrecisionCheck->fetchColumn()) {
        $distancePrecisionSql = file_get_contents(__DIR__ . '/shared_ride_distance_precision.sql');
        if ($distancePrecisionSql === false) throw new RuntimeException('WayFare trip-distance precision migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($distancePrecisionSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    $oneTapVersion = '2026-11-one-tap-trip-history-v2';
    $oneTapCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $oneTapCheck->execute(['version' => $oneTapVersion]);
    if (!$oneTapCheck->fetchColumn()) {
        $oneTapSql = file_get_contents(__DIR__ . '/one_tap_trip_history.sql');
        if ($oneTapSql === false) throw new RuntimeException('WayFare one-tap trip migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($oneTapSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    $activeStatusVersion = '2026-11-active-trip-status-v1';
    $activeStatusCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $activeStatusCheck->execute(['version' => $activeStatusVersion]);
    if (!$activeStatusCheck->fetchColumn()) {
        $activeStatusSql = file_get_contents(__DIR__ . '/active_trip_status.sql');
        if ($activeStatusSql === false) throw new RuntimeException('WayFare active-trip status migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($activeStatusSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }

    foreach ([
        '2026-11-panabo-barangays-v1' => __DIR__ . '/panabo_barangays.sql',
        '2026-11-panabo-fare-v1' => __DIR__ . '/panabo_fare_2026.sql',
        '2026-11-route-directory-v2' => __DIR__ . '/route_directory_v2.sql',
    ] as $version => $migrationFile) {
        $check = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version = :version');
        $check->execute(['version' => $version]);
        if ($check->fetchColumn()) continue;
        $migration = file_get_contents($migrationFile);
        if ($migration === false) throw new RuntimeException('WayFare Panabo master-data migration could not be read.');
        wayfareExecuteMigrationSql($connection, $migration);
        $mark = $connection->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (:version)');
        $mark->execute(['version' => $version]);
    }

    $locationsVersion = '2026-11-panabo-locations-v1';
    $locationsCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $locationsCheck->execute(['version' => $locationsVersion]);
    if (!$locationsCheck->fetchColumn()) {
        $locationsSql = file_get_contents(__DIR__ . '/panabo_locations.sql');
        if ($locationsSql === false) throw new RuntimeException('WayFare Panabo locations seed could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($locationsSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
        $mark = $connection->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (:version)');
        $mark->execute(['version' => $locationsVersion]);
    }

    $nartatezVersion = '2026-12-panabo-nartatez-location-v1';
    $nartatezCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $nartatezCheck->execute(['version' => $nartatezVersion]);
    if (!$nartatezCheck->fetchColumn()) {
        $nartatezSql = file_get_contents(__DIR__ . '/panabo_nartatez_location.sql');
        if ($nartatezSql === false) throw new RuntimeException('Nartatez Village location seed could not be read.');
        wayfareExecuteMigrationSql($connection, $nartatezSql);
        $mark = $connection->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (:version)');
        $mark->execute(['version' => $nartatezVersion]);
    }

    $tripLabelsVersion = '2026-11-panabo-trip-location-labels-v1';
    $tripLabelsCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $tripLabelsCheck->execute(['version' => $tripLabelsVersion]);
    if (!$tripLabelsCheck->fetchColumn()) {
        $tripLabelsSql = file_get_contents(__DIR__ . '/panabo_location_trip_labels.sql');
        if ($tripLabelsSql === false) throw new RuntimeException('WayFare trip-location migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($tripLabelsSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }
    $trackVersion = '2026-12-ride-track-points-v1';
    $trackCheck = $connection->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
    $trackCheck->execute(['version' => $trackVersion]);
    if (!$trackCheck->fetchColumn()) {
        $trackSql = file_get_contents(__DIR__ . '/ride_track_points.sql');
        if ($trackSql === false) throw new RuntimeException('WayFare trip trail migration could not be read.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($trackSql)) ?: [] as $statement) {
            if (trim($statement) !== '') wayfareExecuteMigrationSql($connection, trim($statement));
        }
    }
    return $connection;
}
