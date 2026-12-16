<?php

use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HardenSession;
use App\Http\Middleware\MonitorScheduler;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [HardenSession::class], append: [SecurityHeaders::class, EnsureUserIsActive::class, RequireTwoFactor::class, SetLocale::class, MonitorScheduler::class]);
        // Browsers post Content-Security-Policy reports without a CSRF token.
        $middleware->validateCsrfTokens(except: ['csp-report']);
        $middleware->alias(['module' => EnsureModuleEnabled::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A browser can land on a form-only address with GET: a refresh or a restored tab after
        // "Page expired" or "Too many attempts" on /demo-login or /logout, the back button, or a
        // typed URL. Send it somewhere useful instead of "Method not allowed". A GET never signs
        // anyone in or out.
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                return redirect()->to(auth()->check() ? route('dashboard') : route('login'));
            }

            return null;
        });

        // An expired sign-in form (the page was left open past the session lifetime) returns to the
        // sign-in page with a message, rather than a dead-end "Page expired" at the form's address.
        // Signing out with an expired page still signs the user out.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }
            if ($request->routeIs('logout')) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login');
            }
            if ($request->routeIs('login.store', 'demo-login', 'two-factor.login.store')) {
                return redirect()->route('login')->withErrors(['login' => __('Your session expired. Please sign in again.')]);
            }

            return null;
        });
    })->create();
