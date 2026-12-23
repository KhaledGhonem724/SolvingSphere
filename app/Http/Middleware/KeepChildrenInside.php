<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** While a child is playing, the rest of the site is closed: blogs, search, chat and everything else written by strangers. */
class KeepChildrenInside
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('child')->check() && ! $request->is('kids', 'kids/*')) {
            return redirect()->route('kids.home');
        }

        return $next($request);
    }
}
