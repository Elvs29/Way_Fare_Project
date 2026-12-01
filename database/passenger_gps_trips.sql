-- Add route-less completed GPS trips while preserving all existing route fare rows.
ALTER TABLE fare_logs
    MODIFY route_id BIGINT UNSIGNED NULL,
    MODIFY origin_point_id BIGINT UNSIGNED NULL,
    MODIFY destination_point_id BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS trip_label VARCHAR(180) NULL AFTER fare_matrix_id,
    ADD COLUMN IF NOT EXISTS origin_latitude DECIMAL(10,7) NULL AFTER trip_label,
    ADD COLUMN IF NOT EXISTS origin_longitude DECIMAL(10,7) NULL AFTER origin_latitude,
    ADD COLUMN IF NOT EXISTS destination_latitude DECIMAL(10,7) NULL AFTER origin_longitude,
    ADD COLUMN IF NOT EXISTS destination_longitude DECIMAL(10,7) NULL AFTER destination_latitude,
    ADD COLUMN IF NOT EXISTS elapsed_seconds INT UNSIGNED NULL AFTER destination_longitude;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-passenger-gps-trips-v1');
