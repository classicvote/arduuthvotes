<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function create()
    {
        return Inertia::render('admin/auth/Login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $admin = Admin::whereRaw('lower(username) = ?', [Str::lower(trim($credentials['username']))])->first();

        if (! $admin || $admin->status !== 'active' || ! Hash::check($credentials['password'], $admin->password)) {
            throw ValidationException::withMessages([
                'username' => 'The administrator credentials are invalid.',
            ]);
        }

        Auth::guard('admin')->login($admin, $request->boolean('remember'));
        $admin->forceFill(['last_login_at' => now()])->save();
        $request->session()->regenerate();

        if ($admin->must_change_password) {
            return redirect()->route('admin.password.edit');
        }

        if (! $admin->two_factor_confirmed_at) {
            return redirect()->route('admin.mfa.enroll');
        }

        return redirect()->route('admin.mfa.challenge');
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    public function passwordEdit()
    {
        return Inertia::render('admin/auth/PasswordChange');
    }

    public function passwordUpdate(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $admin = Auth::guard('admin')->user();
        if (! $admin || ! Hash::check($validated['current_password'], $admin->password)) {
            throw ValidationException::withMessages(['current_password' => 'The temporary password is incorrect.']);
        }

        $admin->forceFill([
            'password' => $validated['password'],
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        return redirect()->route('admin.mfa.enroll');
    }

    public function mfaEnroll()
    {
        $admin = Auth::guard('admin')->user();
        $secret = $admin->two_factor_secret ?: Str::upper(Str::random(32));
        if (! $admin->two_factor_secret) {
            $admin->forceFill(['two_factor_secret' => $secret])->save();
        }

        $code = (string) random_int(100000, 999999);
        session()->put('admin_mfa_enrollment_code', Hash::make($code));
        session()->put('admin_mfa_enrollment_expires_at', now()->addMinutes(10)->timestamp);

        return Inertia::render('admin/auth/MfaEnroll', [
            'secret' => $secret,
            'developmentCode' => app()->isLocal() ? $code : null,
        ]);
    }

    public function mfaConfirm(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'size:6']]);
        $admin = Auth::guard('admin')->user();

        $expected = session('admin_mfa_enrollment_code');
        $expiresAt = (int) session('admin_mfa_enrollment_expires_at', 0);
        if (! $expected || now()->timestamp > $expiresAt || ! Hash::check($request->input('code'), $expected)) {
            throw ValidationException::withMessages(['code' => 'The verification code is invalid or expired.']);
        }

        $recoveryCodes = collect(range(1, 10))->map(fn () => Str::upper(Str::random(10)))->implode(',');
        $admin->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $recoveryCodes,
        ])->save();
        $request->session()->forget(['admin_mfa_enrollment_code', 'admin_mfa_enrollment_expires_at']);
        $request->session()->put('admin_mfa_verified', true);

        return redirect()->route('admin.overview');
    }

    public function mfaChallenge()
    {
        $expiresAt = (int) session('admin_mfa_expires_at', 0);
        if (! session()->has('admin_mfa_code') || now()->timestamp > $expiresAt) {
            $code = (string) random_int(100000, 999999);
            session()->put('admin_mfa_code', Hash::make($code));
            session()->put('admin_mfa_expires_at', now()->addMinutes(10)->timestamp);
            session()->put('admin_mfa_local_code', app()->isLocal() ? $code : null);
        }

        $code = session()->get('admin_mfa_local_code');

        return Inertia::render('admin/auth/MfaChallenge', [
            'developmentCode' => app()->isLocal() ? $code : null,
        ]);
    }

    public function mfaVerify(Request $request)
    {
        $request->validate(['code' => ['required', 'string']]);
        $stored = $request->session()->get('admin_mfa_code');
        $expiresAt = (int) $request->session()->get('admin_mfa_expires_at', 0);

        if (! $stored || now()->timestamp > $expiresAt || ! Hash::check($request->input('code'), $stored)) {
            throw ValidationException::withMessages(['code' => 'The verification code is invalid or expired.']);
        }

        $request->session()->forget(['admin_mfa_code', 'admin_mfa_expires_at']);
        $request->session()->put('admin_mfa_verified', true);

        return redirect()->route('admin.overview');
    }
}
