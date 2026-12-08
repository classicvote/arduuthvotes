<?php

namespace App\Providers;

use App\Models\Admin;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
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
