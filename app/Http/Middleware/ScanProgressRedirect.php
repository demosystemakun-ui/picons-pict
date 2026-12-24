<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ScanProgressRedirect
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($request->hasHeader('X-Scan-Progress') && $response instanceof RedirectResponse) {
            return response()->json(['redirect' => $response->getTargetUrl()]);
        }

        return $response;
    }
}