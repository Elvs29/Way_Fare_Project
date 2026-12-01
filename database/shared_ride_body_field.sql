-- Refresh view metadata after adding or renaming the per-booking body number.
CREATE OR REPLACE VIEW ride_bookings AS SELECT id,trip_reference,passenger_id,driver_id,body_number,route_id,origin_point_id,destination_point_id,passenger_type,fare_type,distance_km,base_fare_applied,succeeding_amount,discount_rate_applied,fare_amount,fare_matrix_id,status,driver_response_at,arrived_at,started_at,start_lat,start_lng,current_lat,current_lng,location_updated_at,completed_at,total_km,total_fare,ended_at,payment_confirmed_at,created_at,updated_at FROM ride_requests;

INSERT IGNORE INTO schema_migrations (version) VALUES ('2026-11-shared-ride-body-field-v1');
