<?php

namespace App\Models\Scopes;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Tenant isolation — the app-level replacement for Postgres RLS.
 *
 * RLS used to guarantee a gym could never read another gym's rows even if app
 * code forgot a WHERE. Here that guarantee is this global scope: it is applied
 * to every gym-owned model and is opt-OUT only (`withoutGlobalScope`), so the
 * default is always safe.
 *
 * - Superadmin: no constraint (sees all gyms).
 * - Staff/member with a gym: constrained to their gym_id.
 * - Authenticated but gym-less (shouldn't happen for these tables): sees nothing.
 * - Unbound context (console/seed/queue): unscoped, trusted.
 */
class GymScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! app()->bound(TenantContext::class)) {
            return; // trusted, non-HTTP context
        }

        /** @var TenantContext $ctx */
        $ctx = app(TenantContext::class);

        if ($ctx->isSuperadmin) {
            return;
        }

        if ($ctx->gymId !== null) {
            $builder->where($model->getTable().'.gym_id', $ctx->gymId);
            return;
        }

        // Authenticated without a gym must not see tenant rows.
        $builder->whereRaw('1 = 0');
    }
}
