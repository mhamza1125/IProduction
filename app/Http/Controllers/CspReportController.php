<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Receives browsers' Content-Security-Policy violation reports (P16) and
 * logs a short, bounded summary. Rate limited; no session or CSRF needed.
 */
class CspReportController
{
    public function __invoke(Request $request): Response
    {
        $report = json_decode((string) $request->getContent(), true);
        $report = is_array($report) ? ($report['csp-report'] ?? $report[0]['body'] ?? $report) : [];
        if (is_array($report)) {
            $pick = fn (string ...$keys) => Str::limit((string) collect($keys)->map(fn ($k) => $report[$k] ?? null)->first(fn ($v) => is_scalar($v)), 300);
            Log::warning('Content-Security-Policy violation', [
                'directive' => $pick('violated-directive', 'effectiveDirective', 'effective-directive'),
                'blocked' => $pick('blocked-uri', 'blockedURL'),
                'page' => $pick('document-uri', 'documentURL'),
                'source' => $pick('source-file', 'sourceFile'),
                'line' => $pick('line-number', 'lineNumber'),
            ]);
        }

        return response()->noContent();
    }
}
