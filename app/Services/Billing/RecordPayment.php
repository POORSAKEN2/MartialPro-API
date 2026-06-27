<?php

namespace App\Services\Billing;

use App\Models\Membership;
use App\Models\Notification;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Port of the Supabase SECURITY DEFINER RPC `record_subscription_payment`.
 *
 * Records a monthly payment, rolls `next_due_date` forward one calendar month
 * from max(currentDue, paidOn), and resolves any reminder notifications that the
 * payment now clears. Runs in a transaction with a row lock so concurrent
 * recordings can't double-advance the due date.
 */
class RecordPayment
{
    /**
     * @return string the new next_due_date (Y-m-d)
     */
    public function handle(Membership $membership, string $paidOn, string $recordedBy): string
    {
        return DB::transaction(function () use ($membership, $paidOn, $recordedBy) {
            /** @var Membership $m */
            $m = Membership::withoutGlobalScopes()
                ->whereKey($membership->getKey())
                ->lockForUpdate()
                ->first();

            if (! $m) {
                throw new RuntimeException('Membership not found.');
            }
            if ($m->price_cents === null || $m->next_due_date === null) {
                throw ValidationException::withMessages([
                    'membership' => 'Membership has no subscription plan.',
                ]);
            }

            $currentDue = CarbonImmutable::parse($m->next_due_date->toDateString());
            $paid = CarbonImmutable::parse($paidOn);
            $anchor = $paid->greaterThan($currentDue) ? $paid : $currentDue;
            $newDue = $anchor->addMonthNoOverflow()->toDateString();
            $previousDue = $m->next_due_date->toDateString();

            SubscriptionPayment::create([
                'gym_id' => $m->gym_id,
                'membership_id' => $m->id,
                'amount_cents' => $m->price_cents,
                'paid_on' => $paidOn,
                'previous_due_date' => $previousDue,
                'new_due_date' => $newDue,
                'recorded_by' => $recordedBy,
            ]);

            $m->next_due_date = $newDue;
            $m->save();

            // Clear reminders the payment satisfies (<= the just-cleared due date).
            Notification::withoutGlobalScopes()
                ->where('membership_id', $m->id)
                ->whereNull('resolved_at')
                ->whereDate('due_date', '<=', $previousDue)
                ->update([
                    'resolved_at' => now(),
                    'read_at' => DB::raw('coalesce(read_at, now())'),
                ]);

            return $newDue;
        });
    }
}
