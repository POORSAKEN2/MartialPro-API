<?php

namespace App\Models\Concerns;

use App\Models\Gym;
use App\Models\Scopes\GymScope;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Applied to every gym-owned model. Registers the {@see GymScope} for read
 * isolation and auto-fills `gym_id` from the current tenant context on create,
 * so controllers never have to remember to set it.
 */
trait BelongsToGym
{
    use HasUuid;

    public static function bootBelongsToGym(): void
    {
        static::addGlobalScope(new GymScope);

        static::creating(function ($model) {
            if (empty($model->gym_id) && app()->bound(TenantContext::class)) {
                $gymId = app(TenantContext::class)->gymId;
                if ($gymId !== null) {
                    $model->gym_id = $gymId;
                }
            }
        });
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }
}
