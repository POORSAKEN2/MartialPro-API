<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Models\Membership;
use App\Models\PricingPlan;
use App\Models\User;
use App\Services\Billing\Billing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Members (gym-scoped, staff path). Ports the web `dal/members.ts` reads and
 * the privileged `api/members/route.ts` create flow (which provisions a mobile
 * login + active membership). Tenancy is enforced by the GymScope on Membership.
 */
class MemberController extends Controller
{
    /** GET /members — memberships in the caller's gym, with member + payments. */
    public function index()
    {
        $rows = Membership::with([
            'member:id,full_name,username,email',
            'payments',
        ])->orderByDesc('created_at')->get();

        return response()->json(['data' => $rows]);
    }

    /**
     * POST /members — add a walk-in member (W-5). Creates the auth account
     * (role=member), links it to this gym, and opens an active membership on the
     * selected plan. Replaces Supabase `admin.auth.admin.createUser`.
     */
    public function store(Request $request)
    {
        $staff = $request->user();
        $gymId = $staff->gym_id;

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'plan_id' => ['required', 'uuid'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'training_type' => ['required', Rule::in(['martial_arts', 'gym_fitness'])],
            'discipline' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('training_type') === 'martial_arts'),
                Rule::in(['bjj', 'muay_thai', 'boxing', 'karate', 'taekwondo', 'mma', 'other']),
            ],
        ]);

        // Gym-fitness members carry no discipline.
        $discipline = $data['training_type'] === 'martial_arts' ? $data['discipline'] : null;

        $plan = PricingPlan::where('id', $data['plan_id'])->where('active', true)->first();
        if (! $plan) {
            return response()->json(['error' => 'Select an active membership plan.'], 400);
        }

        DB::transaction(function () use ($data, $gymId, $plan, $discipline) {
            $member = User::create([
                'email' => $data['email'],
                'password' => $data['password'],
                'full_name' => $data['full_name'],
                'role' => 'member',
                'gym_id' => $gymId,
                'email_verified_at' => now(), // staff vouches for walk-ins
            ]);

            Membership::create([
                'member_id' => $member->id,
                'gym_id' => $gymId,
                'status' => 'active',
                'start_date' => $data['start_date'],
                'billing_start_date' => $data['start_date'],
                'next_due_date' => Billing::addCalendarMonth($data['start_date']),
                'plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'price_cents' => $plan->price_cents,
                'training_type' => $data['training_type'],
                'discipline' => $discipline,
            ]);
        });

        $this->touchGymActivity($gymId);

        return response()->json(['ok' => true]);
    }

    /** GET /memberships/{membership} — single membership in the caller's gym. */
    public function showMembership(Membership $membership)
    {
        return response()->json($membership->load('member:id,full_name,username,email', 'payments'));
    }

    /** PATCH /memberships/{membership}/subscription — assign a plan (W-6). */
    public function assignSubscription(Request $request, Membership $membership)
    {
        $data = $request->validate([
            'plan_id' => ['required', 'uuid'],
            'start_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $plan = PricingPlan::where('id', $data['plan_id'])->where('active', true)->first();
        if (! $plan) {
            return response()->json(['error' => 'Select an active membership plan.'], 400);
        }

        $membership->fill([
            'plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'price_cents' => $plan->price_cents,
            'start_date' => $data['start_date'],
            'billing_start_date' => $data['start_date'],
            'next_due_date' => Billing::addCalendarMonth($data['start_date']),
        ])->save();

        $this->touchGymActivity($membership->gym_id);

        return response()->json(['ok' => true, 'next_due_date' => $membership->next_due_date->toDateString()]);
    }

    /** PATCH /memberships/{membership} — update status / start date (W-6). */
    public function updateMembership(Request $request, Membership $membership)
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'active', 'inactive'])],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $membership->fill($data)->save();
        $this->touchGymActivity($membership->gym_id);

        return response()->json(['ok' => true]);
    }

    /** DELETE /memberships/{membership} — soft-remove (mark inactive). */
    public function deactivate(Membership $membership)
    {
        $membership->update(['status' => 'inactive']);
        $this->touchGymActivity($membership->gym_id);

        return response()->json(['ok' => true]);
    }

    /** Port of touch_gym_activity RPC — best-effort last_active_at bump. */
    private function touchGymActivity(string $gymId): void
    {
        Gym::whereKey($gymId)->update(['last_active_at' => now()]);
    }
}
