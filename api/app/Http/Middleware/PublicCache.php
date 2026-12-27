<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public read endpoints (CMS pages, news, settings…): the browser may keep a copy but asks every time whether it is still
 * the current one, so what the council saves shows on the next visit and never an old answer. The `ETag` makes that
 * question cheap: an unchanged answer comes back as an empty 304. `private` keeps shared caches/CDN out (the body depends
 * on Accept-Language); `Vary` makes the browser keep one copy per language.
 */
class PublicCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodCacheable() && $response->isSuccessful()) {
            $response->headers->set('Cache-Control', 'private, no-cache');
            $response->setVary(array_unique([...$response->getVary(), 'Accept-Language']));
            if (is_string($body = $response->getContent())) {
                $response->setEtag(hash('xxh128', $body), weak: true);
                $response->isNotModified($request);
            }
        }

        return $response;
    }
}
