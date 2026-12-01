<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FareQuote
{
    public function calculate(int $routeId, int $originPointId, int $destinationPointId, string $passengerType): array
    {
        if (!in_array($passengerType, ['regular', 'student', 'senior', 'pwd'], true)) {
            throw ValidationException::withMessages(['passenger_type' => 'Choose a valid passenger type.']);
        }
        $route = DB::table('routes')->where('id', $routeId)->where('status', 'active')->where('is_validated', 1)->first();
        if (!$route) throw ValidationException::withMessages(['route_id' => 'Choose an active, validated route.']);
        $points = DB::table('route_passing_points')->where('route_id', $routeId)->whereIn('id', [$originPointId, $destinationPointId])->orderBy('point_order')->get();
        if ($points->count() !== 2 || (int) $points[0]->id !== $originPointId || (int) $points[1]->id !== $destinationPointId) {
            throw ValidationException::withMessages(['destination_point_id' => 'Choose two passing points in route order.']);
        }
        $distance = round((float) $points[1]->km_from_origin - (float) $points[0]->km_from_origin, 2);
        if ($distance <= 0) throw ValidationException::withMessages(['destination_point_id' => 'Destination must follow the origin.']);
        $matrix = DB::table('fare_matrices')->where('is_active', 1)->whereDate('effective_from', '<=', now()->toDateString())->orderByDesc('effective_from')->orderByDesc('id')->first();
        if (!$matrix) throw ValidationException::withMessages(['route_id' => 'Fare rates are not active yet.']);
        $units = (int) ceil(max(0, $distance - (float) $matrix->base_distance_km) - 0.000001);
        $succeeding = round($units * (float) $matrix->succeeding_rate, 2);
        $regular = round((float) $matrix->base_fare + $succeeding, 2);
        $discountRate = $passengerType === 'regular' ? 0 : (float) $matrix->discount_rate;
        $discount = round($regular * $discountRate / 100, 2);

        return [
            'route' => $route, 'origin' => $points[0], 'destination' => $points[1],
            'matrix' => $matrix, 'distance_km' => $distance, 'succeeding_amount' => $succeeding,
            'discount_rate' => $discountRate, 'fare_amount' => max(0, round($regular - $discount, 2)),
        ];
    }
}
