<?php

namespace App\Models;

use App\Models\Concerns\BelongsToGym;
use Illuminate\Database\Eloquent\Model;

class DietPlan extends Model
{
    use BelongsToGym;

    public $timestamps = false;

    protected $fillable = [
        'gym_id', 'member_id', 'breakfast', 'lunch', 'dinner',
        'description', 'image_path', 'created_by',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
