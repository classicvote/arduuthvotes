<?php

namespace App\Http\Controllers;

use App\Mail\PasswordChangedMail;
use App\Models\Election;
use App\Models\User;
use App\Notifications\LoginVerificationCodeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get('login_email');
        $user = is_string($email)
            ? User::query()->where('email', $email)->where('role', 'voter')->first()
            : null;

        if (
            $user === null
            || $user->email_verified_at === null
            || $user->password_changed_at === null
            || $user->must_change_password
        ) {
            $request->session()->forget('login_email');

            return redirect('/')->withErrors([
                'email' => 'Complete account setup using the password link sent to your email before signing in.',
            ]);
        }

        return Inertia::render('auth/Login', ['email' => $user->email]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = Str::lower(trim($credentials['email']));
        $loginEmail = $request->session()->get('login_email');
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('role', 'voter')
            ->first();

        if (
            $user === null
            || ! is_string($loginEmail)
            || Str::lower($loginEmail) !== $email
            || $user->email_verified_at === null
            || $user->password_changed_at === null
            || $user->must_change_password
        ) {
            throw ValidationException::withMessages([
                'email' => 'Complete account setup using the password link sent to your email before signing in.',
            ]);
        }

        if (! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'The credentials do not match an approved member account.']);
        }

        $isLocal = config('app.env') === 'local';

        if (config('mail.default') === 'log' && ! $isLocal) {
            throw ValidationException::withMessages([
                'email' => 'Email verification is not configured. Please contact the election administrator.',
            ]);
        }

        $request->session()->regenerate();
        $code = (string) random_int(100000, 999999);
        $request->session()->put('login_code_hash', Hash::make($code));
        $request->session()->put('login_code_user_id', $user->getKey());
        $request->session()->put('login_code_email', Str::lower($user->email));
        $request->session()->put('login_code_expires_at', now()->addMinutes(5)->timestamp);
        $request->session()->forget('login_code_failed_attempts');

        $user->notify(new LoginVerificationCodeNotification($code));

        if ($isLocal) {
            $request->session()->put('login_code_development', $code);
        }

        return redirect()->route('login.code');
    }

    public function showLoginCode(Request $request)
    {
        $user = $this->pendingLoginUser($request);
        if (! $user) {
            $this->clearLoginChallenge($request);

            return redirect('/')->withErrors(['email' => 'Sign in again to request a new verification code.']);
        }

        $emailParts = explode('@', $user->email, 2);
        $localPart = $emailParts[0] ?? '';
        $maskedEmail = substr($localPart, 0, 1).str_repeat('*', max(3, strlen($localPart) - 1)).'@'.($emailParts[1] ?? '');

        return Inertia::render('auth/LoginVerification', [
            'emailAddress' => $maskedEmail,
            'developmentCode' => config('app.env') === 'local'
                ? $request->session()->get('login_code_development')
                : null,
        ]);
    }

    public function verifyLoginCode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $user = $this->pendingLoginUser($request);
        $storedHash = $request->session()->get('login_code_hash');
        if (! $user || ! is_string($storedHash) || ! Hash::check($validated['code'], $storedHash)) {
            $failedAttempts = (int) $request->session()->get('login_code_failed_attempts', 0) + 1;
            if ($failedAttempts >= (int) config('election.sign_in_limits.code_attempts')) {
                $this->clearLoginChallenge($request);

                throw ValidationException::withMessages([
                    'code' => 'Too many incorrect codes. Sign in again to receive a new verification code.',
                ]);
            }

            $request->session()->put('login_code_failed_attempts', $failedAttempts);

            throw ValidationException::withMessages([
                'code' => 'The verification code is invalid or has expired. Sign in again to request another code.',
            ]);
        }

        $this->clearLoginChallenge($request);
        Auth::login($user, false);
        $request->session()->regenerate();
        $request->session()->forget(['election_rules_acknowledged', 'url.intended']);

        $election = Election::query()->where('year', 2026)->first();
        if ($election && $election->closes_at !== null && ! $election->closes_at->isFuture()) {
            Inertia::clearHistory();

            return redirect()->route('results.index');
        }

        if ($election && $user->hasSubmittedBallotFor($election)) {
            Inertia::clearHistory();

            return redirect()->route('results.status');
        }

        return redirect($user->must_change_password ? '/setup-password' : '/election-rules');
    }

    private function pendingLoginUser(Request $request): ?User
    {
        $userId = $request->session()->get('login_code_user_id');
        $expiresAt = (int) $request->session()->get('login_code_expires_at', 0);
        if (! is_numeric($userId) || now()->timestamp >= $expiresAt) {
            return null;
        }

        return User::query()
            ->whereKey($userId)
            ->whereRaw('LOWER(email) = ?', [(string) $request->session()->get('login_code_email')])
            ->where('role', 'voter')
            ->whereNotNull('email_verified_at')
            ->whereNotNull('password_changed_at')
            ->where('must_change_password', false)
            ->first();
    }

    private function clearLoginChallenge(Request $request): void
    {
        $request->session()->forget([
            'login_code_hash',
            'login_code_user_id',
            'login_code_email',
            'login_code_expires_at',
            'login_code_development',
            'login_code_failed_attempts',
            'login_email',
        ]);
    }

    public function setupPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current' => ['required', 'string'],
            'new' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        if (! $user || ! $user->must_change_password) {
            return redirect('/ballot');
        }
        if ($user->email_verified_at === null) {
            return redirect('/')->withErrors([
                'email' => 'Complete account setup using the password link sent to your email before changing your password.',
            ]);
        }
        if (! Hash::check($request->input('current'), $user->password)) {
            throw ValidationException::withMessages(['current' => 'The temporary password is incorrect.']);
        }

        $user->forceFill([
            'password' => Hash::make($request->input('new')),
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'password_changed_at' => now(),
        ])->save();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        Mail::to($user->email)->queue(new PasswordChangedMail($user));

        return redirect('/password-updated');
    }

    public function logout(Request $request): RedirectResponse
    {
        $userId = $request->user()->getAuthIdentifier();

        Auth::logout();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table'))
                ->where('user_id', $userId)
                ->delete();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect('/');
    }
}
