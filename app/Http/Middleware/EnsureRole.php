<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the request only when the session role is one of the given roles.
 *
 * Usage: ->middleware('role:admin') or ->middleware('role:admin,employee')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! in_array($request->session()->get('role'), $roles, true)) {
            if ($request->expectsJson() || $request->isMethod('post')) {
                abort(403);
            }

            return redirect('/login');
        }

        return $next($request);
    }
}
