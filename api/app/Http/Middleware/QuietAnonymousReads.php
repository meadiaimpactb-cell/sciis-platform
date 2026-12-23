<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A read from the site by someone who carries no session (a first-time visitor, a search engine, the site's own
 * server) has nothing to continue, so it neither stores a session nor hands back session cookies.
 *
 * Without this every such read started a session of its own and answered with a fresh session + XSRF-TOKEN pair. A
 * page fires several reads at once, and their answers overwrote the pair `/sanctum/csrf-cookie` had just set, so the
 * visitor's first write (the view count of a listing profile) carried a token from one session and the cookie of
 * another: 419, then a second round trip. It also left one stored session behind for every read.
 *
 * Sign-in is untouched: `/sanctum/csrf-cookie` is outside the API group and starts the session; from then on every
 * request carries the cookie and takes the usual path. Runs before the session starts.
 */
class QuietAnonymousReads
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() || $this->carriesSession($request)) {
            return $next($request);
        }

        // Kept in memory for this request only: nothing is written to the session store.
        config(['session.driver' => 'array']);

        $response = $next($request);

        foreach ($response->headers->getCookies() as $cookie) {
            if (in_array($cookie->getName(), [(string) config('session.cookie'), 'XSRF-TOKEN'], true)) {
                $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }

        return $response;
    }

    /** The session cookie itself, or a "remember me" cookie that can restore one. */
    private function carriesSession(Request $request): bool
    {
        if ($request->cookies->has((string) config('session.cookie'))) {
            return true;
        }

        foreach ($request->cookies->keys() as $name) {
            if (str_starts_with((string) $name, 'remember_')) {
                return true;
            }
        }

        return false;
    }
}
