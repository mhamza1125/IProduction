<?php

namespace App\Http\Middleware;

use App\Support\Modules\Modules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware "module:{key}": a disabled module's pages do not exist (404).
 */
class EnsureModuleEnabled
{
    public function __construct(private readonly Modules $modules) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($this->modules->enabled($module), 404);

        return $next($request);
    }
}
