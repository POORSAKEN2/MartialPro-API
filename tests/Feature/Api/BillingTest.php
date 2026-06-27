<?php

namespace Tests\Feature\Api;

use App\Models\Gym;
use App\Models\Membership;
use App\Models\PricingPlan;
use App\Models\User;
use App\Services\Billing\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_calendar_month_clamps_to_month_end(): void
    {
        $this->assertSame('2026-02-28', Billing::addCalendarMonth('2026-01-31'));
        $this->assertSame('2026-03-15', Billing::addCalendarMonth('2026-02-15'));
        $this->assertSame('2027-01-31', Billing::addCalendarMonth('2026-12-31'));
    }

    public function test_record_payment_rolls_due_date_and_records_row(): void
    {
        $owner = User::factory()->owner()->create();
        $gym = Gym::create(['owner_id' => $owner->id, 'name' => 'G', 'verification_status' => 'approved']);
        $owner->forceFill(['gym_id' => $gym->id])->save();

        $member = User::factory()->create(['gym_id' => $gym->id]);
        $plan = PricingPlan::withoutGlobalScopes()->create(['gym_id' => $gym->id, 'name' => 'M', 'price_cents' => 5000]);
        $membership = Membership::withoutGlobalScopes()->create([
            'member_id' => $member->id, 'gym_id' => $gym->id, 'status' => 'active',
            'plan_id' => $plan->id, 'plan_name' => 'M', 'price_cents' => 5000,
            'next_due_date' => '2026-01-31',
        ]);

        // paid before due -> anchor stays at due date, +1 month clamps to Feb 28.
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/memberships/{$membership->id}/payments", ['paid_on' => '2026-01-15'])
            ->assertOk()
            ->assertJson(['next_due_date' => '2026-02-28']);

        $this->assertSame('2026-02-28', $membership->fresh()->next_due_date->toDateString());
        $this->assertDatabaseHas('subscription_payments', [
            'membership_id' => $membership->id,
            'amount_cents' => 5000,
            'previous_due_date' => '2026-01-31',
            'new_due_date' => '2026-02-28',
        ]);
    }

    public function test_record_payment_anchors_on_paid_date_when_overdue(): void
    {
        $owner = User::factory()->owner()->create();
        $gym = Gym::create(['owner_id' => $owner->id, 'name' => 'G', 'verification_status' => 'approved']);
        $owner->forceFill(['gym_id' => $gym->id])->save();

        $member = User::factory()->create(['gym_id' => $gym->id]);
        $membership = Membership::withoutGlobalScopes()->create([
            'member_id' => $member->id, 'gym_id' => $gym->id, 'status' => 'active',
            'plan_name' => 'M', 'price_cents' => 3000, 'next_due_date' => '2026-01-10',
        ]);

        // paid AFTER due -> anchor is the paid date.
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/memberships/{$membership->id}/payments", ['paid_on' => '2026-02-05'])
            ->assertOk()
            ->assertJson(['next_due_date' => '2026-03-05']);
    }
}
