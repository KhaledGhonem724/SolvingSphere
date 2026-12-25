<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel keeps a message or a form error for one request only. Open pages ask for small things in the background
 * (suggestions, unread counts), and such a request can come between a form and the page that shows its result.
 */
class KeepMessagesForPages
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->wantsJson()) {
            $request->session()->reflash();
        }

        return $next($request);
    }
}
