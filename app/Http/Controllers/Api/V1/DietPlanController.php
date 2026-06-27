<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DietPlan;
use App\Models\Gym;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Diet plans (gym-scoped, W-10). The web manages gym-level TEMPLATES
 * (member_id null). Optional cover image on the configured disk (S3 in prod),
 * served via short-lived signed URLs — replaces Supabase Storage.
 */
class DietPlanController extends Controller
{
    public function index()
    {
        $plans = DietPlan::whereNull('member_id')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (DietPlan $p) => array_merge($p->toArray(), [
                'imageUrl' => $this->signedImageUrl($p),
            ]));

        return response()->json(['data' => $plans]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'breakfast' => ['nullable', 'string'],
            'lunch' => ['nullable', 'string'],
            'dinner' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'max:8192'],
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('diet-images');
        }

        $plan = DietPlan::create([
            'breakfast' => $data['breakfast'] ?? null,
            'lunch' => $data['lunch'] ?? null,
            'dinner' => $data['dinner'] ?? null,
            'description' => $data['description'] ?? null,
            'image_path' => $imagePath,
            'created_by' => $request->user()->id,
            'member_id' => null,
        ]);

        $this->touch($plan->gym_id);

        return response()->json($plan, 201);
    }

    public function destroy(DietPlan $diet_plan)
    {
        $gymId = $diet_plan->gym_id;
        $path = $diet_plan->image_path;
        $diet_plan->delete();
        if ($path && Storage::exists($path)) {
            Storage::delete($path);
        }
        $this->touch($gymId);

        return response()->json(['ok' => true]);
    }

    /** Signed streaming endpoint when the disk has no native temporary URL. */
    public function image(DietPlan $diet_plan)
    {
        abort_unless($diet_plan->image_path && Storage::exists($diet_plan->image_path), 404);

        return Storage::download($diet_plan->image_path);
    }

    private function signedImageUrl(DietPlan $plan): ?string
    {
        if (! $plan->image_path) {
            return null;
        }
        $disk = Storage::disk();
        if (method_exists($disk, 'providesTemporaryUrls') && $disk->providesTemporaryUrls()) {
            return $disk->temporaryUrl($plan->image_path, now()->addHour());
        }

        return URL::temporarySignedRoute('content.diet.image', now()->addHour(), ['diet_plan' => $plan->id]);
    }

    private function touch(string $gymId): void
    {
        Gym::whereKey($gymId)->update(['last_active_at' => now()]);
    }
}
