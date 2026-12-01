<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

final class AuthController extends Controller
{
    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['passenger', 'driver', 'admin'])],
            'identity' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $identity = trim($data['identity']);
        if (!filter_var($identity, FILTER_VALIDATE_EMAIL)) $identity = self::normalizeMobile($identity);
        $user = User::query()->where(function ($query) use ($identity) {
            $query->where('email', strtolower($identity))->orWhere('mobile', $identity);
        })->first();
        if (!$user || !Hash::check($data['password'], $user->password) || $user->role !== $data['role']) {
            return back()->withErrors(['identity' => 'Those sign-in details did not match this account type.'])->onlyInput('identity', 'role');
        }
        if (!$user->is_active) return back()->withErrors(['identity' => 'This account is inactive. Contact the WayFare administrator.'])->onlyInput('identity', 'role');
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        if ($user->must_change_password) return redirect()->route('password.change');
        return redirect()->intended(self::roleRoute($user->role));
    }

    public function register(Request $request): RedirectResponse
    {
        $role = $request->input('role');
        $data = $request->validate([
            'role' => ['required', Rule::in(['passenger', 'driver', 'admin'])],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:190', 'unique:users,email'],
            'mobile' => ['required', 'string', 'max:20'],
            'barangay' => ['required', Rule::in(require base_path('database/panabo_barangays.php'))],
            'address' => ['nullable', 'string', 'max:190'],
            'password' => ['required', 'string', 'min:8'],
            'terms' => ['accepted'],
            'admin_authorization' => ['required_if:role,admin', 'nullable', 'string'],
            'body_number' => ['required_if:role,driver', 'nullable', 'string', 'max:20', 'unique:driver_profiles,body_number'],
            'mtop_number' => ['required_if:role,driver', 'nullable', 'string', 'max:50', 'unique:driver_profiles,mtop_number'],
            'toda_affiliation' => ['required_if:role,driver', 'nullable', 'string', 'max:120'],
            'plate_number' => ['required_if:role,driver', 'nullable', 'string', 'max:20', 'unique:driver_profiles,plate_number'],
            'license_number' => ['required_if:role,driver', 'nullable', 'string', 'max:50', 'unique:driver_profiles,license_number'],
        ]);
        $data['mobile'] = self::normalizeMobile($data['mobile']);
        validator(['mobile' => $data['mobile']], ['mobile' => ['regex:/^\+639\d{9}$/', 'unique:users,mobile']])->validate();
        if ($data['role'] === 'admin') {
            $authorized = DB::table('users')->where('role', 'admin')->where('is_active', 1)->pluck('password')
                ->contains(fn(string $hash) => Hash::check($data['admin_authorization'], $hash));
            if (!$authorized) return back()->withErrors(['admin_authorization' => 'Enter the current password of an active Admin.'])->withInput($request->except('password', 'admin_authorization'));
        }

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'] ?? null,
                'mobile' => $data['mobile'], 'barangay' => $data['barangay'],
                'address' => $data['address'] ?? null, 'role' => $data['role'],
                'password' => Hash::make($data['password']), 'is_active' => true,
                'must_change_password' => false,
            ]);
            if ($data['role'] === 'driver') {
                DB::table('driver_profiles')->insert([
                    'user_id' => $user->id, 'body_number' => trim($data['body_number']),
                    'mtop_number' => trim($data['mtop_number']), 'toda_affiliation' => trim($data['toda_affiliation']),
                    'plate_number' => strtoupper(trim($data['plate_number'])), 'license_number' => strtoupper(trim($data['license_number'])),
                    'verification_status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif ($data['role'] === 'passenger') DB::table('passengers')->insert(['user_id' => $user->id, 'created_at' => now()]);
            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route($user->role . '.dashboard');
    }

    public function changePasswordForm(Request $request)
    {
        abort_unless($request->user()->must_change_password, 404);
        return view('auth.change-password');
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->must_change_password, 404);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $user->password = Hash::make($data['password']);
        $user->must_change_password = false;
        $user->save();
        $request->session()->regenerate();
        return redirect()->route($user->role . '.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    private static function normalizeMobile(string $mobile): string
    {
        $mobile = preg_replace('/[\s()-]/', '', $mobile) ?? '';
        return str_starts_with($mobile, '09') ? '+63' . substr($mobile, 1) : $mobile;
    }

    private static function roleRoute(string $role): string
    {
        return route($role . '.dashboard');
    }
}
