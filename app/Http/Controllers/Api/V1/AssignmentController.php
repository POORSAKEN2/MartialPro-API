<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CoachAssignment;
use App\Models\Gym;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Coach assignments (gym-scoped, admin-driven W-14). One active coach per
 * member: assigning clears any existing active assignment first (reassign).
 */
class AssignmentController extends Controller
{
    public function index()
    {
        $rows = CoachAssignment::with('member:id,full_name,username')
            ->where('status', 'active')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'member_id' => ['required', 'uuid'],
            'coach_id' => ['required', 'uuid'],
        ]);
        $gymId = $request->user()->gym_id;

        DB::transaction(function () use ($data, $gymId, $request) {
            CoachAssignment::where('member_id', $data['member_id'])
                ->where('status', 'active')
                ->delete();

            CoachAssignment::create([
                'member_id' => $data['member_id'],
                'coach_id' => $data['coach_id'],
                'gym_id' => $gymId,
                'assigned_by' => $request->user()->id,
                'status' => 'active',
            ]);
        });

        Gym::whereKey($gymId)->update(['last_active_at' => now()]);

        return response()->json(['ok' => true], 201);
    }

    public function destroy(CoachAssignment $assignment)
    {
        $gymId = $assignment->gym_id;
        $assignment->delete();
        Gym::whereKey($gymId)->update(['last_active_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
