<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminAccessController extends Controller
{
    private const MANAGEABLE_ROLES = ['election_admin', 'support_admin'];

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Auth::guard('admin')->user()?->isSuperAdmin(), 403);

        foreach (['username', 'email'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => Str::lower(trim($value))]);
            }
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'alpha_dash:ascii', 'max:64', Rule::unique('admins', 'username')],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('admins', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:128'],
        ]);

        $admin = new Admin;
        $admin->forceFill([
            'name' => trim($validated['first_name'].' '.$validated['last_name']),
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'election_admin',
            'status' => 'active',
            'must_change_password' => true,
        ])->save();

        return back()->with('admin_access_created', 'Admin account added. The new administrator must change this temporary password after signing in.');
    }

    public function update(Request $request, Admin $administrator): RedirectResponse
    {
        $this->authorizeManagementOf($administrator);

        foreach (['username', 'email'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => Str::lower(trim($value))]);
            }
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'username' => ['required', 'string', 'alpha_dash:ascii', 'max:64', Rule::unique('admins', 'username')->ignore($administrator->getKey())],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('admins', 'email')->ignore($administrator->getKey())],
            'role' => ['required', Rule::in(self::MANAGEABLE_ROLES)],
        ]);

        $administrator->forceFill([
            'name' => trim($validated['name']),
            'username' => $validated['username'],
            'email' => $validated['email'],
            'role' => $validated['role'],
        ])->save();

        return back()->with('admin_access_updated', 'Administrator details updated.');
    }

    /**
     * Deactivated administrators are signed out on their next request.
     */
    public function updateStatus(Request $request, Admin $administrator): RedirectResponse
    {
        $this->authorizeManagementOf($administrator);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $administrator->forceFill(['status' => $validated['status']])->save();

        return back()->with('admin_access_updated', $validated['status'] === 'active'
            ? 'Administrator access restored.'
            : 'Administrator access removed. They will be signed out immediately.');
    }

    /**
     * Past audit entries keep the administrator's name after the account is removed.
     */
    public function destroy(Admin $administrator): RedirectResponse
    {
        $this->authorizeManagementOf($administrator);

        DB::transaction(function () use ($administrator): void {
            AuditEvent::query()
                ->where('admin_id', $administrator->getKey())
                ->get()
                ->each(fn (AuditEvent $event) => $event->forceFill([
                    'context' => [
                        ...($event->context ?? []),
                        'actorName' => $administrator->name,
                        'actorType' => 'Admin',
                    ],
                ])->save());

            DB::table('admin_password_reset_tokens')->where('email', $administrator->email)->delete();
            $administrator->delete();
        });

        return back()->with('admin_access_updated', 'Administrator account deleted.');
    }

    private function authorizeManagementOf(Admin $administrator): void
    {
        $actingAdmin = Auth::guard('admin')->user();
        abort_unless($actingAdmin instanceof Admin && $actingAdmin->isSuperAdmin(), 403);
        abort_if($administrator->isSuperAdmin() || $administrator->is($actingAdmin), 403, 'Super admin accounts cannot be managed here.');
    }
}
