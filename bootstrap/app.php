<?php

use App\Http\Middleware\EnsureAdminAuthenticated;
use App\Http\Middleware\EnsureElectionWindow;
use App\Http\Middleware\RecordAdminAuditEvent;
use App\Http\Middleware\RecordUserAuditEvent;
use App\Http\Middleware\RedirectToCanonicalHost;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToGroup('web', RedirectToCanonicalHost::class);
        $middleware->appendToGroup('web', Inertia\Middleware::class);
        $middleware->alias([
            'admin.auth' => EnsureAdminAuthenticated::class,
            'admin.audit' => RecordAdminAuditEvent::class,
            'election.window' => EnsureElectionWindow::class,
            'user.audit' => RecordUserAuditEvent::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /*
         * Show sign-in rate limits as a form message ("please wait") rather than
         * a bare 429 error page. JSON clients still receive the 429 response.
         */
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if ($request->expectsJson() || $request->isMethod('GET')) {
                return null;
            }

            $seconds = max(1, (int) ($exception->getHeaders()['Retry-After'] ?? 60));
            $field = match (true) {
                $request->has('code') => 'code',
                $request->has('username') => 'username',
                default => 'email',
            };

            return back()
                ->withInput($request->except(['password', 'password_confirmation', 'code']))
                ->withErrors([$field => "Too many attempts. Please wait {$seconds} ".($seconds === 1 ? 'second' : 'seconds').' and try again.']);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
