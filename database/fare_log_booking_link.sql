-- Distinguish confirmed booked rides from fare calculator reference checks.
ALTER TABLE fare_logs
    ADD COLUMN IF NOT EXISTS ride_request_id BIGINT UNSIGNED NULL AFTER user_role,
    ADD INDEX IF NOT EXISTS fare_logs_booking_owner_index (ride_request_id,user_id,user_role);

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-fare-log-booking-link-v1');
