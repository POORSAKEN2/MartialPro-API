<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the per-request {@see TenantContext} singleton from the authenticated
 * user. Must run AFTER `auth:sanctum`. This is what activates the GymScope —
 * the app-level replacement for the Supabase SECURITY DEFINER tenancy helpers.
 */
class BindTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            app()->instance(TenantContext::class, new TenantContext(
                gymId: $user->gym_id,
                isSuperadmin: $user->isSuperadmin(),
            ));
        }

        return $next($request);
    }
}
