<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Laravel's "throttle" counts every throttled route for one visitor together, so asking for
 * a form token or an email code used up the same allowance as sending the form. This keeps
 * one count per route and method, per visitor address.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return $route
            ? sha1($request->method().'|'.$route->getDomain().'|'.$route->uri().'|'.$request->ip())
            : parent::resolveRequestSignature($request);
    }
}
