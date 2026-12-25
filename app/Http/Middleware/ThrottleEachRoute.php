<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/** "throttle:20,1" counts for one address of the site. Without this, twenty chat messages would block the next solution. */
class ThrottleEachRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        return parent::resolveRequestSignature($request).':'.sha1($request->method().' '.$request->route()?->uri());
    }
}
