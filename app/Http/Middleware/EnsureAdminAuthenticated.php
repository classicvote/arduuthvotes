<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAuthenticated
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('admin')->check()) {
            return redirect()->route('admin.login');
        }

        $admin = Auth::guard('admin')->user();
        if (! $admin || $admin->status !== 'active') {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')->withErrors([
                'email' => 'This administrator account is inactive.',
            ]);
        }

        if ($admin->must_change_password) {
            if (! $request->routeIs('admin.password.*')) {
                return redirect()->route('admin.password.edit');
            }
        } elseif (! $admin->two_factor_confirmed_at) {
            if (! $request->routeIs('admin.mfa.*')) {
                return redirect()->route('admin.mfa.enroll');
            }
        } elseif (! $request->session()->get('admin_mfa_verified')) {
            if (! $request->routeIs('admin.mfa.challenge') && ! $request->routeIs('admin.mfa.verify')) {
                return redirect()->route('admin.mfa.challenge');
            }
        }

        return $next($request);
    }
}
