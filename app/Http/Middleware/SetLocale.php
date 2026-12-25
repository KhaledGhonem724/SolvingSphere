<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The language the visitor picked, kept in a cookie like the light or dark theme. */
class SetLocale
{
    public const LOCALES = ['en', 'ar'];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($locale = $request->cookie('locale'), self::LOCALES, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
