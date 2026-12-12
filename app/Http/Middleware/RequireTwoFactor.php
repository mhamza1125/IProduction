<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Security\SecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mandatory two-factor sign-in (P16, Settings › Security, off by default):
 * a user holding a listed permission (settings, users, roles, approvals…)
 * who has not confirmed two-factor sign-in can only reach the profile page to
 * set it up, and cannot switch it off.
 */
class RequireTwoFactor
{
    /** Paths a user who must set up two-factor sign-in can still use. */
    private const ALLOWED = ['profile', 'profile/*', 'user/*', 'logout', 'two-factor-challenge', 'csp-report', 'up'];

    public function __construct(private readonly SecurityPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $this->policy->requiresTwoFactor($user)) {
            return $next($request);
        }

        if ($user->two_factor_confirmed_at !== null) {
            // Required: it cannot be switched off.
            if ($request->isMethod('DELETE') && $request->is('user/two-factor-authentication')) {
                return back()->withErrors(['two_factor' => __('Two-factor sign-in is required for your role and cannot be switched off.')]);
            }

            return $next($request);
        }

        // The profile page's own Livewire parts keep working.
        $fromProfile = str_ends_with((string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH), '/profile');
        if ($request->is(...self::ALLOWED) || ($request->hasHeader('X-Livewire') && $fromProfile)) {
            return $next($request);
        }

        $message = __('Your role requires two-factor sign-in. Turn it on below to continue.');
        if ($request->expectsJson() || $request->hasHeader('X-Livewire') || ! $request->isMethod('GET')) {
            abort(403, $message);
        }

        return redirect()->route('profile')->with('toast', $message);
    }
}
