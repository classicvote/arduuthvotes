<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Election;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsAuditController extends Controller
{
    /**
     * The refresh interval is a display preference, so it may change while the poll is open.
     */
    public function updateRefreshInterval(Request $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin && $admin->isSuperAdmin(), 403);

        $validated = $request->validate([
            'refresh_interval_seconds' => ['required', 'integer', Rule::in(config('election.refresh_interval_options'))],
        ]);

        DB::transaction(function () use ($validated): void {
            $election = Election::query()->where('year', 2026)->lockForUpdate()->first();

            if (! $election) {
                throw ValidationException::withMessages([
                    'refresh_interval_seconds' => 'Save the election settings before changing the refresh interval.',
                ]);
            }

            $election->forceFill([
                'participation_refresh_seconds' => (int) $validated['refresh_interval_seconds'],
            ])->save();
        });

        return back()->with('settings_audit_saved', 'Refresh interval updated.');
    }
}
