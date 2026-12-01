INSERT INTO panabo_locations (barangay,purok_or_subdivision,street_or_landmark,lat,lng,is_urban)
VALUES ('Cagangohan','Nartatez Village','Nartatez Village',7.2839200,125.6776200,1)
ON DUPLICATE KEY UPDATE lat=VALUES(lat),lng=VALUES(lng),is_urban=VALUES(is_urban);
