<?php

namespace App\Models;

use App\Models\Concerns\BelongsToGym;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use BelongsToGym;

    public $timestamps = false;

    protected $fillable = ['gym_id', 'name', 'address', 'hours'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
