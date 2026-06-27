<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\WorkoutVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Workout videos (gym-scoped content). Replaces Supabase Storage: files land on
 * the configured disk (S3 in prod, local "public" in dev) and are served via
 * short-lived signed URLs — S3 temporary URLs when supported, otherwise a signed
 * app route. Reads are gym-wide; writes are staff-only (route middleware).
 */
class WorkoutVideoController extends Controller
{
    public function index()
    {
        $videos = WorkoutVideo::orderByDesc('created_at')->get()->map(fn (WorkoutVideo $v) => array_merge(
            $v->toArray(),
            ['signedUrl' => $this->signedUrl($v)],
        ));

        return response()->json(['data' => $videos]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'file' => ['required', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:512000'],
        ]);

        $path = $request->file('file')->store('workout-videos');

        $video = WorkoutVideo::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'storage_path' => $path,
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'id' => $video->id,
            'title' => $video->title,
            'url' => $this->signedUrl($video),
        ], 201);
    }

    public function destroy(WorkoutVideo $video)
    {
        $path = $video->storage_path;
        $video->delete();
        if ($path && Storage::exists($path)) {
            Storage::delete($path);
        }

        return response()->json(['ok' => true]);
    }

    /** Signed streaming endpoint used when the disk has no native temporary URL. */
    public function stream(WorkoutVideo $video)
    {
        abort_unless(Storage::exists($video->storage_path), 404);

        return Storage::download($video->storage_path);
    }

    private function signedUrl(WorkoutVideo $video): string
    {
        $disk = Storage::disk();

        if (method_exists($disk, 'providesTemporaryUrls') && $disk->providesTemporaryUrls()) {
            return $disk->temporaryUrl($video->storage_path, now()->addMinutes(30));
        }

        // Local/dev fallback: a 30-minute signed route to stream().
        return URL::temporarySignedRoute('content.videos.stream', now()->addMinutes(30), ['video' => $video->id]);
    }
}
