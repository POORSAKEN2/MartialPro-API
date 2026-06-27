<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role gate — `role:owner,admin`. Direct port of the `auth_role() in (...)`
 * checks in the old RLS write policies. Superadmin always passes.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || (! $user->isSuperadmin() && ! $user->hasRole(...$roles))) {
            abort(403, 'Not authorized.');
        }

        return $next($request);
    }
}
