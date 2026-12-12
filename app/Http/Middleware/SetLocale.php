<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Localization;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the interface language for the request (user, then company default).
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = Localization::for($user instanceof User ? $user : null);
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
