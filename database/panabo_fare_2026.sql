ALTER TABLE fare_matrices
    ADD COLUMN IF NOT EXISTS discounted_base_fare DECIMAL(8,2) NOT NULL DEFAULT 13.00 AFTER base_fare,
    ADD COLUMN IF NOT EXISTS fuel_price_per_liter DECIMAL(8,2) NULL AFTER discount_rate;

UPDATE fare_matrices SET is_active=0 WHERE is_active=1;
INSERT INTO fare_matrices (base_fare,discounted_base_fare,base_distance_km,succeeding_rate,discount_rate,fuel_price_per_liter,effective_from,is_active,source_note,updated_by)
SELECT 15.00,13.00,3.00,2.00,0.00,69.50,'2026-11-17',1,
       'Panabo 2026: DOE-MFO common RON 91 price ₱69.50/L (17–23 Nov 2026); applicable ₱60–69.99 fare band: first 3 km ₱15 regular / ₱13 student, senior, PWD; succeeding km ₱2. Panabo City Cost of Doing Business and TMDS City Ordinance 43-2023 advisory.',
       (SELECT id FROM users WHERE role='admin' AND is_active=1 ORDER BY id LIMIT 1)
WHERE NOT EXISTS (SELECT 1 FROM fare_matrices WHERE source_note LIKE 'Panabo 2026: DOE-MFO common RON 91%');
