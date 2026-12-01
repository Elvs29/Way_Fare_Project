<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date'], 'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'route_id' => ['nullable', 'integer', 'exists:routes,id'],
        ]);
        $start = $filters['start_date'] ?? now()->startOfMonth()->toDateString();
        $end = $filters['end_date'] ?? now()->toDateString();
        $logs = $this->reportQuery($start, $end, isset($filters['route_id']) ? (int) $filters['route_id'] : null)->limit(500)->get();
        $routes = DB::table('routes')->orderBy('route_name')->get();
        foreach ($routes as $route) $route->points = DB::table('route_passing_points')->where('route_id', $route->id)->orderBy('point_order')->get();
        return view('admin.dashboard', [
            'metrics' => [
                'routes' => DB::table('routes')->where('status', 'active')->where('is_validated', 1)->count(),
                'passengers' => DB::table('users')->where('role', 'passenger')->count(),
                'drivers' => DB::table('users')->where('role', 'driver')->count(),
                'trips' => DB::table('fare_logs')->count(),
            ],
            'matrix' => DB::table('fare_matrices')->orderByDesc('is_active')->orderByDesc('effective_from')->first(),
            'routes' => $routes,
            'users' => DB::table('users')->whereIn('role', ['passenger', 'driver'])->orderByDesc('created_at')->get(),
            'logs' => $logs, 'filters' => compact('start', 'end'),
        ]);
    }

    public function saveMatrix(Request $request)
    {
        $data = $request->validate([
            'base_fare' => ['required', 'numeric', 'min:0', 'max:500'],
            'base_distance_km' => ['required', 'numeric', 'gt:0', 'max:100'],
            'succeeding_rate' => ['required', 'numeric', 'min:0', 'max:500'],
            'discount_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'effective_from' => ['required', 'date'], 'source_note' => ['nullable', 'string', 'max:500'],
            'activate_matrix' => ['sometimes', 'boolean'], 'confirm_fare' => ['sometimes', 'accepted'],
        ]);
        $activate = $request->boolean('activate_matrix');
        abort_if($activate && !$request->boolean('confirm_fare'), 422, 'Confirm the fare rules against the approved ordinance before activation.');
        DB::transaction(function () use ($data, $activate, $request) {
            if ($activate) DB::table('fare_matrices')->update(['is_active' => 0]);
            DB::table('fare_matrices')->insert([
                'base_fare' => $data['base_fare'], 'base_distance_km' => $data['base_distance_km'],
                'succeeding_rate' => $data['succeeding_rate'], 'discount_rate' => $data['discount_rate'],
                'effective_from' => $data['effective_from'], 'is_active' => $activate,
                'source_note' => $data['source_note'] ?? null, 'updated_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return back()->with('status', 'Fare matrix saved.');
    }

    public function store(Request $request)
    {
        $data = $this->validateRoute($request);
        $this->persistRoute($data, $request->user()->id);
        return back()->with('status', 'Route saved.');
    }

    public function update(Request $request, int $route)
    {
        $data = $this->validateRoute($request, $route);
        $this->persistRoute($data, $request->user()->id, $route);
        return back()->with('status', 'Route updated.');
    }

    public function destroy(int $route)
    {
        $record = DB::table('routes')->where('id', $route)->first();
        abort_unless($record, 404);
        abort_if($record->status === 'active', 422, 'Deactivate this route before deleting it.');
        DB::table('routes')->where('id', $route)->delete();
        return back()->with('status', 'Route deleted.');
    }

    public function createAccount(Request $request)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['passenger', 'driver'])], 'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:190', 'unique:users,email'], 'mobile' => ['required', 'regex:/^\\+639\\d{9}$/', 'unique:users,mobile'],
            'barangay' => ['required', Rule::in(require base_path('database/panabo_barangays.php'))],
            'password' => ['required', 'string', 'min:8'],
            'body_number' => ['required_if:role,driver', 'nullable', 'unique:driver_profiles,body_number'],
            'mtop_number' => ['required_if:role,driver', 'nullable', 'unique:driver_profiles,mtop_number'],
            'toda_affiliation' => ['required_if:role,driver', 'nullable', 'string', 'max:120'],
            'plate_number' => ['required_if:role,driver', 'nullable', 'unique:driver_profiles,plate_number'],
            'license_number' => ['required_if:role,driver', 'nullable', 'unique:driver_profiles,license_number'],
        ]);
        DB::transaction(function () use ($data) {
            $id = DB::table('users')->insertGetId([
                'name' => $data['name'], 'email' => $data['email'] ?? null, 'mobile' => $data['mobile'],
                'barangay' => $data['barangay'], 'role' => $data['role'], 'password' => Hash::make($data['password']),
                'is_active' => 1, 'must_change_password' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($data['role'] === 'driver') {
                DB::table('driver_profiles')->insert([
                    'user_id' => $id, 'body_number' => $data['body_number'], 'mtop_number' => $data['mtop_number'],
                    'toda_affiliation' => $data['toda_affiliation'], 'plate_number' => $data['plate_number'],
                    'license_number' => $data['license_number'], 'verification_status' => 'pending',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } else DB::table('passengers')->insert(['user_id' => $id, 'created_at' => now()]);
        });
        return back()->with('status', 'Account created.');
    }

    public function updateAccount(Request $request, int $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user)],
            'mobile' => ['required', 'regex:/^\\+639\\d{9}$/', Rule::unique('users', 'mobile')->ignore($user)],
            'barangay' => ['required', Rule::in(require base_path('database/panabo_barangays.php'))],
        ]);
        $updated = DB::table('users')->where('id', $user)->whereIn('role', ['passenger', 'driver'])->update($data + ['updated_at' => now()]);
        abort_unless($updated || DB::table('users')->where('id', $user)->whereIn('role', ['passenger', 'driver'])->exists(), 404);
        return back()->with('status', 'Account updated.');
    }

    public function toggleAccount(Request $request, int $user)
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        abort_if($request->user()->id === $user && !$data['is_active'], 422, 'You cannot deactivate your own admin account.');
        $changed = DB::table('users')->where('id', $user)->whereIn('role', ['passenger', 'driver'])->update(['is_active' => $data['is_active'], 'updated_at' => now()]);
        abort_unless($changed, 404);
        return back()->with('status', 'Account access updated.');
    }

    public function export(Request $request): StreamedResponse
    {
        $data = $request->validate(['start_date' => ['required', 'date'], 'end_date' => ['required', 'date', 'after_or_equal:start_date'], 'route_id' => ['nullable', 'integer']]);
        $rows = $this->reportQuery($data['start_date'], $data['end_date'], isset($data['route_id']) ? (int) $data['route_id'] : null)->cursor();
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'User', 'Role', 'Route', 'Origin', 'Destination', 'Distance km', 'Passenger type', 'Fare PHP']);
            foreach ($rows as $row) fputcsv($out, [$row->created_at, $row->name, $row->user_role, $row->route_name, $row->origin, $row->destination, $row->distance_km, $row->passenger_type, $row->fare_amount]);
            fclose($out);
        }, 'wayfare-fare-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function reportQuery(string $start, string $end, ?int $routeId)
    {
        return DB::table('fare_logs as f')->join('users as u', 'u.id', '=', 'f.user_id')
            ->join('routes as r', 'r.id', '=', 'f.route_id')->join('route_passing_points as o', 'o.id', '=', 'f.origin_point_id')
            ->join('route_passing_points as d', 'd.id', '=', 'f.destination_point_id')
            ->whereBetween('f.created_at', [$start . ' 00:00:00', $end . ' 23:59:59'])
            ->when($routeId, fn($query) => $query->where('f.route_id', $routeId))
            ->orderByDesc('f.created_at')->select('f.*', 'u.name', 'r.route_name', 'o.point_name as origin', 'd.point_name as destination');
    }

    private function validateRoute(Request $request, ?int $route = null): array
    {
        $data = $request->validate([
            'route_code' => ['required', 'string', 'max:20', Rule::unique('routes', 'route_code')->ignore($route)],
            'route_name' => ['required', 'string', 'min:3', 'max:120'], 'origin_name' => ['required', 'string', 'max:120'],
            'destination_name' => ['required', 'string', 'max:120'], 'distance_km' => ['required', 'numeric', 'gt:0', 'max:250'],
            'status' => ['required', Rule::in(['draft', 'active', 'inactive'])], 'passing_points' => ['required', 'string', 'max:12000'],
            'confirm_validation' => ['sometimes', 'accepted'],
        ]);
        abort_if($data['status'] === 'active' && !$request->boolean('confirm_validation'), 422, 'Confirm local route and passing point validation before activation.');
        $points = [];
        foreach (preg_split('/\\r\\n|\\r|\\n/', trim($data['passing_points'])) as $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            abort_if(count($parts) !== 2 || $parts[0] === '' || !is_numeric($parts[1]), 422, 'Use one passing point per line: name | km from origin.');
            $points[] = ['point_name' => $parts[0], 'km_from_origin' => round((float) $parts[1], 2)];
        }
        abort_if(count($points) < 2 || strcasecmp($points[0]['point_name'], $data['origin_name']) || strcasecmp(end($points)['point_name'], $data['destination_name']), 422, 'Passing points must start at origin and end at destination.');
        abort_if((float) $points[0]['km_from_origin'] !== 0.0 || abs((float) end($points)['km_from_origin'] - (float) $data['distance_km']) > 0.01, 422, 'Point distances must start at 0 km and end at route distance.');
        for ($i = 1; $i < count($points); $i++) abort_if($points[$i]['km_from_origin'] <= $points[$i - 1]['km_from_origin'], 422, 'Passing point distances must increase.');
        $data['points'] = $points;
        return $data;
    }

    private function persistRoute(array $data, int $adminId, ?int $routeId = null): void
    {
        DB::transaction(function () use ($data, $adminId, $routeId) {
            $routeData = [
                'route_code' => strtoupper($data['route_code']), 'route_name' => $data['route_name'],
                'origin_name' => $data['origin_name'], 'destination_name' => $data['destination_name'],
                'distance_km' => $data['distance_km'], 'status' => $data['status'],
                'is_validated' => $data['status'] === 'active',
                'validation_note' => $data['status'] === 'active' ? 'Validated by administrator.' : null,
                'updated_by' => $adminId, 'updated_at' => now(),
            ];
            if ($routeId) {
                DB::table('routes')->where('id', $routeId)->update($routeData);
                DB::table('route_passing_points')->where('route_id', $routeId)->delete();
            } else {
                $routeData['created_by'] = $adminId;
                $routeData['created_at'] = now();
                $routeId = DB::table('routes')->insertGetId($routeData);
            }
            foreach ($data['points'] as $index => $point) DB::table('route_passing_points')->insert($point + ['route_id' => $routeId, 'point_order' => $index + 1, 'created_at' => now()]);
        });
    }
}
