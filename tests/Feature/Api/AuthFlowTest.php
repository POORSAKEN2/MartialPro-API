<?php

namespace Tests\Feature\Api;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_registration_issues_otp_then_token(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Jane Owner',
            'email' => 'jane@example.com',
            'password' => 'secret123',
        ])->assertOk()->assertJson(['ok' => true]);

        $this->assertDatabaseHas('users', ['email' => 'jane@example.com', 'role' => 'owner']);

        $code = OtpCode::where('email', 'jane@example.com')->latest('id')->firstOrFail()->code;

        $res = $this->postJson('/api/v1/auth/verify-otp', [
            'email' => 'jane@example.com',
            'code' => $code,
        ])->assertOk();

        $this->assertNotEmpty($res->json('token'));
        $this->assertNotNull(User::where('email', 'jane@example.com')->first()->email_verified_at);
    }

    public function test_register_never_grants_superadmin(): void
    {
        // Even if the client tries, role is forced to owner.
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Sneaky',
            'email' => 'sneaky@example.com',
            'password' => 'secret123',
            'role' => 'superadmin',
        ])->assertOk();

        $this->assertSame('owner', User::where('email', 'sneaky@example.com')->first()->role);
    }

    public function test_login_returns_token_and_me_returns_identity(): void
    {
        $user = User::factory()->owner()->create(['password' => 'secret123']);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJson(['id' => $user->id, 'role' => 'owner']);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }
}
