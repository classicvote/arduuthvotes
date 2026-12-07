<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\PasswordResetEvent;
use App\Models\User;
use App\Support\LocalTestPasswordLinkStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    public function createRequest(Request $request): Response
    {
        return Inertia::render('auth/ForgotPassword', [
            'linkRequested' => $request->session()->get('password_reset_status') === true,
        ]);
    }

    public function beginSignIn(Request $request, LocalTestPasswordLinkStore $testLinkStore): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc'],
        ]);

        $email = Str::lower(trim($validated['email']));
        $request->session()->forget('login_email');
        $user = $this->findUser($email);

        if (
            $user !== null
            && $user->email_verified_at !== null
            && $user->password_changed_at !== null
            && ! $user->must_change_password
        ) {
            $request->session()->put('login_email', $user->email);

            return redirect()->route('login');
        }

        $election = Election::query()->where('year', 2026)->first();
        if ($election?->closes_at !== null && ! $election->closes_at->isFuture()) {
            return redirect()->route('results.index')->withErrors([
                'email' => 'Password changes are unavailable after the election closes.',
            ]);
        }

        $status = $this->sendResetLink($user, $email, $request);

        if ($status === Password::RESET_LINK_SENT && $user !== null) {
            $deliveryNotice = $testLinkStore->isLocalTestAccount($user)
                ? 'Your local test password setup link was saved in test_user_temp_table. It expires in 5 minutes.'
                : "A password reset link has been sent to {$user->email}. Use the link to set your password and complete your account.";

            return redirect('/')->with(
                'welcome_notice',
                "Welcome, Dr. {$user->first_name}. {$deliveryNotice}",
            );
        }

        if ($status === Password::RESET_THROTTLED) {
            return redirect('/')->withErrors([
                'email' => 'A password setup link was recently requested. Check your email, or wait 60 seconds before requesting another.',
            ]);
        }

        return redirect('/')->with(
            'setup_notice',
            'If this email belongs to an approved voter, a password setup link will be sent.',
        );
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc'],
        ]);

        $email = Str::lower(trim($validated['email']));
        $user = $this->findUser($email);
        $this->sendResetLink($user, $email, $request);

        return to_route('password.request')->with('password_reset_status', true);
    }

    public function showResetForm(Request $request, string $token): Response
    {
        $email = $request->query('email', '');
        $email = is_string($email) ? Str::lower(trim($email)) : '';
        $user = $email !== '' ? $this->findUser($email) : null;
        $validToken = $user !== null && Password::broker()->tokenExists($user, $token);

        if ($email !== '') {
            $this->recordEvent($user, $email, $validToken ? 'reset_form_opened' : 'invalid_link_opened', $request);
        }

        return Inertia::render('auth/PasswordReset', [
            'email' => $email,
            'token' => $token,
            'validToken' => $validToken,
        ]);
    }

    public function update(Request $request, LocalTestPasswordLinkStore $testLinkStore): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = Str::lower(trim($validated['email']));
        $user = $this->findUser($email);
        $credentials = [
            'email' => $user?->email ?? $email,
            'token' => $validated['token'],
            'password' => $validated['password'],
            'password_confirmation' => $request->input('password_confirmation'),
        ];

        $status = DB::transaction(function () use ($credentials, $email, $request, $testLinkStore): string {
            return Password::reset($credentials, function (User $resetUser, string $password) use ($email, $request, $credentials, $testLinkStore): void {
                $resetUser->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                    'must_change_password' => false,
                    'temporary_password_expires_at' => null,
                    'password_changed_at' => now(),
                    'email_verified_at' => now(),
                ])->save();

                $this->recordEvent($resetUser, $email, 'reset_completed', $request);
                $testLinkStore->markUsed($resetUser, $credentials['token']);
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            $event = $status === Password::RESET_THROTTLED ? 'reset_throttled' : 'reset_rejected';
            $this->recordEvent($user, $email, $event, $request);

            throw ValidationException::withMessages([
                'email' => 'This reset link is invalid, expired, or has already been used. Request a new link to continue.',
            ]);
        }

        if (config('session.driver') === 'database' && $user !== null) {
            DB::connection(config('session.connection'))
                ->table(config('session.table'))
                ->where('user_id', $user->getKey())
                ->delete();
        }

        if ($user !== null && $request->user()?->is($user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($user === null) {
            throw new \LogicException('A password reset succeeded without a matching voter account.');
        }

        $request->session()->regenerate();
        $request->session()->put('login_email', $user->email);
        Inertia::clearHistory();

        return redirect('/password-updated');
    }

    private function findUser(string $email): ?User
    {
        return User::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower($email)])
            ->where('role', 'voter')
            ->first();
    }

    private function sendResetLink(?User $user, string $email, Request $request): ?string
    {
        if ($user === null) {
            $this->recordEvent(null, $email, 'unknown_account', $request);

            return null;
        }

        $status = Password::sendResetLink(['email' => $user->email]);
        $event = match ($status) {
            Password::RESET_LINK_SENT => 'link_sent',
            Password::RESET_THROTTLED => 'request_throttled',
            default => 'unknown_account',
        };
        $this->recordEvent($user, $email, $event, $request);

        return $status;
    }

    private function recordEvent(?User $user, string $email, string $event, Request $request): void
    {
        PasswordResetEvent::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user?->getKey(),
            'email_hash' => hash('sha256', Str::lower(trim($email))),
            'event' => $event,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}
