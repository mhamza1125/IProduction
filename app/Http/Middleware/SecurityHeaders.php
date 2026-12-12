<?php

namespace App\Http\Middleware;

use App\Support\Security\SecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers on every web response:
 *   - Content-Security-Policy (P16): scripts only from this server and with
 *     this response's nonce (Vite, Livewire and the theme script carry it);
 *     'unsafe-eval' stays because Alpine's standard build evaluates its
 *     attribute expressions. Styles allow inline (style attributes). No
 *     framing, plugins, foreign forms or <base> rewrites. Violations are
 *     reported to /csp-report. Settings › Security: enforce, report-only, off.
 *   - no MIME sniffing, no framing by other sites (clickjacking),
 *   - referrers only to the same origin in full,
 *   - camera, microphone, location and payment APIs switched off,
 *   - HSTS when served over HTTPS in production.
 */
class SecurityHeaders
{
    public function __construct(private readonly SecurityPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $mode = $this->policy->cspMode();
        if ($mode !== 'off') {
            Vite::useCspNonce();
        }

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($mode !== 'off' && ($nonce = Vite::cspNonce()) !== null) {
            $headers->set($mode === 'report' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', self::policy($nonce));
        }

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    public static function policy(string $nonce): string
    {
        // The Vite development server (npm run dev) serves scripts from another port.
        $dev = '';
        if (Vite::isRunningHot()) {
            $hot = rtrim((string) @file_get_contents(public_path('hot')));
            $ws = preg_replace('#^http#', 'ws', $hot);
            $dev = ' '.$hot.' '.$ws;
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'".$dev,
            "style-src 'self' 'unsafe-inline'".$dev,
            "img-src 'self' data: blob:",
            "font-src 'self' data:".$dev,
            "connect-src 'self'".$dev,
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            'report-uri '.route('csp-report', absolute: false),
        ]);
    }
}
