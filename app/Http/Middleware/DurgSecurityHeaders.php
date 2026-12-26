<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Response headers set by the application, the counterpart of DURG-FW's
 * GUI_SECURITY_HEADERS=1, GUI_CSP and GUI_HSTS. nginx adds X-Frame-Options,
 * X-Content-Type-Options and Referrer-Policy to every response (static files too).
 * The Content-Security-Policy is DURG-FW's, plus the live-update socket on this
 * host and, if configured, the internal map tile server.
 */
class DurgSecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $h = $response->headers;

        $host = $request->getHttpHost();
        $connect = "'self'";
        if (preg_match('/\A[A-Za-z0-9.\-]+(:\d{1,5})?\z|\A\[[0-9A-Fa-f:.]+\](:\d{1,5})?\z/', $host)) {
            $connect .= " wss://{$host} ws://{$host}";
        }
        $img = "'self' data: blob:";
        if (!$h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval'",   // upstream pages use inline Alpine.js code
                "style-src 'self' 'unsafe-inline'",
                "img-src {$img}",
                "font-src 'self' data:",
                "connect-src {$connect}",
                "worker-src 'self' blob:",
                "frame-src 'self'",
                "frame-ancestors 'self'",
                "form-action 'self'",
                "base-uri 'self'",
                "object-src 'none'",
            ]));
        }
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), serial=(), bluetooth=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        $h->set('Cross-Origin-Resource-Policy', 'same-origin');
        $h->set('X-Permitted-Cross-Domain-Policies', 'none');
        $h->remove('X-Powered-By');
        if (config('durg-security.headers.hsts') && $request->isSecure()) {
            // DURG_HSTS=1 only with a certificate the browsers trust (as GUI_HSTS on DURG-FW)
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }
        // signed-in pages hold fleet data: never kept by browser or proxy caches
        if ($request->user() && !$h->has('Content-Disposition')) {
            $h->set('Cache-Control', 'no-store, private');
        }
        return $response;
    }
}
