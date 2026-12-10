<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Notifications\AdminVerificationCodeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('admin/auth/Login');
    }

    public function login(Request $request): RedirectResponse|Response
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
        $request->session()->forget([
            'admin_mfa_verified', 'admin_mfa_code', 'admin_mfa_expires_at',
            'admin_mfa_local_code', 'admin_mfa_delivery_target',
            'admin_mfa_enrollment_code', 'admin_mfa_enrollment_expires_at',
            'admin_mfa_enrollment_local_code', 'admin_mfa_enrollment_delivery_target',
        ]);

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

        $deliveryError = $this->ensureEmailChallenge($admin, 'admin_mfa_enrollment', 'setup');

        return Inertia::render('admin/auth/MfaEnroll', [
            'secret' => $secret,
            'developmentCode' => app()->isLocal() ? session('admin_mfa_enrollment_local_code') : null,
            'deliveryError' => $deliveryError,
        ]);
    }

    public function mfaConfirm(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'size:6']]);
        $admin = Auth::guard('admin')->user();

        $expected = session('admin_mfa_enrollment_code');
        $expiresAt = (int) session('admin_mfa_enrollment_expires_at', 0);
        if (! $expected || session('admin_mfa_enrollment_delivery_target') !== $this->deliveryTarget($admin) || now()->timestamp > $expiresAt || ! Hash::check($request->input('code'), $expected)) {
            throw ValidationException::withMessages(['code' => 'The verification code is invalid or expired.']);
        }

        $recoveryCodes = collect(range(1, 10))->map(fn () => Str::upper(Str::random(10)))->implode(',');
        $admin->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $recoveryCodes,
        ])->save();
        $request->session()->forget(['admin_mfa_enrollment_code', 'admin_mfa_enrollment_expires_at', 'admin_mfa_enrollment_local_code', 'admin_mfa_enrollment_delivery_target']);
        $request->session()->put('admin_mfa_verified', true);

        return redirect()->route('admin.overview');
    }

    public function mfaChallenge()
    {
        $admin = Auth::guard('admin')->user();
        $deliveryError = $this->ensureEmailChallenge($admin, 'admin_mfa', 'sign-in');

        return Inertia::render('admin/auth/MfaChallenge', [
            'developmentCode' => app()->isLocal() ? session('admin_mfa_local_code') : null,
            'deliveryError' => $deliveryError,
        ]);
    }

    private function deliveryTarget(Admin $admin): string
    {
        return hash('sha256', $admin->getKey().'|'.Str::lower($admin->email));
    }

    private function ensureEmailChallenge(Admin $admin, string $prefix, string $purpose): ?string
    {
        $target = $this->deliveryTarget($admin);
        if (session()->has($prefix.'_code')
            && session($prefix.'_delivery_target') === $target
            && now()->timestamp < (int) session($prefix.'_expires_at', 0)) {
            return null;
        }

        session()->forget([$prefix.'_code', $prefix.'_expires_at', $prefix.'_local_code', $prefix.'_delivery_target']);

        // Never generate a production challenge that is silently sent to a log or array mailer.
        if (! app()->isLocal() && ! app()->runningUnitTests()
            && config('mail.default') !== 'smtp') {
            return 'Administrator email verification is unavailable. Contact the election administrator.';
        }

        $code = (string) random_int(100000, 999999);
        try {
            $admin->notify(new AdminVerificationCodeNotification($code, $purpose));
        } catch (\Throwable $exception) {
            // Do not log the verification code, mail credentials, or message contents.
            \Illuminate\Support\Facades\Log::warning('Administrator verification email failed', [
                'exception_class' => get_class($exception),
            ]);

            return 'The verification email could not be sent. Check the mail configuration and try again.';
        }

        session()->put($prefix.'_code', Hash::make($code));
        session()->put($prefix.'_expires_at', now()->addMinutes(10)->timestamp);
        session()->put($prefix.'_delivery_target', $target);
        if (app()->isLocal()) {
            session()->put($prefix.'_local_code', $code);
        }

        return null;
    }

    public function mfaVerify(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']]);
        $stored = $request->session()->get('admin_mfa_code');
        $expiresAt = (int) $request->session()->get('admin_mfa_expires_at', 0);

        if (! $stored || session('admin_mfa_delivery_target') !== $this->deliveryTarget(Auth::guard('admin')->user()) || now()->timestamp > $expiresAt || ! Hash::check($request->input('code'), $stored)) {
            throw ValidationException::withMessages(['code' => 'The verification code is invalid or expired.']);
        }

        $request->session()->forget(['admin_mfa_code', 'admin_mfa_expires_at', 'admin_mfa_local_code', 'admin_mfa_delivery_target']);
        $request->session()->put('admin_mfa_verified', true);

        return redirect()->route('admin.overview');
    }
}
