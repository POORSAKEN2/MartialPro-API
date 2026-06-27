<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Models\Membership;
use App\Models\SubscriptionPayment;
use App\Services\Billing\RecordPayment;
use Illuminate\Http\Request;

/**
 * Subscription payments. POST records a monthly payment via the RecordPayment
 * service (port of the `record_subscription_payment` RPC) and rolls the due
 * date forward. Staff-only (route middleware).
 */
class PaymentController extends Controller
{
    /** GET /payments?membership_ids[]=... — gym-scoped payment history. */
    public function index(Request $request)
    {
        $ids = (array) $request->query('membership_ids', []);
        if (empty($ids)) {
            return response()->json(['data' => []]);
        }

        $payments = SubscriptionPayment::whereIn('membership_id', $ids)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $payments]);
    }

    public function store(Request $request, Membership $membership, RecordPayment $service)
    {
        $data = $request->validate([
            'paid_on' => ['required', 'date_format:Y-m-d'],
        ]);

        $newDue = $service->handle($membership, $data['paid_on'], $request->user()->id);

        Gym::whereKey($membership->gym_id)->update(['last_active_at' => now()]);

        return response()->json(['ok' => true, 'next_due_date' => $newDue]);
    }
}
