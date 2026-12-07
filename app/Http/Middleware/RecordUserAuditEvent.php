<?php

namespace App\Http\Middleware;

use App\Models\AuditEvent;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RecordUserAuditEvent
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if (! $user instanceof User) {
            $user = $this->identifyUser($request);
        }

        $response = $next($request);
        $user ??= Auth::guard('web')->user();
        $user ??= $this->identifyUser($request);

        if (
            ! $user instanceof User
            || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
        ) {
            return $response;
        }

        $routeName = $request->route()?->getName();
        $action = match ($routeName) {
            'account.start' => 'Account setup requested',
            'login.submit' => 'Sign-in verification requested',
            'login.code.verify' => 'Signed in',
            'logout' => 'Signed out',
            'password.email' => 'Password reset requested',
            'password.update', 'password.setup' => 'Password changed',
            'ballot.submit' => 'Ballot submitted',
            'election-rules.accept' => 'Election rules accepted',
            default => null,
        };

        if ($action === null) {
            return $response;
        }

        $record = match ($routeName) {
            'ballot.submit' => 'Ballot',
            'election-rules.accept' => 'Election rules',
            default => 'Voter account',
        };

        AuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'actor_id' => $user->getKey(),
            'action' => $action,
            'context' => [
                'record' => $record,
                'outcome' => $response->getStatusCode() < 400 ? 'Success' : 'Failed',
                'details' => strtoupper($request->method()).' '.$routeName,
            ],
            'created_at' => now(),
        ]);

        return $response;
    }

    private function identifyUser(Request $request): ?User
    {
        $pendingUserId = $request->session()->get('login_code_user_id');
        if (is_numeric($pendingUserId)) {
            $pendingUser = User::query()
                ->whereKey($pendingUserId)
                ->where('role', 'voter')
                ->first();

            if ($pendingUser !== null) {
                return $pendingUser;
            }
        }

        $email = $request->input('email');
        if (! is_string($email) || trim($email) === '') {
            return null;
        }

        return User::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim($email))])
            ->where('role', 'voter')
            ->first();
    }
}
