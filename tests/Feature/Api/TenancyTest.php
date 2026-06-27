<?php

namespace Tests\Feature\Api;

use App\Models\Gym;
use App\Models\Membership;
use App\Models\PricingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{owner: User, gym: Gym} */
    private function makeGym(string $email): array
    {
        $owner = User::factory()->owner()->create(['email' => $email]);
        $gym = Gym::create(['owner_id' => $owner->id, 'name' => "Gym {$email}", 'verification_status' => 'approved']);
        $owner->forceFill(['gym_id' => $gym->id])->save();

        return ['owner' => $owner, 'gym' => $gym];
    }

    private function addMember(Gym $gym, string $name): Membership
    {
        $member = User::factory()->create(['gym_id' => $gym->id, 'full_name' => $name]);

        return Membership::withoutGlobalScopes()->create([
            'member_id' => $member->id, 'gym_id' => $gym->id, 'status' => 'active',
        ]);
    }

    public function test_owner_only_sees_own_gym_members(): void
    {
        $a = $this->makeGym('a@example.com');
        $b = $this->makeGym('b@example.com');
        $this->addMember($a['gym'], 'Alice of A');
        $this->addMember($b['gym'], 'Bob of B');

        $res = $this->actingAs($a['owner'], 'sanctum')->getJson('/api/v1/members')->assertOk();

        $names = collect($res->json('data'))->pluck('member.full_name')->all();
        $this->assertContains('Alice of A', $names);
        $this->assertNotContains('Bob of B', $names);
    }

    public function test_owner_cannot_touch_other_gyms_membership_by_id(): void
    {
        $a = $this->makeGym('a@example.com');
        $b = $this->makeGym('b@example.com');
        $bMembership = $this->addMember($b['gym'], 'Bob of B');

        // Gym A owner tries to deactivate gym B's membership -> 404 (scoped out).
        $this->actingAs($a['owner'], 'sanctum')
            ->deleteJson("/api/v1/memberships/{$bMembership->id}")
            ->assertNotFound();

        $this->assertSame('active', $bMembership->fresh()->status);
    }

    public function test_member_cannot_reach_staff_routes(): void
    {
        $a = $this->makeGym('a@example.com');
        $member = User::factory()->create(['gym_id' => $a['gym']->id]);

        $this->actingAs($member, 'sanctum')->getJson('/api/v1/members')->assertForbidden();
    }

    public function test_non_superadmin_cannot_reach_admin_routes(): void
    {
        $a = $this->makeGym('a@example.com');

        $this->actingAs($a['owner'], 'sanctum')->getJson('/api/v1/admin/gyms')->assertForbidden();
    }

    public function test_superadmin_sees_all_gyms_and_can_approve(): void
    {
        $this->makeGym('a@example.com');
        $b = $this->makeGym('b@example.com');
        $b['gym']->update(['verification_status' => 'pending']);
        $super = User::factory()->superadmin()->create();

        $this->actingAs($super, 'sanctum')->getJson('/api/v1/admin/gyms')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($super, 'sanctum')
            ->postJson("/api/v1/admin/gyms/{$b['gym']->id}/approve")
            ->assertOk()
            ->assertJson(['verification_status' => 'approved']);
    }

    public function test_pricing_plan_created_with_current_gym(): void
    {
        $a = $this->makeGym('a@example.com');

        $this->actingAs($a['owner'], 'sanctum')->postJson('/api/v1/pricing-plans', [
            'name' => 'Monthly', 'price_cents' => 5000,
        ])->assertCreated();

        $this->assertDatabaseHas('pricing_plans', [
            'gym_id' => $a['gym']->id, 'name' => 'Monthly', 'price_cents' => 5000,
        ]);
    }
}
