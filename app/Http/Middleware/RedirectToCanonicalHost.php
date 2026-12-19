<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends www.<canonical host> to https://<canonical host> (same path and query string, 301), so a visitor can't end
 * up with two separate sessions on the two hosts. Only GET/HEAD are redirected: a POST (the Razorpay webhook, a form
 * opened on the www host) would lose its body in a redirect, so it is served where it arrived. Any other host
 * (localhost, a staging host) is left alone, and the target never matches the condition, so it can't loop.
 * Disabled while config('app.canonical_host') is empty.
 */
class RedirectToCanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $canonical = config('app.canonical_host');

        if (is_string($canonical) && $canonical !== ''
            && in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && strtolower($request->getHost()) === 'www.'.strtolower($canonical)) {
            return redirect()->to('https://'.strtolower($canonical).$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
