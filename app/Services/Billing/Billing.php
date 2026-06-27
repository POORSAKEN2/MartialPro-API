<?php

namespace App\Services\Billing;

use Carbon\CarbonImmutable;

/**
 * Date math for subscriptions — port of MartialPro-Web/src/lib/billing.ts.
 *
 * `addCalendarMonth` advances one calendar month, clamping the day to the last
 * day of the target month (Jan 31 -> Feb 28). This matches both the JS impl and
 * Postgres `+ make_interval(months => 1)` used by the old SQL RPC.
 */
class Billing
{
    public static function addCalendarMonth(string $date): string
    {
        return CarbonImmutable::parse($date)->addMonthNoOverflow()->toDateString();
    }
}
