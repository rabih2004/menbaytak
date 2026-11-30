<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin UI language follows the staff member's saved locale (Arabic renders right-to-left). */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale ?? session('admin_locale', 'en');

        if (in_array($locale, config('menbaytak.locales'), true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
