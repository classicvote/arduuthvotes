<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminAccessController extends Controller
{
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
}
