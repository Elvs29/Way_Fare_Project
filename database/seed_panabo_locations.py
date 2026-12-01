"""Generate the repeatable SQL seed for the Panabo location reference table.

Coordinates are approximate neighborhood reference points, not surveyed addresses.
The street/purok labels come from the WayFare Panabo directory supplied by the
project owner; where only a barangay was supplied, a generic proper/centro label
is used instead of inventing a street name.
"""
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parent
barangay_source = (ROOT / "panabo_barangays.php").read_text(encoding="utf-8")
names = re.findall(r"^\s*'([^']+)'\s*,?$", barangay_source, re.M)
classification_source = (ROOT / "panabo_barangays.sql").read_text(encoding="utf-8")
classes = {name: kind for _, name, kind in re.findall(r"\('([^']+)','([^']+)','(urban|rural)'\)", classification_source)}

# Approximate barangay anchors. Specific coordinates from existing WayFare route
# references are retained; other barangay centers are locality-level estimates.
coords = {
    'A. O. Floirendo': (7.3330, 125.6510), 'Datu Abdul Dadia': (7.3350, 125.6910),
    'Buenavista': (7.2730, 125.6420), 'Cacao': (7.2570, 125.6630),
    'Cagangohan': (7.2846503, 125.6814703), 'Consolacion': (7.2520, 125.7040),
    'Dapco': (7.3070, 125.6180), 'Gredu': (7.308055, 125.674119),
    'J.P. Laurel': (7.2930, 125.6920), 'Kasilak': (7.2990, 125.6460),
    'Katipunan': (7.2800, 125.6270), 'Katualan': (7.2700, 125.6750),
    'Kauswagan': (7.2510, 125.6510), 'Kiotoy': (7.2420, 125.6800),
    'Little Panay': (7.2880, 125.7200), 'Lower Panaga': (7.3170, 125.7270),
    'Mabunao': (7.3220, 125.7100), 'Maduao': (7.2560, 125.6260),
    'Malativas': (7.2860, 125.6550), 'Manay': (7.3040, 125.6990),
    'Nanyo': (7.2700, 125.7200), 'New Malaga': (7.2210, 125.7050),
    'New Malitbog': (7.2380, 125.7220), 'New Pandan': (7.3097, 125.6880),
    'New Visayas': (7.3230, 125.6800), 'Quezon': (7.3150, 125.6950),
    'Salvacion': (7.3210, 125.7000), 'San Francisco': (7.3068, 125.6803),
    'San Nicolas': (7.3020, 125.6640), 'San Roque': (7.2890, 125.6410),
    'San Vicente': (7.3088, 125.7003), 'Santa Cruz': (7.2900, 125.7040),
    'Santo Niño': (7.2990, 125.6890), 'Sindaton': (7.2630, 125.7370),
    'Southern Davao': (7.2930, 125.6720), 'Tagpore': (7.3420, 125.7040),
    'Tibungol': (7.3350, 125.7280), 'Upper Licanan': (7.3250, 125.7440),
    'Waterfall': (7.3110, 125.7500), 'San Pedro': (7.2980, 125.6760),
}

special = {
    'San Vicente': (12, ['Barangay San Vicente Road', 'Quirino Street', 'Magsaysay Street', 'Aguinaldo Street', 'Wharf Road', 'Ybañez Subdivision', 'Arnold & Lorsing Subdivision']),
    'Gredu': (15, ['Davao–Agusan National Highway', 'Quezon Street', 'Rizal Street', 'Panabo City Flyover', 'Panabo Public Market', 'Tadeco Road', 'Jasmin Street', 'Mabitad Street', 'Slaughter Road']),
    'New Pandan': (10, ['Davao del Norte State College (DNSC) Road', 'Mansanitas Street', 'Strawberry Street', 'Durian Street', 'Avocado Street', 'Lanzones Street', 'Tambis', 'Purok 3-A', 'Purok 4', 'Purok 7', 'Felgon Subdivision', 'Dongallo Residences', 'Rivera Medical Center']),
    'Cagangohan': (14, ['Cagangohan Road', 'Panabo Wharf / Port Road', 'Coastal Road', 'Purok Sto. Niño', 'Purok Malipayon', 'Purok Masagana']),
    'Santo Niño': (10, ['Santo Niño Road', 'Wharf Road', 'Purok Centro', 'Purok Riverside']),
    'San Francisco': (12, ['National Highway', 'Gaisano Grand Mall Panabo', 'Panabo City Hall / New City Hall Road', 'Arguelles Street', 'Adlaon Street', 'Duterte Street', 'Nangka Street', 'Esmeralda Subdivision']),
    'Salvacion': (9, ['Salvacion Main Road', 'Purok Proper', 'Purok Pag-asa']),
    'Datu Abdul Dadia': (10, ['Datu Abdul Main Road', 'Purok Centro', 'Purok Kalayaan']),
    'Southern Davao': (8, ['Southern Davao Highway', 'Purok Crossing', 'Purok Masikap']),
    'J.P. Laurel': (8, ['J.P. Laurel Road', 'Purok Proper']),
    'Buenavista': (7, ['Buenavista Road', 'Purok Centro']),
}

