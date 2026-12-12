<?php

namespace App\Http\Middleware;

use App\Support\Security\SecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session hardening (P16), before the session starts: the cookie is marked
 * Secure whenever the site is reached over HTTPS (installations on a plain-HTTP
 * office network keep working), and the idle timeout comes from
 * Settings › Security. The cookie is always HttpOnly and SameSite=Lax
 * (config/session.php).
 */
class HardenSession
{
    public function __construct(private readonly SecurityPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isSecure()) {
            config(['session.secure' => true]);
        }
        config(['session.lifetime' => $this->policy->int('security.idle_minutes', 5, 1440)]);

        return $next($request);
    }
}
