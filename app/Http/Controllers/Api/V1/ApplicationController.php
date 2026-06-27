<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Models\MemberApplication;
use App\Models\Membership;
use App\Models\PricingPlan;
use App\Services\Billing\Billing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Member applications (gym-scoped, W-11). Members apply from mobile; staff
 * approve (activates membership on a plan) or reject here.
 */
class ApplicationController extends Controller
{
    public function index()
    {
        $rows = MemberApplication::with('member:id,full_name,username,email')
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function approve(Request $request, MemberApplication $application)
    {
        $data = $request->validate([
            'plan_id' => ['required', 'uuid'],
            'start_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $plan = PricingPlan::where('id', $data['plan_id'])->where('active', true)->first();
        if (! $plan) {
            return response()->json(['error' => 'Select an active membership plan.'], 400);
        }

        DB::transaction(function () use ($application, $plan, $data, $request) {
            Membership::updateOrCreate(
                ['member_id' => $application->member_id, 'gym_id' => $application->gym_id],
                [
                    'status' => 'active',
                    'start_date' => $data['start_date'],
                    'billing_start_date' => $data['start_date'],
                    'next_due_date' => Billing::addCalendarMonth($data['start_date']),
                    'plan_id' => $plan->id,
                    'plan_name' => $plan->name,
                    'price_cents' => $plan->price_cents,
                ],
            );

            $application->update(['status' => 'approved', 'reviewed_by' => $request->user()->id]);
        });

        Gym::whereKey($application->gym_id)->update(['last_active_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function reject(Request $request, MemberApplication $application)
    {
        $application->update(['status' => 'rejected', 'reviewed_by' => $request->user()->id]);
        Gym::whereKey($application->gym_id)->update(['last_active_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
