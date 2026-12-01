-- Add a passenger-stop / driver-cash-confirmation lifecycle to existing ride requests.
ALTER TABLE ride_requests
    MODIFY status ENUM('pending','accepted','arrived','in_progress','awaiting_payment','completed','declined','cancelled') NOT NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS total_km DECIMAL(7,2) NULL AFTER completed_at,
    ADD COLUMN IF NOT EXISTS total_fare DECIMAL(8,2) NULL AFTER total_km,
    ADD COLUMN IF NOT EXISTS ended_at DATETIME NULL AFTER total_fare,
    ADD COLUMN IF NOT EXISTS payment_confirmed_at DATETIME NULL AFTER ended_at;

CREATE OR REPLACE VIEW ride_bookings AS SELECT * FROM ride_requests;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-ride-cash-confirmation-v1');
