<?php

namespace App\Support\Security;

use App\Support\Documents\DocumentException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Named rate limits for sensitive or heavy actions (P16). The same names work
 * as route middleware (`throttle:exports`) and, through hit(), inside Livewire
 * actions, where going over the limit shows an error toast.
 *
 * Limits are per user and per target (the screen or report), so working
 * normally across many screens is never blocked, while one screen cannot be
 * hammered.
 */
class Throttle
{
    /** name => [attempts, per seconds] */
    public const LIMITS = [
        'exports' => [10, 60],
        'reports' => [30, 60],
        'prints' => [30, 60],
        'imports' => [10, 60],
        'uploads' => [20, 60],
        'password' => [5, 60],
        'csp-report' => [30, 60],
    ];

    /** Registers the limiters for route middleware (called at boot). */
    public static function register(): void
    {
        foreach (self::LIMITS as $name => [$attempts, $seconds]) {
            RateLimiter::for($name, fn (Request $request) => Limit::perSecond($attempts, $seconds)
                ->by($name.'|'.($request->user()?->getAuthIdentifier() ?? $request->ip()).'|'.$request->path()));
        }
    }

    /**
     * Counts one attempt; refuses with a visible message when over the limit.
     *
     * @throws DocumentException
     */
    public static function hit(string $name, string $target = ''): void
    {
        $wait = self::attempt($name, $target);
        if ($wait !== null) {
            throw new DocumentException(self::message($wait));
        }
    }

    /** Counts one attempt; null when allowed, else the seconds to wait. */
    public static function attempt(string $name, string $target = ''): ?int
    {
        [$attempts, $seconds] = self::LIMITS[$name];
        $key = 'throttle|'.$name.'|'.(auth()->id() ?? request()->ip()).'|'.$target;
        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            return RateLimiter::availableIn($key);
        }
        RateLimiter::hit($key, $seconds);

        return null;
    }

    public static function message(int $seconds): string
    {
        return __('Too many requests. Try again in :seconds seconds.', ['seconds' => $seconds]);
    }
}
