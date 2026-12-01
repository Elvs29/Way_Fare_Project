<?php
declare(strict_types=1);

/**
 * Return the closest seeded local reference point for a Panabo coordinate.
 * Stored coordinates are approximate neighborhood anchors, not house-level GPS.
 */
function wayfareNearestPanaboLocation(PDO $db, float $latitude, float $longitude): ?array
{
    if ($latitude < 7.15 || $latitude > 7.45 || $longitude < 125.50 || $longitude > 125.85) return null;

    $locations = $db->query('SELECT barangay,purok_or_subdivision,street_or_landmark,lat,lng,is_urban FROM panabo_locations')->fetchAll();
    $nearest = null;
    $shortest = INF;
    foreach ($locations as $location) {
        $lat1 = deg2rad($latitude);
        $lat2 = deg2rad((float) $location['lat']);
        $deltaLat = $lat2 - $lat1;
        $deltaLng = deg2rad((float) $location['lng'] - $longitude);
        $a = sin($deltaLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($deltaLng / 2) ** 2;
        $meters = 6371000 * 2 * atan2(sqrt($a), sqrt(max(0, 1 - $a)));
        if ($meters < $shortest) {
            $shortest = $meters;
            $nearest = $location;
        }
    }
    if (!$nearest || $shortest > 2500) return null;

    $nearest['lat'] = (float) $nearest['lat'];
    $nearest['lng'] = (float) $nearest['lng'];
    $nearest['is_urban'] = (bool) $nearest['is_urban'];
    $nearest['distance_m'] = (int) round($shortest);
    $nearest['approximate'] = true;
    $labelParts = [];
    foreach ([$nearest['street_or_landmark'], $nearest['purok_or_subdivision'], $nearest['barangay']] as $part) {
        $part = trim((string) $part);
        if ($part === '') continue;
        $key = mb_strtolower(preg_replace('/\s+/u', ' ', $part) ?? $part, 'UTF-8');
        $existingKeys = array_map(static fn(string $existing): string => mb_strtolower(preg_replace('/\s+/u', ' ', $existing) ?? $existing, 'UTF-8'), $labelParts);
        if (!in_array($key, $existingKeys, true)) $labelParts[] = $part;
    }
    $nearest['label'] = implode(', ', $labelParts);
    return $nearest;
}

function wayfarePanaboTripLabel(PDO $db, float $latitude, float $longitude): string
{
    $nearest = wayfareNearestPanaboLocation($db, $latitude, $longitude);
    if ($nearest && $nearest['distance_m'] <= 300) {
        return 'Near ' . $nearest['label'];
    }

    return sprintf('GPS %.5f, %.5f', $latitude, $longitude);
}
