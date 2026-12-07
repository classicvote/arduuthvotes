<?php

namespace App\Http\Middleware;

use App\Models\Election;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureElectionWindow
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $election = Election::query()->where('year', 2026)->first();

        if ($election === null || $election->opens_at === null || $election->closes_at === null) {
            return redirect('/')->withErrors([
                'email' => 'Voter access is unavailable because the election schedule has not been published.',
            ]);
        }

        if ($election->opens_at->isFuture()) {
            $openingTime = $election->opens_at
                ->timezone($election->timezone)
                ->format('l, F j, Y \a\t g:i A T');

            return redirect('/')->withErrors([
                'email' => "Voter access opens on {$openingTime}. You cannot sign in or change your password before then.",
            ]);
        }

        if ($election->closes_at->isFuture() && $election->lifecycle !== 'open') {
            return redirect('/')->withErrors([
                'email' => 'Voter access is unavailable because the poll has not been opened.',
            ]);
        }

        if (
            ! $election->closes_at->isFuture()
            && ($request->is('recover') || $request->is('reset-password') || $request->is('reset-password/*') || $request->is('password/setup'))
        ) {
            return redirect()->route('results.index')->withErrors([
                'email' => 'Password changes are unavailable after the election closes.',
            ]);
        }

        return $next($request);
    }
}
