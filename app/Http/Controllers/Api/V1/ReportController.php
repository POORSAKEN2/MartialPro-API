<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Coach;
use App\Models\MemberApplication;
use App\Models\Membership;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;

/**
 * Dashboard metrics + analytics (gym-scoped). Port of dal/reports.ts; the
 * GymScope handles tenancy so every query is already limited to the caller's
 * gym. Per-gym volumes are small, so we aggregate in PHP.
 */
class ReportController extends Controller
{
    /** GET /reports/overview — the dashboard cards (W-4). */
    public function overview()
    {
        return response()->json([
            'activeMembers' => Membership::where('status', 'active')->count(),
            'coaches' => Coach::count(),
            'pendingApplications' => MemberApplication::where('status', 'pending')->count(),
        ]);
    }

    /** GET /reports/analytics — the Reports workspace (W-12). */
    public function analytics()
    {
        $trendMonths = 12;
        $today = CarbonImmutable::now('Asia/Manila');
        $currentMonth = $today->format('Y-m');

        $buckets = [];
        for ($i = $trendMonths - 1; $i >= 0; $i--) {
            $d = $today->startOfMonth()->subMonths($i);
            $buckets[] = ['month' => $d->format('Y-m'), 'label' => $d->format('M')];
        }
        $windowStart = $buckets[0]['month'].'-01';

        $active = Membership::where('status', 'active')->get(['price_cents', 'plan_name']);
        $all = Membership::get(['created_at']);
        $payments = SubscriptionPayment::where('paid_on', '>=', $windowStart)
            ->get(['amount_cents', 'paid_on']);

        // Expected MRR + per-plan breakdown.
        $expectedMrr = 0;
        $planMap = [];
        foreach ($active as $m) {
            $price = $m->price_cents ?? 0;
            $expectedMrr += $price;
            $plan = $m->plan_name ?? 'Unassigned';
            $planMap[$plan] ??= ['plan' => $plan, 'members' => 0, 'monthlyCents' => 0];
            $planMap[$plan]['members']++;
            $planMap[$plan]['monthlyCents'] += $price;
        }
        $revenueByPlan = array_values($planMap);
        usort($revenueByPlan, fn ($a, $b) => $b['monthlyCents'] <=> $a['monthlyCents']);

        // Enrolment trend + this-month count.
        $enrollment = array_fill_keys(array_column($buckets, 'month'), 0);
        $newThisMonth = 0;
        foreach ($all as $m) {
            $month = CarbonImmutable::parse($m->created_at)->format('Y-m');
            if ($month === $currentMonth) {
                $newThisMonth++;
            }
            if (isset($enrollment[$month])) {
                $enrollment[$month]++;
            }
        }

        // Revenue trend + this-month total.
        $revenue = array_fill_keys(array_column($buckets, 'month'), 0);
        $collectedThisMonth = 0;
        foreach ($payments as $p) {
            $month = substr((string) $p->paid_on->format('Y-m-d'), 0, 7);
            if ($month === $currentMonth) {
                $collectedThisMonth += $p->amount_cents;
            }
            if (isset($revenue[$month])) {
                $revenue[$month] += $p->amount_cents;
            }
        }

        return response()->json([
            'enrolledMembers' => $active->count(),
            'totalMembers' => $all->count(),
            'newMembersThisMonth' => $newThisMonth,
            'expectedMrrCents' => $expectedMrr,
            'collectedThisMonthCents' => $collectedThisMonth,
            'enrollmentTrend' => array_map(fn ($b) => $b + ['value' => $enrollment[$b['month']]], $buckets),
            'revenueTrend' => array_map(fn ($b) => $b + ['value' => $revenue[$b['month']]], $buckets),
            'revenueByPlan' => $revenueByPlan,
        ]);
    }
}
