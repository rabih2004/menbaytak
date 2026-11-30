<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Arabic first: picks the locale from Accept-Language, then the user's saved preference. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('menbaytak.locales');
        $locale = $request->getPreferredLanguage($supported)
            ?? $request->user()?->locale
            ?? config('app.locale');

        if ($request->hasHeader('X-Locale') && in_array($request->header('X-Locale'), $supported, true)) {
            $locale = $request->header('X-Locale');
        }

        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
