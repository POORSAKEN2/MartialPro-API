<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PricingPlan;
use Illuminate\Http\Request;

/** Pricing plans (gym-scoped). Staff-only writes via route middleware. */
class PricingPlanController extends Controller
{
    public function index(Request $request)
    {
        $query = PricingPlan::query()->orderBy('name');
        if ($request->boolean('active_only')) {
            $query->where('active', true);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function show(PricingPlan $pricing_plan)
    {
        return response()->json($pricing_plan);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price_cents' => ['required', 'integer', 'min:1'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $plan = PricingPlan::create($data);

        return response()->json($plan, 201);
    }

    public function update(Request $request, PricingPlan $pricing_plan)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'price_cents' => ['sometimes', 'integer', 'min:1'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $pricing_plan->update($data);

        return response()->json($pricing_plan);
    }

    public function destroy(PricingPlan $pricing_plan)
    {
        $pricing_plan->delete();

        return response()->json(['ok' => true]);
    }
}
