<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\Request;

/**
 * Notifications — always scoped to the caller (recipient_id), the port of the
 * "notifications read own" RLS policy. Superadmin reads their own platform
 * alerts; staff/members read theirs.
 */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $rows = Notification::withoutGlobalScopes()
            ->where('recipient_id', $request->user()->id)
            ->whereNull('resolved_at')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function gymRegistration(Request $request)
    {
        if (! $request->user()->isSuperadmin()) {
            return response()->json(['data' => []]);
        }

        $rows = Notification::withoutGlobalScopes()
            ->where('recipient_id', $request->user()->id)
            ->where('kind', 'gym_registration')
            ->whereNull('resolved_at')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function unreadCount(Request $request)
    {
        $count = Notification::withoutGlobalScopes()
            ->where('recipient_id', $request->user()->id)
            ->whereNull('read_at')
            ->whereNull('resolved_at')
            ->count();

        return response()->json(['count' => $count]);
    }

    public function markRead(Request $request, string $notification)
    {
        Notification::withoutGlobalScopes()
            ->where('id', $notification)
            ->where('recipient_id', $request->user()->id)
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function markAllRead(Request $request)
    {
        Notification::withoutGlobalScopes()
            ->where('recipient_id', $request->user()->id)
            ->whereNull('read_at')
            ->whereNull('resolved_at')
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
