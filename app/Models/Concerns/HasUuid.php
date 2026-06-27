<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * String UUID primary keys (non-incrementing), matching the Supabase schema
 * where every `id` was `uuid default gen_random_uuid()`.
 */
trait HasUuid
{
    public static function bootHasUuid(): void
    {
        static::creating(function ($model) {
            if (empty($model->{$model->getKeyName()})) {
                $model->{$model->getKeyName()} = (string) Str::uuid();
            }
        });
    }

    public function initializeHasUuid(): void
    {
        $this->keyType = 'string';
        $this->incrementing = false;
    }
}
