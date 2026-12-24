<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ScanProgressRedirect
{
    /**
     * Untuk request dari overlay progres, ubah redirect jadi JSON.
     * Flash message (success/error/validasi) tetap tersimpan di session
     * dan tampil saat browser membuka URL tujuan.
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($request->hasHeader('X-Scan-Progress') && $response instanceof RedirectResponse) {
            return response()->json(['redirect' => $response->getTargetUrl()]);
        }

        return $response;
    }
}