<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Election;
use App\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PositionsController extends Controller
{
    /**
     * Include a position on the ballot or exclude it before voting begins. A
     * position with no approved candidate must be excluded (or given an
     * approved candidate) before the poll can be scheduled.
     */
    public function updateInclusion(Request $request, Position $position): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin && in_array($admin->role, ['super_admin', 'election_admin'], true), 403);

        $validated = $request->validate(['included' => ['required', 'boolean']]);

        DB::transaction(function () use ($position, $validated): void {
            $election = Election::query()->where('year', 2026)->lockForUpdate()->firstOrFail();
            abort_unless($position->election_id === $election->getKey(), 404);

            if ($election->ballotConfigurationIsLocked()) {
                throw ValidationException::withMessages([
                    'included' => 'Ballot positions cannot change after voting starts or once a ballot has been submitted.',
                ]);
            }

            $position->forceFill(['included' => (bool) $validated['included']])->save();
        });

        return back()->with(
            'position_inclusion_updated',
            $validated['included'] ? "{$position->name} is included on the ballot." : "{$position->name} is excluded from the ballot.",
        );
    }
}
