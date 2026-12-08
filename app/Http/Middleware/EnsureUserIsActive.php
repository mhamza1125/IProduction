<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user deactivated while signed in (or remembered) is signed out on their
 * next request, screens and Livewire actions alike, instead of keeping access
 * until the session expires.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && ! $user->getAttribute('is_active')) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'This account has been deactivated. Contact your administrator.';
            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                abort(401, $message);
            }

            return redirect()->route('login')->withErrors(['login' => $message]);
        }

        return $next($request);
    }
}
