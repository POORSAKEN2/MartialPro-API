<?php

namespace App\Models;

use App\Models\Concerns\BelongsToGym;
use Illuminate\Database\Eloquent\Model;

class ReminderDelivery extends Model
{
    use BelongsToGym;

    protected $fillable = [
        'gym_id', 'membership_id', 'due_date', 'stage', 'channel',
        'recipient_key', 'status', 'attempts', 'last_error', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'sent_at' => 'datetime',
        ];
    }
}
