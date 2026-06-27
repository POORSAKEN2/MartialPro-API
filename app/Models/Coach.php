<?php

namespace App\Models;

use App\Models\Concerns\BelongsToGym;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Coach extends Model
{
    use BelongsToGym;

    public $timestamps = false;

    protected $fillable = ['profile_id', 'gym_id', 'branch_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profile_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
