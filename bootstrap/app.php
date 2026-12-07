<?php

use App\Http\Middleware\EnsureAdminAuthenticated;
use App\Http\Middleware\EnsureElectionWindow;
use App\Http\Middleware\RecordAdminAuditEvent;
use App\Http\Middleware\RecordUserAuditEvent;
use App\Http\Middleware\RedirectToCanonicalHost;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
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
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
