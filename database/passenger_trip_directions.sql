-- Keep existing trip rows; store the passenger-selected place names with each new GPS trip.
ALTER TABLE fare_logs
    ADD COLUMN IF NOT EXISTS trip_origin VARCHAR(160) NULL AFTER trip_label,
    ADD COLUMN IF NOT EXISTS trip_destination VARCHAR(160) NULL AFTER trip_origin;
