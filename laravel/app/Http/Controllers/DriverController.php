<?php

namespace App\Http\Controllers;

use App\Services\FareQuote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DriverController extends Controller
{
    public function index(Request $request)
    {
        $userId = (int) $request->user()->id;
        $profile = DB::table('driver_profiles')->where('user_id', $userId)->first();
        $routes = DB::table('routes')->where('status', 'active')->where('is_validated', 1)->orderBy('route_name')->get();
        foreach ($routes as $route) $route->points = DB::table('route_passing_points')->where('route_id', $route->id)->orderBy('point_order')->get()->all();
        $period = $request->query('period') === 'week' ? 'week' : 'day';
        $from = $period === 'week' ? now()->startOfWeek() : now()->startOfDay();
        $logs = DB::table('fare_logs as f')->join('routes as r', 'r.id', '=', 'f.route_id')
            ->join('route_passing_points as o', 'o.id', '=', 'f.origin_point_id')->join('route_passing_points as d', 'd.id', '=', 'f.destination_point_id')
            ->where('f.user_id', $userId)->where('f.user_role', 'driver')->where('f.created_at', '>=', $from)->orderByDesc('f.created_at')->limit(100)->get();
        $total = DB::table('fare_logs')->where('user_id', $userId)->where('user_role', 'driver')->where('created_at', '>=', $from)->sum('fare_amount');
        return view('driver.dashboard', ['profile' => $profile, 'routes' => $routes->all(), 'matrix' => DB::table('fare_matrices')->where('is_active', 1)->orderByDesc('effective_from')->first(), 'logs' => $logs, 'total' => $total, 'period' => $period]);
    }

    public function storeFareLog(Request $request, FareQuote $quote): JsonResponse
    {
        $data = $request->validate(['route_id' => ['required', 'integer'], 'origin_point_id' => ['required', 'integer'], 'destination_point_id' => ['required', 'integer'], 'passenger_type' => ['required', 'in:regular,student,senior,pwd']]);
        $fare = $quote->calculate((int) $data['route_id'], (int) $data['origin_point_id'], (int) $data['destination_point_id'], $data['passenger_type']);
        $id = DB::table('fare_logs')->insertGetId([
            'user_id' => (int) $request->user()->id, 'user_role' => 'driver',
            'route_id' => (int) $data['route_id'], 'origin_point_id' => (int) $data['origin_point_id'],
            'destination_point_id' => (int) $data['destination_point_id'], 'passenger_type' => $data['passenger_type'],
            'distance_km' => $fare['distance_km'], 'base_fare_applied' => $fare['matrix']->base_fare,
            'succeeding_amount' => $fare['succeeding_amount'], 'discount_rate_applied' => $fare['discount_rate'],
            'fare_amount' => $fare['fare_amount'], 'fare_matrix_id' => $fare['matrix']->id, 'created_at' => now(),
        ]);
        return response()->json(['ok' => true, 'id' => $id, 'fare_amount' => $fare['fare_amount']]);
    }
}
