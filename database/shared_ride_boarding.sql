-- Add direct body-number boarding and independent passenger tracking to existing ride rows.
ALTER TABLE ride_requests
    MODIFY status ENUM('pending','accepted','arrived','in_progress','in_transit','awaiting_payment','completed','declined','cancelled') NOT NULL DEFAULT 'pending',
    MODIFY total_km DECIMAL(9,4) NULL,
    ADD COLUMN IF NOT EXISTS trip_reference VARCHAR(32) NULL AFTER id,
    ADD COLUMN IF NOT EXISTS body_number VARCHAR(20) NULL AFTER driver_id,
    ADD COLUMN IF NOT EXISTS fare_type ENUM('regular','discounted') NOT NULL DEFAULT 'regular' AFTER passenger_type,
    ADD COLUMN IF NOT EXISTS start_lat DECIMAL(10,7) NULL AFTER started_at,
    ADD COLUMN IF NOT EXISTS start_lng DECIMAL(10,7) NULL AFTER start_lat,
    ADD COLUMN IF NOT EXISTS current_lat DECIMAL(10,7) NULL AFTER start_lng,
    ADD COLUMN IF NOT EXISTS current_lng DECIMAL(10,7) NULL AFTER current_lat,
    ADD COLUMN IF NOT EXISTS location_updated_at DATETIME NULL AFTER current_lng,
    ADD UNIQUE INDEX IF NOT EXISTS ride_requests_trip_reference_unique (trip_reference),
    ADD INDEX IF NOT EXISTS ride_requests_driver_active_boarding (driver_id,status,created_at);

UPDATE ride_requests rr
JOIN driver_profiles dp ON dp.user_id=rr.driver_id
SET rr.body_number=dp.body_number
WHERE rr.body_number IS NULL AND rr.driver_id IS NOT NULL;

CREATE OR REPLACE VIEW ride_bookings AS SELECT id,trip_reference,passenger_id,driver_id,body_number,route_id,origin_point_id,destination_point_id,passenger_type,fare_type,distance_km,base_fare_applied,succeeding_amount,discount_rate_applied,fare_amount,fare_matrix_id,status,driver_response_at,arrived_at,started_at,start_lat,start_lng,current_lat,current_lng,location_updated_at,completed_at,total_km,total_fare,ended_at,payment_confirmed_at,created_at,updated_at FROM ride_requests;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-shared-ride-boarding-v1');
