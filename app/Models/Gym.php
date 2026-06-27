<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The tenant root. Not gym-scoped itself — access is controlled by policy
 * (owner sees own gym, superadmin sees all).
 */
class Gym extends Model
{
    use HasUuid;

    public $timestamps = true;

    protected $fillable = [
        'owner_id', 'name', 'verification_status', 'approved_by',
        'suspended', 'suspended_by', 'suspended_reason', 'suspended_at',
        'last_active_at',
    ];

    protected function casts(): array
    {
        return [
            'suspended' => 'boolean',
            'suspended_at' => 'datetime',
            'last_active_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
