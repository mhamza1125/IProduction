<?php

namespace App\Http\Middleware;

use App\Support\Monitoring\SystemMonitor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** After a signed-in response, checks the scheduler is still running (P18). */
class MonitorScheduler
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->user() === null) {
            return;
        }
        try {
            app(SystemMonitor::class)->checkSchedulerFromWeb();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
