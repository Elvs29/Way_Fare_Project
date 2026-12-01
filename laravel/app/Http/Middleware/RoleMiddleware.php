<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        if (!$user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('login')->withErrors(['identity' => 'This account is inactive. Contact the WayFare administrator.']);
        }
        if ($user->must_change_password && !$request->routeIs('password.change', 'password.update')) {
            return redirect()->route('password.change');
        }
        abort_unless($user->role === $role, 403, 'You are not authorized to access this role portal.');
        return $next($request);
    }
}
