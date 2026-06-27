<?php

namespace App\Models;

use App\Models\Concerns\BelongsToGym;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPayment extends Model
{
    use BelongsToGym;

    public $timestamps = false;

    protected $fillable = [
        'gym_id', 'membership_id', 'amount_cents', 'paid_on',
        'previous_due_date', 'new_due_date', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'paid_on' => 'date:Y-m-d',
            'previous_due_date' => 'date:Y-m-d',
            'new_due_date' => 'date:Y-m-d',
            'created_at' => 'datetime',
        ];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
