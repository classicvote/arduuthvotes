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
            return $this->wantsJsonResponse($request)
                ? response()->json(['message' => 'Your administrator session has expired.'], 401)
                : redirect()->route('admin.login');
        }

        $admin = Auth::guard('admin')->user();
        if (! $admin || $admin->status !== 'active') {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($this->wantsJsonResponse($request)) {
                return response()->json(['message' => 'This administrator account is inactive.'], 401);
            }

            return redirect()->route('admin.login')->withErrors([
                'email' => 'This administrator account is inactive.',
            ]);
        }

        $setupIncomplete = $admin->must_change_password
            || ! $admin->two_factor_confirmed_at
            || ! $request->session()->get('admin_mfa_verified');
        if ($setupIncomplete && $this->wantsJsonResponse($request)) {
            return response()->json(['message' => 'Complete administrator sign-in verification to continue.'], 401);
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

    /**
     * Background data requests receive status codes instead of HTML redirects.
     */
    private function wantsJsonResponse(Request $request): bool
    {
        return $request->wantsJson() && ! $request->header('X-Inertia');
    }
}
