<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\AuditEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RecordAdminAuditEvent
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    /**
     * Read-only routes that are still recorded because they export results.
     */
    private const AUDITED_DOWNLOADS = ['admin.results.report.pdf', 'admin.results.report.excel'];

    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('admin')->user();
        $response = $next($request);
        $admin ??= Auth::guard('admin')->user();

        if (! $admin instanceof Admin
            || $admin->isSuperAdmin()
            || (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
                && ! in_array($request->route()?->getName(), self::AUDITED_DOWNLOADS, true))) {
            return $response;
        }

        $routeName = $request->route()?->getName() ?? 'admin.request';
        $details = strtoupper($request->method()).' '.$routeName;
        $record = Str::headline(explode('.', Str::after($routeName, 'admin.'))[0] ?? 'Admin portal');
        $action = match ($routeName) {
            'admin.login.submit' => 'Signed in',
            'admin.logout' => 'Signed out',
            'admin.password.update' => 'Password changed',
            'admin.mfa.confirm' => 'Two-step sign-in enabled',
            'admin.mfa.verify' => 'Two-step sign-in verified',
            'admin.members.import.confirm' => 'Member import completed',
            'admin.members.eligibility' => 'Voter eligibility updated',
            'admin.members.update' => 'Member details updated',
            'admin.members.destroy' => 'Member deleted',
            'admin.positions.inclusion' => 'Position ballot inclusion updated',
            'admin.results.report.pdf' => 'Results PDF report downloaded',
            'admin.results.report.excel' => 'Results Excel report downloaded',
            'admin.candidates.store' => 'Candidate added',
            'admin.candidates.update' => 'Candidate updated',
            'admin.candidates.approve' => 'Candidate approved',
            default => Str::headline(str_replace('.', ' ', Str::after($routeName, 'admin.'))),
        };

        AuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'admin_id' => $admin->getKey(),
            'action' => $action,
            'context' => [
                'record' => $record,
                'outcome' => $response->getStatusCode() < 400 ? 'Success' : 'Failed',
                'details' => $details,
            ],
            'created_at' => now(),
        ]);

        return $response;
    }
}
