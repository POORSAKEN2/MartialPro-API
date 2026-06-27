<?php

namespace App\Models;

use App\Models\Concerns\BelongsToGym;
use Illuminate\Database\Eloquent\Model;

class WorkoutVideo extends Model
{
    use BelongsToGym;

    public $timestamps = false;

    protected $fillable = ['gym_id', 'title', 'description', 'storage_path', 'created_by'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
