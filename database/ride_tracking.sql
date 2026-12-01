ALTER TABLE driver_profiles
    ADD COLUMN IF NOT EXISTS is_online TINYINT(1) NOT NULL DEFAULT 0 AFTER verification_status,
    ADD COLUMN IF NOT EXISTS last_latitude DECIMAL(10,7) NULL AFTER is_online,
    ADD COLUMN IF NOT EXISTS last_longitude DECIMAL(10,7) NULL AFTER last_latitude,
    ADD COLUMN IF NOT EXISTS location_updated_at TIMESTAMP NULL AFTER last_longitude;

ALTER TABLE ride_requests
    MODIFY status ENUM('pending','accepted','arrived','in_progress','in_transit','awaiting_payment','completed','declined','cancelled') NOT NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS arrived_at TIMESTAMP NULL AFTER driver_response_at,
    ADD COLUMN IF NOT EXISTS started_at TIMESTAMP NULL AFTER arrived_at,
    ADD COLUMN IF NOT EXISTS completed_at TIMESTAMP NULL AFTER started_at;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-live-trip-tracking-v1');
