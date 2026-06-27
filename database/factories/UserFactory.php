<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => 'member',
            'gym_id' => null,
        ];
    }

    public function superadmin(): static
    {
        return $this->state(fn () => ['role' => 'superadmin', 'gym_id' => null]);
    }

    public function owner(): static
    {
        return $this->state(fn () => ['role' => 'owner']);
    }
}
