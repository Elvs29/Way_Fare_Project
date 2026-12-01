-- Persist approximate Panabo reference labels at trip start and stop.
ALTER TABLE ride_requests
    ADD COLUMN IF NOT EXISTS start_location_label VARCHAR(220) NULL AFTER start_lng,
    ADD COLUMN IF NOT EXISTS end_location_label VARCHAR(220) NULL AFTER start_location_label;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-panabo-trip-location-labels-v1');
