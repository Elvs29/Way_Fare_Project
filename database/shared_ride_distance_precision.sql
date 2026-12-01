ALTER TABLE ride_requests MODIFY total_km DECIMAL(9,4) NULL;
ALTER TABLE fare_logs MODIFY distance_km DECIMAL(9,4) NOT NULL;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-shared-ride-distance-precision-v1');
