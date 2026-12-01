ALTER TABLE ride_requests
    MODIFY route_id BIGINT UNSIGNED NULL,
    MODIFY origin_point_id BIGINT UNSIGNED NULL,
    MODIFY destination_point_id BIGINT UNSIGNED NULL;

ALTER TABLE fare_logs ADD COLUMN IF NOT EXISTS body_number VARCHAR(20) NULL AFTER ride_request_id;
ALTER TABLE fare_logs ADD COLUMN IF NOT EXISTS fare_type ENUM('regular','discounted') NOT NULL DEFAULT 'regular' AFTER body_number;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-one-tap-trip-history-v2');
