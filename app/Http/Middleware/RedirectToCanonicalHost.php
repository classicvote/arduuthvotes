<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

class RedirectToCanonicalHost
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $canonicalUrl = parse_url((string) config('app.url'));
        if (! is_array($canonicalUrl) || ! isset($canonicalUrl['host'])) {
            throw new LogicException('APP_URL must contain a valid host.');
        }

        if (
            strcasecmp($request->getHost(), $canonicalUrl['host']) === 0
            || ($request->isMethod('POST') && $request->is('logout'))
        ) {
            return $next($request);
        }

        $scheme = $canonicalUrl['scheme'] ?? $request->getScheme();
        $port = isset($canonicalUrl['port']) ? ':'.$canonicalUrl['port'] : '';
        $destination = "{$scheme}://{$canonicalUrl['host']}{$port}{$request->getRequestUri()}";

        return redirect()->away($destination, 307);
    }
}
