<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stamps every session that has served a page. Runs after CSRF validation, so when a CSRF check fails, a session
 * without this marker was created by that very request: the visitor's previous session had expired or was cleared.
 * SessionExpiryResponder uses that to tell "your session expired" apart from "this page was out of date".
 */
class MarkSessionEstablished
{
    public const KEY = '_session_established_at';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && ! $request->session()->has(self::KEY)) {
            $request->session()->put(self::KEY, now()->getTimestamp());
        }

        return $next($request);
    }
}
