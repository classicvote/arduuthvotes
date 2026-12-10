<?php

namespace App\Providers;

use App\Models\Admin;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        config(['inertia.history.encrypt' => true]);

        Gate::define('view-live-standings', fn (mixed $user): bool => $user instanceof Admin
            && $user->isActive()
            && $user->isSuperAdmin());

        /*
         * Voter sign-in is limited per member first. The per-network allowance is
         * generous because a whole hospital ward can share one public IP address.
         */
        RateLimiter::for('voter-sign-in', fn (Request $request): array => [
            Limit::perMinute((int) config('election.sign_in_limits.per_network_per_minute'))->by('voter-sign-in-ip:'.$request->ip()),
            Limit::perMinute((int) config('election.sign_in_limits.per_member_per_minute'))
                ->by('voter-sign-in-member:'.Str::lower(trim((string) $request->input('email')))),
        ]);

        RateLimiter::for('voter-login-code', fn (Request $request): array => [
            Limit::perMinute((int) config('election.sign_in_limits.per_network_per_minute'))->by('voter-login-code-ip:'.$request->ip()),
            Limit::perMinute((int) config('election.sign_in_limits.per_member_per_minute'))
                ->by('voter-login-code-member:'.($request->session()->get('login_code_user_id') ?? $request->session()->getId())),
        ]);

        RateLimiter::for('live-standings', fn (Request $request): Limit => Limit::perMinute(240)
            ->by('admin:'.(Auth::guard('admin')->id() ?? $request->ip())));

        Inertia::handleExceptionsUsing(function (ExceptionResponse $response): ?ExceptionResponse {
            if ($response->statusCode() !== 403) {
                return null;
            }

            $message = $response->exception->getMessage();

            return $response->render('errors/HttpError', [
                'error' => [
                    'status' => 403,
                    'message' => $message !== '' ? $message : 'You do not have permission to access this page.',
                ],
            ])->withSharedData();
        });
    }
}
