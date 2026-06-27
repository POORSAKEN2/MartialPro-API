<?php

namespace App\Models;

use App\Models\Concerns\BelongsToGym;
use Illuminate\Database\Eloquent\Model;

class PricingPlan extends Model
{
    use BelongsToGym;

    protected $fillable = ['gym_id', 'name', 'price_cents', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
