<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a platform superadmin (provisioned out-of-band, never via self-serve).
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'superadmin@martialpro.test'],
            [
                'full_name' => 'Platform Admin',
                'role' => 'superadmin',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );
    }
}
