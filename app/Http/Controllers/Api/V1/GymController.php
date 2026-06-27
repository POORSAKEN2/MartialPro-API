<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Gym;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Gyms domain. Ports MartialPro-Web `api/register-gym/route.ts` and the gym
 * settings / superadmin approval flows. Privileged columns (verification,
 * suspension, owner) are writable only by superadmin — the app-level port of
 * the `guard_gym_privileged_columns` trigger.
 */
class GymController extends Controller
{
    /**
     * POST /gyms/register — final step of owner registration (W-1).
     * Creates the pending gym, seeds a "Main" branch, links the owner, and
     * notifies every superadmin. The owner must not already have a gym.
     */
    public function register(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'owner') {
            abort(403, 'Only gym owners can register a gym.');
        }
        if ($user->gym_id) {
            return response()->json(['error' => 'You have already registered a gym.'], 409);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:1000'],
            'hours' => ['nullable', 'string', 'max:1000'],
        ]);

        $gym = DB::transaction(function () use ($data, $user) {
            $gym = Gym::create([
                'owner_id' => $user->id,
                'name' => $data['name'],
            ]);

            // Link owner to the gym (privileged column — trusted server write).
            $user->forceFill(['gym_id' => $gym->id])->save();

            Branch::withoutGlobalScopes()->create([
                'gym_id' => $gym->id,
                'name' => 'Main',
                'address' => $data['address'],
                'hours' => $data['hours'] ?? null,
            ]);

            $superadmins = User::where('role', 'superadmin')->get();
            foreach ($superadmins as $admin) {
                Notification::withoutGlobalScopes()->create([
                    'gym_id' => $gym->id,
                    'recipient_id' => $admin->id,
                    'kind' => 'gym_registration',
                    'title' => "{$gym->name} is awaiting approval",
                    'body' => ($user->full_name ?? 'A new owner').' completed gym registration.',
                    'href' => "/superadmin/gyms/{$gym->id}/approve",
                ]);
            }

            return $gym;
        });

        return response()->json(['ok' => true, 'gym' => $this->present($gym->refresh())]);
    }

    /** GET /gyms/me — the caller's own gym (owner/admin), or null. */
    public function showMine(Request $request)
    {
        if (! $request->user()->gym_id) {
            return response()->json(null);
        }

        $gym = Gym::with('branches')->findOrFail($request->user()->gym_id);

        return response()->json($gym);
    }

    /** PATCH /gyms/me — owner edits gym name only. */
    public function updateMine(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'owner', 403, 'Only the owner can edit the gym.');

        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $gym = Gym::findOrFail($user->gym_id);
        $gym->update(['name' => $data['name']]);

        return response()->json($gym);
    }

    // ---- Superadmin -----------------------------------------------------
    /**
     * GET /admin/gyms — platform-wide list (superadmin only). Supports
     * `?inactive_before=<ISO>` to drive the S-7 inactivity filter.
     */
    public function index(Request $request)
    {
        $query = Gym::query()->orderByDesc('created_at');

        if ($before = $request->query('inactive_before')) {
            $query->where('suspended', false)
                ->where('last_active_at', '<', $before)
                ->reorder('last_active_at');
        }

        return response()->json(['data' => $query->get()]);
    }

    /** GET /admin/gyms/{gym} — review payload (gym + owner). */
    public function show(Gym $gym)
    {
        $gym->load('owner:id,full_name,email');

        return response()->json([
            'gym' => $gym->only([
                'id', 'owner_id', 'name', 'verification_status', 'approved_by',
                'suspended', 'suspended_by', 'suspended_reason', 'suspended_at',
                'last_active_at', 'created_at', 'updated_at',
            ]),
            'owner' => $gym->owner
                ? ['full_name' => $gym->owner->full_name, 'email' => $gym->owner->email]
                : null,
        ]);
    }

    /** POST /admin/gyms/{gym}/approve (S-3). Only pending gyms transition. */
    public function approve(Request $request, Gym $gym)
    {
        abort_unless($gym->verification_status === 'pending', 409, 'Gym is no longer pending.');

        $gym->update([
            'verification_status' => 'approved',
            'approved_by' => $request->user()->id,
        ]);
        $this->resolveRegistrationNotifications($gym->id);

        return response()->json($gym);
    }

    /** POST /admin/gyms/{gym}/reject (S-3). */
    public function reject(Gym $gym)
    {
        abort_unless($gym->verification_status === 'pending', 409, 'Gym is no longer pending.');

        $gym->update(['verification_status' => 'rejected', 'approved_by' => null]);
        $this->resolveRegistrationNotifications($gym->id);

        return response()->json($gym);
    }

    /** POST /admin/gyms/{gym}/suspend (S-4). */
    public function suspend(Request $request, Gym $gym)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        $gym->update([
            'suspended' => true,
            'suspended_by' => 'superadmin',
            'suspended_reason' => $data['reason'] ?? null,
            'suspended_at' => now(),
        ]);

        return response()->json($gym);
    }

    /** Port of resolve_gym_registration_notifications — clears superadmin alerts. */
    private function resolveRegistrationNotifications(string $gymId): void
    {
        Notification::withoutGlobalScopes()
            ->where('gym_id', $gymId)
            ->where('kind', 'gym_registration')
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now(), 'read_at' => now()]);
    }

    private function present(Gym $gym): array
    {
        return [
            'id' => $gym->id,
            'name' => $gym->name,
            'owner_id' => $gym->owner_id,
            'verification_status' => $gym->verification_status,
            'suspended' => $gym->suspended,
            'suspended_reason' => $gym->suspended_reason,
            'last_active_at' => $gym->last_active_at,
            'created_at' => $gym->created_at,
            'branches' => $gym->relationLoaded('branches')
                ? $gym->branches->map(fn (Branch $b) => [
                    'id' => $b->id, 'name' => $b->name, 'address' => $b->address, 'hours' => $b->hours,
                ])
                : null,
            'owner' => $gym->relationLoaded('owner') && $gym->owner
                ? ['id' => $gym->owner->id, 'full_name' => $gym->owner->full_name, 'email' => $gym->owner->email]
                : null,
        ];
    }
}
