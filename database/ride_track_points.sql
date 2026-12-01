CREATE TABLE IF NOT EXISTS ride_track_points (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ride_request_id BIGINT UNSIGNED NOT NULL,
    segment_number INT UNSIGNED NOT NULL DEFAULT 0,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ride_track_points_ride_order_index (ride_request_id, id),
    CONSTRAINT ride_track_points_ride_fk FOREIGN KEY (ride_request_id) REFERENCES ride_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-12-ride-track-points-v1');
