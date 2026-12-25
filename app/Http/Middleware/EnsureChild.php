<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Laravel's "auth:child" would make the child the user of the whole request, and the shared page data expects a User. */
class EnsureChild
{
    public function handle(Request $request, Closure $next): Response
    {
        $child = Auth::guard('child')->user();

        if ($child && $request->session()->get('child_key') !== $child->sessionKey()) {
            Auth::guard('child')->logout();
            $child = null;
        }

        return $child ? $next($request) : redirect()->route('kids.login');
    }
}
