<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Prevents sensitive pages from being reused after authentication changes. */
class PreventBackHistoryCache
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($request->user()
            || $request->routeIs('login', 'register', 'logout')) {
            $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }
}
