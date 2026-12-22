<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accept-Language: ar|en (English only when the feature flag is on). A file that opens in a tab of its own says the
 * interface language in the address (`lang`): the browser's header there is the computer's language, not the reader's.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = feature('english') ? (array) config('sciis.locales', ['ar']) : ['ar'];
        $requested = $request->getPreferredLanguage($supported) ?? config('app.locale', 'ar');

        if ($request->user()?->locale && in_array($request->user()->locale, $supported, true) && ! $request->headers->has('Accept-Language')) {
            $requested = $request->user()->locale;
        }
        if (is_string($request->query('lang')) && in_array($request->query('lang'), $supported, true)) {
            $requested = $request->query('lang');
        }

        app()->setLocale(in_array($requested, $supported, true) ? $requested : 'ar');

        return $next($request);
    }
}
