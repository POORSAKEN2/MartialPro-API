<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Coach;
use App\Models\Gym;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Coaches (gym-scoped, W-7/W-8). `store` provisions the coach's mobile login
 * (replaces the privileged `/api/coaches` Route Handler + Supabase admin).
 */
class CoachController extends Controller
{
    public function index()
    {
        $coaches = Coach::with(['profile:id,full_name,username', 'branch:id,name'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $coaches]);
    }

    public function store(Request $request)
    {
        $gymId = $request->user()->gym_id;

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')],
            'password' => ['required', 'string', 'min:8'],
            'branch_id' => ['nullable', 'uuid'],
        ]);

        DB::transaction(function () use ($data, $gymId) {
            $coachUser = User::create([
                'email' => $data['email'],
                'password' => $data['password'],
                'full_name' => $data['full_name'],
                'username' => $data['username'],
                'role' => 'coach',
                'gym_id' => $gymId,
                'email_verified_at' => now(),
            ]);

            Coach::create([
                'profile_id' => $coachUser->id,
                'gym_id' => $gymId,
                'branch_id' => $data['branch_id'] ?? null,
            ]);
        });

        $this->touch($gymId);

        return response()->json(['ok' => true], 201);
    }

    /** PATCH /coaches/{coach} — assign/clear branch (W-8). */
    public function update(Request $request, Coach $coach)
    {
        $data = $request->validate(['branch_id' => ['nullable', 'uuid']]);
        $coach->update(['branch_id' => $data['branch_id'] ?? null]);
        $this->touch($coach->gym_id);

        return response()->json($coach);
    }

    /** DELETE /coaches/{coach} — remove from gym (assignments cascade). (W-8) */
    public function destroy(Coach $coach)
    {
        $gymId = $coach->gym_id;
        $coach->delete();
        $this->touch($gymId);

        return response()->json(['ok' => true]);
    }

    private function touch(string $gymId): void
    {
        Gym::whereKey($gymId)->update(['last_active_at' => now()]);
    }
}
