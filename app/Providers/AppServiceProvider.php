<?php

namespace App\Providers;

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
