<?php
declare(strict_types=1);

function wayfareFareSummary(PDO $db, int $userId, string $role): array
{
    $summary = [];
    foreach (['day', 'week', 'month'] as $period) {
        [$from, $until] = FareCalculator::periodBounds($period);
        $query = $db->prepare("SELECT COALESCE(SUM(fare_amount),0) AS total,COUNT(*) AS trips,COALESCE(SUM(distance_km),0) AS distance_km FROM fare_logs WHERE user_id=:user_id AND user_role=:role AND ride_request_id IS NOT NULL AND created_at>=:from_date AND created_at<:until_date");
        $query->execute(['user_id' => $userId, 'role' => $role, 'from_date' => $from, 'until_date' => $until]);
        $summary[$period] = $query->fetch();
    }
    return $summary;
}