def quote(value):
    return "'" + str(value).replace("'", "''") + "'"

rows = []
for name in names:
    if name not in coords:
        raise SystemExit(f"Missing coordinate for official barangay: {name}")
    urban = classes.get(name, 'rural') == 'urban'
    lat, lng = coords[name]
    if name in special:
        purok_count, places = special[name]
        for i in range(1, purok_count + 1):
            # Small offsets represent approximate neighborhood reference points.
            dlat = ((i - 1) % 4 - 1.5) * 0.00055
            dlng = ((i - 1) // 4 - 1.0) * 0.00055
            rows.append((name, f'Purok {i}', f'Purok {i}', lat + dlat, lng + dlng, urban))
        for i, place in enumerate(places):
            dlat = ((i % 5) - 2) * 0.00042
            dlng = ((i // 5) - 0.8) * 0.00042
            rows.append((name, 'Barangay reference', place, lat + dlat, lng + dlng, urban))
    else:
        for i in range(1, 7):
            dlat = ((i - 1) % 3 - 1) * 0.00085
            dlng = ((i - 1) // 3 - 0.5) * 0.00085
            rows.append((name, f'Purok {i}', f'Purok {i}', lat + dlat, lng + dlng, urban))
        rows.append((name, 'Barangay Proper', 'Barangay Proper / Centro Road', lat, lng, urban))

# Named neighborhood anchor used by the live location label. The marker itself
# continues to use the device's GPS fix rather than this approximate reference.
rows.append(('Cagangohan', 'Nartatez Village', 'Nartatez Village', 7.2839200, 125.6776200, 1))

lines = [
    "-- WayFare Panabo location reference. Coordinates are approximate neighborhood points, not surveyed house/street coordinates.",
    "CREATE TABLE IF NOT EXISTS panabo_locations (",
    "  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,",
    "  barangay VARCHAR(100) NOT NULL,",
    "  purok_or_subdivision VARCHAR(140) NOT NULL,",
    "  street_or_landmark VARCHAR(180) NOT NULL,",
    "  lat DECIMAL(10,7) NOT NULL,",
    "  lng DECIMAL(10,7) NOT NULL,",
    "  is_urban TINYINT(1) NOT NULL DEFAULT 0,",
    "  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,",
    "  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,",
    "  UNIQUE KEY panabo_location_identity (barangay,purok_or_subdivision,street_or_landmark),",
    "  INDEX panabo_locations_barangay_index (barangay),",
    "  INDEX panabo_locations_coordinates_index (lat,lng)",
    ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
    "INSERT INTO panabo_locations (barangay,purok_or_subdivision,street_or_landmark,lat,lng,is_urban) VALUES",
]
values = []
for barangay, purok, street, lat, lng, urban in rows:
    values.append(f"({quote(barangay)},{quote(purok)},{quote(street)},{lat:.7f},{lng:.7f},{1 if urban else 0})")
lines.append(",\n".join(values))
lines.append("ON DUPLICATE KEY UPDATE lat=VALUES(lat),lng=VALUES(lng),is_urban=VALUES(is_urban);")
(ROOT / 'panabo_locations.sql').write_text('\n'.join(lines) + '\n', encoding='utf-8')
print(f"Generated {len(rows)} location references for {len(names)} barangays.")
