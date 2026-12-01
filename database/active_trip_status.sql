ALTER TABLE ride_requests
    MODIFY status ENUM('pending','accepted','arrived','in_progress','in_transit','active','awaiting_payment','completed','declined','cancelled') NOT NULL DEFAULT 'pending';

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-active-trip-status-v1');
