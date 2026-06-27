<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A single account row — the merge of Supabase `auth.users` + `profiles`.
 * `gym_id` is null for superadmins. Role drives every authorization gate.
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUuid, Notifiable;

    protected $fillable = [
        'email', 'password', 'role', 'gym_id', 'full_name', 'username',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // ---- role helpers (port of auth_role()/is_superadmin()) -----------------
    public function isSuperadmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['owner', 'admin'], true);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    // ---- relationships ------------------------------------------------------
    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function ownedGym(): HasOne
    {
        return $this->hasOne(Gym::class, 'owner_id');
    }

    public function membership(): HasOne
    {
        return $this->hasOne(Membership::class, 'member_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'recipient_id');
    }
}
