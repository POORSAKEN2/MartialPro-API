<?php

namespace App\Models;

use App\Models\Concerns\BelongsToGym;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Membership extends Model
{
    use BelongsToGym;

    public $timestamps = false;

    protected $fillable = [
        'member_id', 'gym_id', 'status', 'start_date',
        'plan_id', 'plan_name', 'price_cents', 'billing_start_date', 'next_due_date',
        'training_type', 'discipline',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'billing_start_date' => 'date:Y-m-d',
            'next_due_date' => 'date:Y-m-d',
            'created_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PricingPlan::class, 'plan_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }
}
