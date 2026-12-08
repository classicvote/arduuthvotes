<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditEvent;
use App\Models\Election;
use App\Services\SuperAdminOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class SuperAdminOverviewController extends Controller
{
    /**
     * Aggregate turnout and provisional standings for the super admin dashboard.
     * Responses are private and never cached; they contain totals only.
     */
    public function liveStandings(SuperAdminOverviewService $overview): JsonResponse
    {
        $admin = Auth::guard('admin')->user();

        if (Gate::forUser($admin)->denies('view-live-standings')) {
            $this->recordDeniedAccess($admin);

            return response()->json(['message' => 'Only a super admin can view live standings.'], 403);
        }

        $election = Election::query()->where('year', 2026)->first();

        return response()->json($overview->snapshot($election));
    }

    /**
     * Regular administrator activity is audited; super admin activity is excluded by policy.
     */
    private function recordDeniedAccess(?Admin $admin): void
    {
        if (! $admin instanceof Admin || $admin->isSuperAdmin()) {
            return;
        }

        AuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'admin_id' => $admin->getKey(),
            'action' => 'Live standings access denied',
            'context' => [
                'record' => 'Live standings',
                'outcome' => 'Failed',
                'details' => 'GET admin.super-admin.live-standings',
            ],
            'created_at' => now(),
        ]);
    }
}
