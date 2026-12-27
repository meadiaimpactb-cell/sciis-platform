<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\SiteState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After anything saved in the panel, the static site's state file (App\Support\SiteState) is written again: pages opened
 * from then on start from it, and pages already open notice that it changed. Runs once the answer was sent, so a save
 * takes no longer.
 */
class RefreshSiteState
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $request->isMethodSafe() && $response->isSuccessful() && ! $request->is('api/v1/public/*', 'api/v1/auth/*')) {
            SiteState::refresh();
        }
    }
}
